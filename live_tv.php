<?php
session_start();

if (!isset($_SESSION['userid'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/live_tv_data.php';
require_once __DIR__ . '/user_notification_helper.php';

$conn = getDbConnection();
$userid = (int) $_SESSION['userid'];

$stmt = $conn->prepare("SELECT fullname, theme FROM users WHERE userid = ?");
$stmt->bind_param("i", $userid);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    echo "User not found.";
    exit();
}

$theme = in_array($user['theme'] ?? '', ['dark', 'light']) ? $user['theme'] : 'dark';

$notifStmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC");
$notifStmt->bind_param("i", $userid);
$notifStmt->execute();
$notifResult = $notifStmt->get_result();
$notifications = [];
while ($notif = $notifResult->fetch_assoc()) {
    $notif['message'] = formatUserNotificationMessage($conn, $userid, (string) ($notif['message'] ?? ''));
    $notifications[] = $notif;
}
$notifStmt->close();
$unreadCount = count($notifications);

$channels = loadLiveTvChannels(false);

if (empty($channels)) {
    $channels = getDefaultLiveTvChannels();
}

$selectedSlug = trim((string) ($_GET['stream'] ?? $channels[0]['slug']));
$selectedChannel = $channels[0];
foreach ($channels as $channel) {
    if ($channel['slug'] === $selectedSlug) {
        $selectedChannel = $channel;
        break;
    }
}

$categories = array_values(array_unique(array_map(static fn($channel) => $channel['category'], $channels)));
sort($categories);

$conn->close();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Live TV</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
  <style>
    :root {
      --bg: #f3f7ff;
      --panel: rgba(255, 255, 255, 0.96);
      --panel-soft: #f8fbff;
      --text: #162033;
      --muted: #66758c;
      --border: rgba(19, 57, 99, 0.10);
      --primary: #153b68;
      --primary-soft: #2d79cf;
      --success: #1d9c62;
      --shadow: 0 22px 60px rgba(15, 36, 64, 0.12);
    }

    html[data-theme='dark'] {
      --bg: #0f1724;
      --panel: rgba(19, 28, 42, 0.94);
      --panel-soft: #162132;
      --text: #e8edf7;
      --muted: #98a6bc;
      --border: rgba(152, 166, 188, 0.12);
      --primary: #6aa8ff;
      --primary-soft: #89bcff;
      --shadow: 0 22px 60px rgba(0, 0, 0, 0.28);
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", sans-serif;
      background: var(--bg);
      color: var(--text);
      padding-top: 80px;
    }

    .topbar {
      position: fixed;
      inset: 0 0 auto 0;
      z-index: 1040;
      backdrop-filter: blur(12px);
      background: color-mix(in srgb, var(--panel) 92%, transparent);
      border-bottom: 1px solid var(--border);
    }

    .topbar-inner {
      width: min(1280px, calc(100% - 24px));
      margin: 0 auto;
      min-height: 70px;
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .menu-trigger,
    .icon-btn,
    .logout-btn {
      border: 1px solid var(--border);
      background: var(--panel-soft);
      color: var(--text);
      border-radius: 14px;
      min-height: 44px;
      padding: 0 16px;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
    }

    .menu-trigger:hover,
    .icon-btn:hover,
    .logout-btn:hover {
      background: color-mix(in srgb, var(--panel-soft) 80%, var(--primary) 20%);
      color: var(--text);
    }

    .brand-block {
      display: flex;
      flex-direction: column;
      line-height: 1.2;
    }

    .brand-block strong { font-size: 18px; font-weight: 700; }
    .brand-block span { color: var(--muted); font-size: 13px; }

    .topbar-actions {
      margin-left: auto;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .welcome-chip {
      padding: 10px 14px;
      border-radius: 999px;
      background: color-mix(in srgb, var(--panel-soft) 80%, var(--primary) 20%);
      border: 1px solid var(--border);
      color: var(--muted);
      font-size: 13px;
      white-space: nowrap;
    }

    .notification-menu {
      min-width: 320px;
      max-height: 320px;
      overflow-y: auto;
      border: 1px solid var(--border);
      background: var(--panel);
      box-shadow: var(--shadow);
    }

    .notification-menu .dropdown-item-text {
      color: var(--text);
      white-space: normal;
      padding: 12px 14px;
    }

    .offcanvas {
      background: var(--panel);
      color: var(--text);
      border-right: 1px solid var(--border);
    }

    .offcanvas-header {
      border-color: var(--border) !important;
    }

    .page-shell {
      width: min(1280px, calc(100% - 24px));
      margin: 0 auto 24px;
    }

    .hero {
      margin-bottom: 14px;
    }

    .hero-card,
    .panel-card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 18px;
      box-shadow: 0 12px 30px rgba(15, 36, 64, 0.08);
    }

    .hero-card {
      padding: 18px 20px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }

    .hero-kicker {
      display: inline-flex;
      padding: 7px 11px;
      border-radius: 999px;
      background: color-mix(in srgb, var(--panel-soft) 86%, var(--primary) 14%);
      color: var(--primary);
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .hero-card h1 {
      margin: 10px 0 6px;
      font-size: clamp(22px, 2.8vw, 28px);
      line-height: 1.15;
    }

    .hero-card p {
      margin: 0;
      max-width: 640px;
      color: var(--muted);
      line-height: 1.55;
      font-size: 14px;
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: 14px;
    }

    .hero-btn {
      text-decoration: none;
      padding: 10px 13px;
      border-radius: 10px;
      font-weight: 600;
      border: 1px solid var(--border);
      color: var(--text);
      background: var(--panel-soft);
    }

    .hero-btn.primary {
      background: var(--primary);
      color: #fff;
      border-color: var(--primary);
    }

    .hero-mini-stats {
      display: flex;
      align-items: stretch;
      gap: 8px;
      min-width: 180px;
    }

    .mini-stat {
      padding: 12px 14px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
    }

    .mini-stat strong {
      display: block;
      font-size: 18px;
      line-height: 1.1;
    }

    .mini-stat span {
      display: block;
      margin-top: 5px;
      color: var(--muted);
      font-size: 12px;
    }

    .content-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.3fr) minmax(320px, 0.7fr);
      gap: 14px;
      align-items: start;
    }

    .panel-card { padding: 16px; }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-bottom: 14px;
      flex-wrap: wrap;
    }

    .panel-head h2 { margin: 0; font-size: 20px; }
    .panel-head p { margin: 4px 0 0; color: var(--muted); line-height: 1.5; font-size: 14px; }

    .player-wrap {
      border-radius: 16px;
      overflow: hidden;
      background: #000;
      border: 1px solid rgba(255,255,255,0.06);
    }

    .player-wrap video {
      display: block;
      width: 100%;
      aspect-ratio: 16 / 9;
      background: #000;
    }

    .player-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
      margin-bottom: 12px;
    }

    .player-title {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .player-logo {
      width: 46px;
      height: 46px;
      border-radius: 12px;
      object-fit: cover;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .player-title h3 {
      margin: 0 0 4px;
      font-size: 19px;
    }

    .player-title p {
      margin: 0;
      color: var(--muted);
      font-size: 12px;
    }

    .channel-meta {
      margin-top: 12px;
    }

    .meta-card {
      padding: 12px 14px;
      border-radius: 14px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .meta-card span {
      display: block;
      color: var(--muted);
      font-size: 12px;
      margin-bottom: 6px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }

    .meta-card strong {
      font-size: 14px;
      line-height: 1.5;
    }

    .channel-tools {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      margin-top: 10px;
    }

    .tool-chip {
      border: 1px solid var(--border);
      background: var(--panel-soft);
      color: var(--text);
      border-radius: 999px;
      padding: 7px 10px;
      font-size: 12px;
      font-weight: 600;
    }

    .search-row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 180px;
      gap: 12px;
      margin-bottom: 12px;
    }

    .search-row input,
    .search-row select {
      height: 44px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: #fff;
      color: #162033;
      padding: 0 14px;
      font: inherit;
    }

    html[data-theme='dark'] .search-row input,
    html[data-theme='dark'] .search-row select {
      background: #111b2a;
      color: #e8edf7;
    }

    .search-row input {
      width: 100%;
    }

    .channel-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 12px;
    }

    .channel-card {
      display: grid;
      grid-template-columns: 120px minmax(0, 1fr);
      text-decoration: none;
      color: var(--text);
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--panel);
      overflow: hidden;
      transition: border-color 0.2s ease, background 0.2s ease;
    }

    .channel-card:hover {
      border-color: color-mix(in srgb, var(--primary) 28%, var(--border));
      background: var(--panel-soft);
      color: var(--text);
    }

    .channel-card.active {
      outline: 1px solid color-mix(in srgb, var(--primary) 55%, transparent);
      background: var(--panel-soft);
    }

    .channel-banner {
      padding: 14px;
      color: #fff;
      min-height: 100%;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 10px;
    }

    .channel-banner-copy {
      display: flex;
      flex-direction: column;
      justify-content: flex-end;
      gap: 6px;
    }

    .channel-banner strong {
      font-size: 16px;
      line-height: 1.2;
    }

    .channel-banner span {
      font-size: 11px;
      opacity: 0.86;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }

    .channel-logo {
      width: 38px;
      height: 38px;
      border-radius: 10px;
      object-fit: cover;
      background: rgba(255, 255, 255, 0.16);
      border: 1px solid rgba(255, 255, 255, 0.22);
      flex: 0 0 44px;
    }

    .channel-body {
      padding: 14px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .channel-body p {
      margin: 0 0 10px;
      color: var(--muted);
      line-height: 1.5;
      font-size: 12px;
    }

    .channel-tags {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }

    .tag {
      padding: 5px 8px;
      border-radius: 999px;
      background: rgba(21, 59, 104, 0.08);
      color: var(--primary);
      font-size: 11px;
      font-weight: 700;
    }

    .empty-state {
      padding: 28px 18px;
      text-align: center;
      color: var(--muted);
      font-weight: 600;
      border: 1px dashed var(--border);
      border-radius: 20px;
    }

    @media (max-width: 1080px) {
      .hero,
      .content-grid {
        grid-template-columns: 1fr;
      }

      .hero-card {
        flex-direction: column;
        align-items: flex-start;
      }
    }

    @media (max-width: 720px) {
      body { padding-top: 74px; }
      .topbar-inner, .page-shell { width: min(100% - 16px, 1280px); }
      .welcome-chip { display: none; }
      .hero-actions { flex-direction: column; }
      .hero-btn { width: 100%; justify-content: center; }
      .hero-mini-stats { width: 100%; flex-direction: column; }
      .search-row,
      .channel-card { grid-template-columns: 1fr; }
      .logout-btn span, .menu-trigger span { display: none; }
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <button class="menu-trigger" type="button" data-bs-toggle="offcanvas" data-bs-target="#userAppDrawer" aria-controls="userAppDrawer">
        <i class="bi bi-list fs-5"></i>
        <span>Menu</span>
      </button>
      <div class="brand-block">
        <strong>Live TV</strong>
        <span>Simple channel view</span>
      </div>
      <div class="topbar-actions">
        <div class="welcome-chip">Welcome, <?= h($user['fullname']) ?></div>
        <div class="dropdown">
          <button class="icon-btn position-relative" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadCount > 0): ?>
              <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notifCount"><?= $unreadCount ?></span>
            <?php endif; ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end notification-menu" aria-labelledby="notificationDropdown">
            <?php if (!empty($notifications)): ?>
              <?php foreach ($notifications as $notif): ?>
                <li><span class="dropdown-item-text"><?= h($notif['message']) ?></span></li>
              <?php endforeach; ?>
            <?php else: ?>
              <li><span class="dropdown-item-text">No new notifications</span></li>
            <?php endif; ?>
          </ul>
        </div>
        <a href="logout.php" class="logout-btn">
          <i class="bi bi-box-arrow-right"></i>
          <span>Logout</span>
        </a>
      </div>
    </div>
  </header>

  <?php include __DIR__ . '/app_drawer_user.php'; ?>

  <main class="page-shell">
    <section class="hero">
      <div class="hero-card">
        <div>
          <span class="hero-kicker">Live TV</span>
          <h1>Simple live channel view.</h1>
          <p>Pick a channel and watch. Search and category filter stay available when you need them.</p>
          <div class="hero-actions">
            <a href="#playerSection" class="hero-btn primary">Open Player</a>
            <a href="dashboard.php" class="hero-btn">Dashboard</a>
          </div>
        </div>
        <div class="hero-mini-stats">
          <div class="mini-stat">
            <strong><?= h($selectedChannel['name']) ?></strong>
            <span>Now playing</span>
          </div>
          <div class="mini-stat">
            <strong><?= count($channels) ?></strong>
            <span>Available channels</span>
          </div>
        </div>
      </div>
    </section>

    <section class="content-grid">
      <div class="panel-card" id="playerSection">
        <div class="panel-head">
          <div>
            <h2>Live Player</h2>
            <p>Selected channel</p>
          </div>
        </div>

        <div class="player-header">
          <div class="player-title">
            <img src="<?= h($selectedChannel['logo_url']) ?>" alt="<?= h($selectedChannel['name']) ?> logo" class="player-logo" onerror="this.src='logo.png'">
            <div>
              <h3 id="channelTitle"><?= h($selectedChannel['name']) ?></h3>
              <p><?= h($selectedChannel['category']) ?> | <?= h($selectedChannel['quality']) ?> | <?= h($selectedChannel['language']) ?></p>
            </div>
          </div>
        </div>

        <div class="player-wrap">
          <video id="livePlayer" controls autoplay playsinline poster="<?= h($selectedChannel['logo_url']) ?>"></video>
        </div>

        <div class="channel-meta">
          <div class="meta-card">
            <span>Description</span>
            <strong id="channelDescription"><?= h($selectedChannel['description']) ?></strong>
          </div>
        </div>

        <div class="channel-tools">
          <span class="tool-chip"><?= h($selectedChannel['category']) ?></span>
          <span class="tool-chip"><?= h($selectedChannel['quality']) ?></span>
          <span class="tool-chip"><?= h($selectedChannel['language']) ?></span>
        </div>
      </div>

      <div class="panel-card">
        <div class="panel-head">
          <div>
            <h2>Channel Directory</h2>
            <p>Search or filter</p>
          </div>
        </div>

        <div class="search-row">
          <input type="text" id="channelSearch" placeholder="Search channels">
          <select id="channelCategory">
            <option value="">All Categories</option>
            <?php foreach ($categories as $category): ?>
              <option value="<?= h($category) ?>"><?= h($category) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="channel-grid" id="channelGrid">
          <?php foreach ($channels as $channel): ?>
            <a
              href="?stream=<?= h($channel['slug']) ?>"
              class="channel-card <?= $selectedChannel['slug'] === $channel['slug'] ? 'active' : '' ?>"
              data-name="<?= h(strtolower($channel['name'])) ?>"
              data-category="<?= h($channel['category']) ?>"
            >
              <div class="channel-banner" style="background: linear-gradient(135deg, <?= h($channel['accent']) ?>, color-mix(in srgb, <?= h($channel['accent']) ?> 62%, #0b1b31 38%));">
                <div class="channel-banner-copy">
                  <span><?= h($channel['category']) ?></span>
                  <strong><?= h($channel['name']) ?></strong>
                </div>
                <img src="<?= h($channel['logo_url']) ?>" alt="<?= h($channel['name']) ?> logo" class="channel-logo" onerror="this.src='logo.png'">
              </div>
              <div class="channel-body">
                <p><?= h($channel['description']) ?></p>
                <div class="channel-tags">
                  <span class="tag"><?= h($channel['language']) ?></span>
                  <span class="tag"><?= h($channel['quality']) ?></span>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>

        <div class="empty-state" id="channelEmptyState" style="display:none;">
          No channel matched the current search or category filter.
        </div>
      </div>
    </section>
  </main>

  <script>
    const notifIcon = document.getElementById('notificationDropdown');
    const notifCountBadge = document.getElementById('notifCount');
    const channelSearch = document.getElementById('channelSearch');
    const channelCategory = document.getElementById('channelCategory');
    const channelCards = document.querySelectorAll('.channel-card');
    const channelEmptyState = document.getElementById('channelEmptyState');
    const livePlayer = document.getElementById('livePlayer');
    const streamUrl = <?= json_encode($selectedChannel['stream_url']) ?>;

    if (notifIcon) {
      notifIcon.addEventListener('click', function () {
        fetch('mark_notifications_read.php', {
          method: 'POST',
          credentials: 'same-origin'
        })
        .then(function (res) {
          return res.json();
        })
        .then(function (data) {
          if (data.success && notifCountBadge) {
            notifCountBadge.style.display = 'none';
          }
        })
        .catch(console.error);
      });
    }

    function loadStream(url) {
      if (!livePlayer || !url) {
        return;
      }

      if (window.Hls && Hls.isSupported() && url.endsWith('.m3u8')) {
        const hls = new Hls();
        hls.loadSource(url);
        hls.attachMedia(livePlayer);
      } else {
        livePlayer.src = url;
      }
    }

    function filterChannels() {
      const keyword = channelSearch ? channelSearch.value.trim().toLowerCase() : '';
      const category = channelCategory ? channelCategory.value : '';
      let visibleCount = 0;

      channelCards.forEach(function (card) {
        const name = card.dataset.name || '';
        const cardCategory = card.dataset.category || '';
        const matched = (keyword === '' || name.includes(keyword)) && (category === '' || cardCategory === category);
        card.style.display = matched ? '' : 'none';
        if (matched) {
          visibleCount++;
        }
      });

      if (channelEmptyState) {
        channelEmptyState.style.display = visibleCount === 0 ? '' : 'none';
      }
    }

    if (channelSearch) {
      channelSearch.addEventListener('input', filterChannels);
    }

    if (channelCategory) {
      channelCategory.addEventListener('change', filterChannels);
    }

    filterChannels();
    loadStream(streamUrl);
  </script>
</body>
</html>
