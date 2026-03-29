<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/live_tv_data.php';

$conn = getDbConnection();
$adminId = (int) $_SESSION['admin_id'];

$stmt = $conn->prepare("SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc() ?: [
    'admin_name' => 'Admin',
    'email' => '',
    'admin_category' => 'Administrator',
];
$stmt->close();

$pendingPayments = 0;
$pendingResult = $conn->query("SELECT COUNT(*) AS total FROM payments WHERE admin_status = 'Pending'");
if ($pendingResult) {
    $row = $pendingResult->fetch_assoc();
    $pendingPayments = (int) ($row['total'] ?? 0);
}

$channels = loadLiveTvChannels(true);
$feedback = '';
$feedbackType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'save_channel') {
        $channelId = trim((string) ($_POST['channel_id'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $streamUrl = trim((string) ($_POST['stream_url'] ?? ''));

        if ($name === '' || $streamUrl === '') {
            $feedback = 'Channel name and stream URL are required.';
            $feedbackType = 'error';
        } else {
            $submittedChannel = [
                'id' => $channelId !== '' ? $channelId : normalizeLiveTvSlug($name),
                'slug' => trim((string) ($_POST['slug'] ?? '')),
                'name' => $name,
                'category' => trim((string) ($_POST['category'] ?? 'General')),
                'language' => trim((string) ($_POST['language'] ?? 'Bangla')),
                'quality' => trim((string) ($_POST['quality'] ?? 'HD')),
                'description' => trim((string) ($_POST['description'] ?? '')),
                'stream_url' => $streamUrl,
                'logo_url' => trim((string) ($_POST['logo_url'] ?? 'logo.png')),
                'accent' => trim((string) ($_POST['accent'] ?? '#1f7ae0')),
                'status' => trim((string) ($_POST['status'] ?? 'active')),
            ];

            $updatedChannels = [];
            $found = false;
            foreach ($channels as $channel) {
                if (($channel['id'] ?? '') === $channelId && $channelId !== '') {
                    $updatedChannels[] = $submittedChannel;
                    $found = true;
                } else {
                    $updatedChannels[] = $channel;
                }
            }

            if (!$found) {
                $updatedChannels[] = $submittedChannel;
            }

            if (saveLiveTvChannels($updatedChannels)) {
                $channels = loadLiveTvChannels(true);
                $feedback = $found ? 'Channel তথ্য update হয়েছে.' : 'নতুন Live TV channel যোগ হয়েছে.';
            } else {
                $feedback = 'Channel save করা যায়নি.';
                $feedbackType = 'error';
            }
        }
    } elseif ($action === 'delete_channel') {
        $channelId = trim((string) ($_POST['channel_id'] ?? ''));
        $updatedChannels = array_values(array_filter(
            $channels,
            static fn($channel) => (string) ($channel['id'] ?? '') !== $channelId
        ));

        if (count($updatedChannels) === count($channels)) {
            $feedback = 'Selected channel পাওয়া যায়নি.';
            $feedbackType = 'error';
        } elseif (saveLiveTvChannels($updatedChannels)) {
            $channels = loadLiveTvChannels(true);
            $feedback = 'Channel delete করা হয়েছে.';
        } else {
            $feedback = 'Channel delete করা যায়নি.';
            $feedbackType = 'error';
        }
    }
}

$editId = trim((string) ($_GET['edit'] ?? ''));
$previewId = trim((string) ($_GET['preview'] ?? ''));
$editingChannel = null;
$previewChannel = null;
foreach ($channels as $channel) {
    if (($channel['id'] ?? '') === $editId) {
        $editingChannel = $channel;
    }

    if (($channel['id'] ?? '') === $previewId || ($channel['slug'] ?? '') === $previewId) {
        $previewChannel = $channel;
    }
}

if ($previewChannel === null && !empty($channels)) {
    $previewChannel = $channels[0];
}

$formChannel = $editingChannel ?: [
    'id' => '',
    'slug' => '',
    'name' => '',
    'category' => 'General',
    'language' => 'Bangla',
    'quality' => 'HD',
    'description' => '',
    'stream_url' => '',
    'logo_url' => 'logo.png',
    'accent' => '#1f7ae0',
    'status' => 'active',
];

$activeCount = count(array_filter($channels, static fn($channel) => ($channel['status'] ?? 'active') === 'active'));
$inactiveCount = count($channels) - $activeCount;
$categories = array_values(array_unique(array_map(static fn($channel) => (string) ($channel['category'] ?? 'General'), $channels)));
sort($categories);

$conn->close();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <title>Manage Live TV</title>
  <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
  <style>
    :root {
      --bg: #edf4ff;
      --surface: rgba(255, 255, 255, 0.96);
      --surface-soft: #f6f9ff;
      --primary: #163b65;
      --primary-strong: #0e2b4a;
      --accent: #2b7fff;
      --success: #1e9a60;
      --warning: #f2a100;
      --danger: #d64545;
      --text: #142033;
      --muted: #68778f;
      --border: rgba(22, 59, 101, 0.10);
      --shadow: 0 22px 55px rgba(12, 31, 54, 0.12);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 14px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.16), transparent 26%),
        radial-gradient(circle at bottom right, rgba(43, 127, 255, 0.12), transparent 22%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 40;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 16px 28px;
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
      box-shadow: 0 16px 38px rgba(14, 43, 74, 0.18);
    }

    .nav-group {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .nav-badge,
    .nav-link-btn {
      border: 1px solid rgba(255, 255, 255, 0.14);
      color: #fff;
      text-decoration: none;
      border-radius: 999px;
      padding: 10px 14px;
      background: rgba(255, 255, 255, 0.10);
      font-size: 14px;
    }

    .page {
      max-width: 1320px;
      margin: 0 auto;
      padding: 28px 20px 42px;
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 1.5fr) minmax(300px, 1fr);
      gap: 22px;
      margin-bottom: 22px;
    }

    .hero-card,
    .panel,
    .stat-card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 28px;
      background:
        linear-gradient(135deg, rgba(22, 59, 101, 0.98), rgba(33, 94, 156, 0.92)),
        #163b65;
      color: #fff;
      overflow: hidden;
      position: relative;
    }

    .hero-card::after {
      content: "";
      position: absolute;
      right: -80px;
      top: -70px;
      width: 250px;
      height: 250px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 8px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 13px;
      margin-bottom: 18px;
    }

    .hero h1 {
      margin: 0 0 10px;
      font-size: clamp(30px, 4vw, 42px);
      line-height: 1.1;
    }

    .hero p {
      margin: 0;
      max-width: 680px;
      color: rgba(255, 255, 255, 0.86);
      line-height: 1.7;
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 22px;
    }

    .hero-actions a {
      text-decoration: none;
      color: #fff;
      border-radius: 14px;
      padding: 12px 16px;
      border: 1px solid rgba(255, 255, 255, 0.14);
      background: rgba(255, 255, 255, 0.10);
    }

    .stats {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    .stat-card {
      padding: 20px;
    }

    .stat-label {
      color: var(--muted);
      font-size: 13px;
      margin-bottom: 10px;
    }

    .stat-value {
      font-size: 30px;
      font-weight: 700;
      margin-bottom: 6px;
    }

    .stat-note {
      color: var(--muted);
      font-size: 13px;
    }

    .content-grid {
      display: grid;
      grid-template-columns: minmax(360px, 420px) minmax(0, 1fr);
      gap: 22px;
      align-items: start;
    }

    .panel {
      padding: 24px;
    }

    .player-shell {
      display: grid;
      gap: 16px;
      margin-bottom: 22px;
    }

    .player-wrap {
      border-radius: 22px;
      overflow: hidden;
      background: #091321;
      border: 1px solid var(--border);
      box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.04);
    }

    .player-wrap video {
      width: 100%;
      aspect-ratio: 16 / 9;
      display: block;
      background: #000;
    }

    .player-meta {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 12px;
    }

    .player-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 14px 16px;
      border-radius: 18px;
      background: var(--surface-soft);
      border: 1px solid var(--border);
    }

    .player-controls-copy {
      color: var(--muted);
      font-size: 14px;
      line-height: 1.6;
    }

    .player-controls-tools {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .player-select {
      min-width: 170px;
      border: 1px solid var(--border);
      background: #fff;
      color: var(--text);
      border-radius: 12px;
      padding: 10px 12px;
      font: inherit;
    }

    .player-hint {
      font-size: 13px;
      color: var(--muted);
    }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      margin-bottom: 18px;
    }

    .panel h2 {
      margin: 0 0 6px;
      font-size: 24px;
    }

    .panel p {
      margin: 0;
      color: var(--muted);
      line-height: 1.6;
    }

    .alert {
      border-radius: 14px;
      padding: 14px 16px;
      margin-bottom: 18px;
      font-size: 14px;
    }

    .alert.success {
      background: #eaf8ef;
      color: #156a42;
      border: 1px solid rgba(30, 154, 96, 0.16);
    }

    .alert.error {
      background: #fff0f0;
      color: #9f2f2f;
      border: 1px solid rgba(214, 69, 69, 0.16);
    }

    form {
      display: grid;
      gap: 14px;
    }

    .field-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    label {
      display: block;
      font-size: 14px;
      font-weight: 600;
      margin-bottom: 6px;
    }

    input,
    select,
    textarea {
      width: 100%;
      border: 1px solid var(--border);
      background: var(--surface-soft);
      color: var(--text);
      border-radius: 14px;
      padding: 13px 14px;
      font: inherit;
    }

    textarea {
      min-height: 104px;
      resize: vertical;
    }

    .form-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 4px;
    }

    .btn {
      border: 0;
      border-radius: 14px;
      padding: 12px 18px;
      font: inherit;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }

    .btn-primary {
      background: linear-gradient(135deg, var(--primary), #2b7fff);
      color: #fff;
    }

    .btn-secondary {
      background: #eef4ff;
      color: var(--primary);
      border: 1px solid var(--border);
    }

    .btn-danger {
      background: #fff0f0;
      color: var(--danger);
      border: 1px solid rgba(214, 69, 69, 0.16);
    }

    .directory {
      display: grid;
      gap: 14px;
    }

    .channel-card {
      border: 1px solid var(--border);
      border-radius: 20px;
      background: var(--surface-soft);
      overflow: hidden;
    }

    .channel-banner {
      padding: 18px 20px;
      color: #fff;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }

    .channel-banner small {
      display: inline-block;
      margin-bottom: 8px;
      opacity: 0.85;
      text-transform: uppercase;
      letter-spacing: 0.08em;
    }

    .channel-banner strong {
      display: block;
      font-size: 22px;
    }

    .channel-logo {
      width: 58px;
      height: 58px;
      border-radius: 16px;
      background: rgba(255, 255, 255, 0.16);
      object-fit: cover;
      border: 1px solid rgba(255, 255, 255, 0.22);
      flex: 0 0 58px;
    }

    .channel-body {
      padding: 18px 20px 20px;
    }

    .meta-row {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 10px;
      margin-bottom: 14px;
    }

    .meta-chip {
      padding: 10px 12px;
      border-radius: 14px;
      background: #fff;
      border: 1px solid var(--border);
      font-size: 13px;
      color: var(--muted);
    }

    .meta-chip strong {
      display: block;
      color: var(--text);
      font-size: 14px;
      margin-top: 4px;
    }

    .channel-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 16px;
    }

    .badge {
      display: inline-flex;
      align-items: center;
      border-radius: 999px;
      padding: 8px 12px;
      font-size: 12px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.06em;
    }

    .badge.active {
      background: rgba(30, 154, 96, 0.12);
      color: var(--success);
    }

    .badge.inactive {
      background: rgba(214, 69, 69, 0.10);
      color: var(--danger);
    }

    .empty-state {
      border: 1px dashed var(--border);
      border-radius: 18px;
      padding: 24px;
      text-align: center;
      color: var(--muted);
      background: rgba(255, 255, 255, 0.68);
    }

    @media (max-width: 1080px) {
      .hero,
      .content-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 720px) {
      .navbar {
        padding: 14px 16px;
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
      }

      .stats,
      .field-grid,
      .meta-row,
      .player-meta {
        grid-template-columns: 1fr;
      }

      .page {
        padding-inline: 14px;
      }
    }
  </style>
</head>
<body>
  <header class="navbar">
    <div class="nav-group">
      <div>
        <div style="font-size:13px;opacity:.8;">Admin Control</div>
        <div style="font-size:24px;font-weight:700;">Manage Live TV</div>
      </div>
      <span class="nav-badge"><?= h($admin['admin_name']) ?> | <?= h($admin['admin_category']) ?></span>
    </div>
    <div class="nav-group">
      <a href="admin_dashboard.php" class="nav-link-btn">Dashboard</a>
      <a href="live_tv.php" class="nav-link-btn">Open User TV Page</a>
      <a href="admin_logout.php" class="nav-link-btn">Logout</a>
    </div>
  </header>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Channel Control Panel</span>
        <h1>Maintain your Live TV channel list from one admin page.</h1>
        <p>Add new streams, update category and quality labels, disable inactive sources, and keep the user-facing Live TV page synced from the same saved channel list.</p>
        <div class="hero-actions">
          <a href="#channelForm">Add or Edit Channel</a>
          <a href="#channelDirectory">Review Channel List</a>
        </div>
      </div>
      <div class="stats">
        <div class="stat-card">
          <div class="stat-label">Total Channels</div>
          <div class="stat-value"><?= count($channels) ?></div>
          <div class="stat-note">Saved in the common Live TV source file.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Active Channels</div>
          <div class="stat-value"><?= $activeCount ?></div>
          <div class="stat-note">Visible on the user `live_tv.php` page.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Inactive Channels</div>
          <div class="stat-value"><?= $inactiveCount ?></div>
          <div class="stat-note">Hidden from users but still saved for later use.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Pending Payments</div>
          <div class="stat-value"><?= $pendingPayments ?></div>
          <div class="stat-note">Pulled from the admin dashboard payment queue.</div>
        </div>
      </div>
    </section>

    <section class="panel player-shell" id="previewPlayer">
      <div class="panel-head">
        <div>
          <h2>Channel Preview</h2>
          <p>Selected channel preview now plays in this page. Use the preview button from the saved channel list to switch streams.</p>
        </div>
      </div>
      <?php if ($previewChannel): ?>
        <div class="player-wrap">
          <video id="adminLivePreview" controls autoplay playsinline poster="<?= h($previewChannel['logo_url']) ?>"></video>
        </div>
        <div class="player-controls">
          <div class="player-controls-copy">
            Preview quality can be forced here when the HLS stream exposes multiple levels.
          </div>
          <div class="player-controls-tools">
            <label for="resolutionSelect" class="player-hint">Video Resolution</label>
            <select id="resolutionSelect" class="player-select" disabled>
              <option value="-1">Auto</option>
            </select>
            <span id="resolutionHint" class="player-hint">Loading available qualities...</span>
          </div>
        </div>
        <div class="player-meta">
          <div class="meta-chip">Now Playing<strong><?= h($previewChannel['name']) ?></strong></div>
          <div class="meta-chip">Category<strong><?= h($previewChannel['category']) ?></strong></div>
          <div class="meta-chip">Quality<strong><?= h($previewChannel['quality']) ?></strong></div>
          <div class="meta-chip">Language<strong><?= h($previewChannel['language']) ?></strong></div>
        </div>
        <div style="color:var(--muted);line-height:1.7;">
          <?= h($previewChannel['description']) ?><br>
          <strong style="color:var(--text);">Stream URL:</strong> <?= h($previewChannel['stream_url']) ?>
        </div>
      <?php else: ?>
        <div class="empty-state">Preview করার জন্য এখনো কোনো channel available নেই.</div>
      <?php endif; ?>
    </section>

    <section class="content-grid">
      <div class="panel" id="channelForm">
        <div class="panel-head">
          <div>
            <h2><?= $editingChannel ? 'Edit Channel' : 'Add New Channel' ?></h2>
            <p>Enter stream details carefully. Active channels will appear immediately on the user Live TV page after saving.</p>
          </div>
        </div>

        <?php if ($feedback !== ''): ?>
          <div class="alert <?= h($feedbackType) ?>"><?= h($feedback) ?></div>
        <?php endif; ?>

        <form method="post">
          <input type="hidden" name="action" value="save_channel">
          <input type="hidden" name="channel_id" value="<?= h($formChannel['id']) ?>">

          <div>
            <label for="name">Channel Name</label>
            <input type="text" id="name" name="name" value="<?= h($formChannel['name']) ?>" placeholder="Enter channel name" required>
          </div>

          <div class="field-grid">
            <div>
              <label for="slug">Channel Slug</label>
              <input type="text" id="slug" name="slug" value="<?= h($formChannel['slug']) ?>" placeholder="Optional custom slug">
            </div>
            <div>
              <label for="status">Status</label>
              <select id="status" name="status">
                <option value="active" <?= $formChannel['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $formChannel['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
              </select>
            </div>
          </div>

          <div>
            <label for="stream_url">Stream URL</label>
            <input type="url" id="stream_url" name="stream_url" value="<?= h($formChannel['stream_url']) ?>" placeholder="https://example.com/live.m3u8" required>
          </div>

          <div class="field-grid">
            <div>
              <label for="logo_url">Logo URL</label>
              <input type="url" id="logo_url" name="logo_url" value="<?= h($formChannel['logo_url']) ?>" placeholder="https://example.com/logo.png">
            </div>
            <div>
              <label for="category">Category</label>
              <input type="text" id="category" name="category" list="categoryList" value="<?= h($formChannel['category']) ?>" placeholder="News, Sports, Movies">
              <datalist id="categoryList">
                <?php foreach ($categories as $category): ?>
                  <option value="<?= h($category) ?>">
                <?php endforeach; ?>
              </datalist>
            </div>
            <div>
              <label for="language">Language</label>
              <input type="text" id="language" name="language" value="<?= h($formChannel['language']) ?>" placeholder="Bangla or English">
            </div>
          </div>

          <div class="field-grid">
            <div>
              <label for="quality">Quality Label</label>
              <input type="text" id="quality" name="quality" value="<?= h($formChannel['quality']) ?>" placeholder="HD, Full HD, 4K">
            </div>
            <div>
              <label for="accent">Accent Color</label>
              <input type="text" id="accent" name="accent" value="<?= h($formChannel['accent']) ?>" placeholder="#1f7ae0">
            </div>
          </div>

          <div>
            <label for="description">Short Description</label>
            <textarea id="description" name="description" placeholder="Brief description for the user-facing TV page"><?= h($formChannel['description']) ?></textarea>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editingChannel ? 'Update Channel' : 'Save Channel' ?></button>
            <a href="manage_tv.php" class="btn btn-secondary">Clear Form</a>
          </div>
        </form>
      </div>

      <div class="panel" id="channelDirectory">
        <div class="panel-head">
          <div>
            <h2>Saved Channels</h2>
            <p>All saved channels are listed here. Edit a row to update details or delete entries that you no longer need.</p>
          </div>
        </div>

        <?php if (empty($channels)): ?>
          <div class="empty-state">No Live TV channel has been saved yet.</div>
        <?php else: ?>
          <div class="directory">
            <?php foreach ($channels as $channel): ?>
              <article class="channel-card">
                <div class="channel-banner" style="background:linear-gradient(135deg, <?= h($channel['accent']) ?>, #0e2b4a);">
                  <div>
                    <small><?= h($channel['category']) ?></small>
                    <strong><?= h($channel['name']) ?></strong>
                  </div>
                  <img src="<?= h($channel['logo_url']) ?>" alt="<?= h($channel['name']) ?> logo" class="channel-logo" onerror="this.src='logo.png'">
                </div>
                <div class="channel-body">
                  <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:14px;">
                    <span class="badge <?= h($channel['status']) ?>"><?= h($channel['status']) ?></span>
                    <div style="font-size:13px;color:var(--muted);">Slug: <?= h($channel['slug']) ?></div>
                  </div>
                  <div class="meta-row">
                    <div class="meta-chip">Language<strong><?= h($channel['language']) ?></strong></div>
                    <div class="meta-chip">Quality<strong><?= h($channel['quality']) ?></strong></div>
                    <div class="meta-chip">Category<strong><?= h($channel['category']) ?></strong></div>
                    <div class="meta-chip">Color<strong><?= h($channel['accent']) ?></strong></div>
                  </div>
                  <div style="color:var(--muted);line-height:1.7;word-break:break-word;">
                    <div style="margin-bottom:8px;"><?= h($channel['description']) ?></div>
                    <div><strong style="color:var(--text);">Stream:</strong> <?= h($channel['stream_url']) ?></div>
                    <div style="margin-top:6px;"><strong style="color:var(--text);">Logo:</strong> <?= h($channel['logo_url']) ?></div>
                  </div>
                  <div class="channel-actions">
                    <a href="manage_tv.php?edit=<?= urlencode((string) $channel['id']) ?>" class="btn btn-secondary">Edit</a>
                    <a href="manage_tv.php?preview=<?= urlencode((string) $channel['id']) ?>#previewPlayer" class="btn btn-secondary">Preview</a>
                    <form method="post" onsubmit="return confirm('Delete this channel?');">
                      <input type="hidden" name="action" value="delete_channel">
                      <input type="hidden" name="channel_id" value="<?= h($channel['id']) ?>">
                      <button type="submit" class="btn btn-danger">Delete</button>
                    </form>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </main>
  <?php if ($previewChannel): ?>
    <script>
      (function () {
        const player = document.getElementById('adminLivePreview');
        const streamUrl = <?= json_encode($previewChannel['stream_url']) ?>;
        const resolutionSelect = document.getElementById('resolutionSelect');
        const resolutionHint = document.getElementById('resolutionHint');
        let hlsInstance = null;

        if (!player || !streamUrl) {
          return;
        }

        function setHint(message) {
          if (resolutionHint) {
            resolutionHint.textContent = message;
          }
        }

        function buildResolutionOptions(levels) {
          if (!resolutionSelect) {
            return;
          }

          resolutionSelect.innerHTML = '';

          const autoOption = document.createElement('option');
          autoOption.value = '-1';
          autoOption.textContent = 'Auto';
          resolutionSelect.appendChild(autoOption);

          const uniqueLevels = [];
          const seen = new Set();

          levels.forEach(function (level, index) {
            const height = parseInt(level.height || 0, 10);
            const bitrate = parseInt(level.bitrate || 0, 10);
            const label = height > 0 ? height + 'p' : 'Level ' + (index + 1);
            const key = label + '-' + bitrate;

            if (seen.has(key)) {
              return;
            }

            seen.add(key);
            uniqueLevels.push({
              value: String(index),
              sortHeight: height,
              sortBitrate: bitrate,
              label: bitrate > 0 ? label + ' • ' + Math.round(bitrate / 1000) + ' kbps' : label
            });
          });

          uniqueLevels.sort(function (a, b) {
            if (b.sortHeight !== a.sortHeight) {
              return b.sortHeight - a.sortHeight;
            }
            return b.sortBitrate - a.sortBitrate;
          });

          uniqueLevels.forEach(function (level) {
            const option = document.createElement('option');
            option.value = level.value;
            option.textContent = level.label;
            resolutionSelect.appendChild(option);
          });

          resolutionSelect.disabled = uniqueLevels.length === 0;
          setHint(uniqueLevels.length > 0 ? 'Choose Auto for adaptive playback or lock a fixed quality.' : 'This stream exposes only a single level.');
        }

        if (window.Hls && Hls.isSupported() && streamUrl.endsWith('.m3u8')) {
          hlsInstance = new Hls();
          hlsInstance.loadSource(streamUrl);
          hlsInstance.attachMedia(player);

          hlsInstance.on(Hls.Events.MANIFEST_PARSED, function (event, data) {
            buildResolutionOptions((data && data.levels) || hlsInstance.levels || []);
          });

          hlsInstance.on(Hls.Events.LEVEL_SWITCHED, function (event, data) {
            if (!resolutionSelect) {
              return;
            }

            if (hlsInstance.currentLevel === -1) {
              resolutionSelect.value = '-1';
            } else if (typeof data.level !== 'undefined') {
              resolutionSelect.value = String(data.level);
            }
          });

          if (resolutionSelect) {
            resolutionSelect.addEventListener('change', function () {
              if (!hlsInstance) {
                return;
              }

              const selectedLevel = parseInt(resolutionSelect.value, 10);
              hlsInstance.currentLevel = Number.isNaN(selectedLevel) ? -1 : selectedLevel;
              setHint(selectedLevel === -1 ? 'Adaptive quality is enabled.' : 'Fixed preview quality has been applied.');
            });
          }
        } else {
          player.src = streamUrl;
          if (resolutionSelect) {
            resolutionSelect.disabled = true;
          }
          setHint('Resolution control is available for HLS (.m3u8) streams only.');
        }
      })();
    </script>
  <?php endif; ?>
</body>
</html>
