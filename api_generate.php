<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();
$adminId = (int) $_SESSION['admin_id'];

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function ensureApiTokenTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS app_api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_name VARCHAR(120) NOT NULL DEFAULT 'Android App',
            api_token VARCHAR(128) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_by INT NOT NULL,
            last_used_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function generateApiToken(): string
{
    return 'app_' . bin2hex(random_bytes(24));
}

ensureApiTokenTable($conn);

$adminStmt = $conn->prepare("SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ? LIMIT 1");
$adminStmt->bind_param("i", $adminId);
$adminStmt->execute();
$adminResult = $adminStmt->get_result();
$admin = $adminResult ? ($adminResult->fetch_assoc() ?: []) : [];
$adminStmt->close();

$flash = '';
$flashType = 'success';
$generatedToken = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'generate') {
        $tokenName = trim((string) ($_POST['token_name'] ?? 'Android App'));
        if ($tokenName === '') {
            $tokenName = 'Android App';
        }
        $tokenName = mb_substr($tokenName, 0, 120);
        $generatedToken = generateApiToken();

        $disableStmt = $conn->prepare("UPDATE app_api_tokens SET status = 'inactive' WHERE status = 'active'");
        $disableStmt->execute();
        $disableStmt->close();

        $insertStmt = $conn->prepare("
            INSERT INTO app_api_tokens (token_name, api_token, status, created_by)
            VALUES (?, ?, 'active', ?)
        ");
        $insertStmt->bind_param("ssi", $tokenName, $generatedToken, $adminId);
        $ok = $insertStmt->execute();
        $insertStmt->close();

        if ($ok) {
            $flash = 'New API token generated successfully. Save it in your Android app.';
        } else {
            $flash = 'API token could not be generated.';
            $flashType = 'error';
            $generatedToken = '';
        }
    } elseif ($action === 'revoke') {
        $revokeStmt = $conn->prepare("UPDATE app_api_tokens SET status = 'inactive' WHERE status = 'active'");
        $revokeStmt->execute();
        $revokeStmt->close();
        $flash = 'Active API token revoked.';
    }
}

$activeToken = null;
$tokenResult = $conn->query("
    SELECT id, token_name, api_token, status, last_used_at, created_at
    FROM app_api_tokens
    WHERE status = 'active'
    ORDER BY id DESC
    LIMIT 1
");
if ($tokenResult) {
    $activeToken = $tokenResult->fetch_assoc() ?: null;
}

$baseUrl = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\');

$endpoints = [
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=users',
        'title' => 'All Users',
        'note' => 'Returns basic user list for Android app screens.',
    ],
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=user&user_id=1',
        'title' => 'Single User',
        'note' => 'Returns a single user profile using user ID.',
    ],
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=employees',
        'title' => 'All Employees',
        'note' => 'Returns employee list from the admin and employee module.',
    ],
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=employee&employee_id=1',
        'title' => 'Single Employee',
        'note' => 'Returns a single employee profile using employee ID.',
    ],
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=chat_users',
        'title' => 'Chat User Conversations',
        'note' => 'Returns users who already have message conversations with latest chat preview.',
    ],
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=conversation&user_id=1',
        'title' => 'Conversation History',
        'note' => 'Returns full admin-user message history for a selected user.',
    ],
    [
        'method' => 'POST',
        'path' => $baseUrl . '/api_app.php',
        'title' => 'Send Conversation Message',
        'note' => 'Use POST with endpoint=send_message, user_id and message to send admin-side chat replies.',
    ],
    [
        'method' => 'GET',
        'path' => $baseUrl . '/api_app.php?endpoint=dashboard_summary',
        'title' => 'Dashboard Summary',
        'note' => 'Returns total users, active users and payment pending count.',
    ],
];

$currentTokenValue = $generatedToken !== '' ? $generatedToken : (string) ($activeToken['api_token'] ?? 'No active token generated yet');
$currentTokenName = (string) ($activeToken['token_name'] ?? 'Android App');
$currentTokenCreatedAt = !empty($activeToken['created_at']) ? date('d M Y, h:i A', strtotime((string) $activeToken['created_at'])) : 'Not available';
$currentTokenLastUsed = !empty($activeToken['last_used_at']) ? date('d M Y, h:i A', strtotime((string) $activeToken['last_used_at'])) : 'Not used yet';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>API Generate</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg: #edf3fa;
      --panel: rgba(255, 255, 255, 0.96);
      --panel-soft: #f6f9fd;
      --primary: #1560d7;
      --primary-deep: #0d4ba8;
      --primary-soft: #dce9ff;
      --text: #10233d;
      --muted: #617795;
      --border: rgba(20, 55, 97, 0.1);
      --success: #1c9d66;
      --danger: #d95061;
      --shadow: 0 24px 60px rgba(18, 42, 72, 0.14);
      --shadow-soft: 0 14px 34px rgba(18, 42, 72, 0.08);
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: 'Outfit', sans-serif;
      background:
        radial-gradient(circle at top left, rgba(21, 96, 215, 0.14), transparent 26%),
        radial-gradient(circle at right top, rgba(39, 174, 96, 0.08), transparent 18%),
        linear-gradient(180deg, #f9fbff 0%, var(--bg) 100%);
      color: var(--text);
    }

    .page {
      width: min(1180px, calc(100% - 28px));
      margin: 22px auto 36px;
    }

    .topbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      margin-bottom: 18px;
      padding: 16px 18px;
      border-radius: 22px;
      background: rgba(255, 255, 255, 0.9);
      border: 1px solid var(--border);
      box-shadow: var(--shadow-soft);
    }

    .topbar-title {
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .topbar-title strong {
      font-size: 20px;
    }

    .topbar-title span {
      color: var(--muted);
      font-size: 14px;
    }

    .topbar-actions {
      display: flex;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
    }

    .hero,
    .panel {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 28px;
      box-shadow: var(--shadow);
    }

    .hero {
      display: grid;
      grid-template-columns: 1.2fr 0.8fr;
      gap: 22px;
      padding: 28px;
      margin-bottom: 22px;
      overflow: hidden;
      position: relative;
    }

    .hero::after {
      content: "";
      position: absolute;
      inset: auto -60px -70px auto;
      width: 220px;
      height: 220px;
      border-radius: 50%;
      background: rgba(21, 96, 215, 0.08);
    }

    .hero-main {
      padding: 8px 4px 8px 2px;
      position: relative;
      z-index: 1;
    }

    .eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 8px 13px;
      border-radius: 999px;
      background: rgba(21, 96, 215, 0.1);
      color: var(--primary);
      font-size: 13px;
      font-weight: 700;
    }

    h1 {
      margin: 18px 0 10px;
      font-size: clamp(28px, 4vw, 42px);
      line-height: 1.08;
    }

    .hero-main p {
      margin: 0;
      max-width: 640px;
      color: var(--muted);
      line-height: 1.7;
      font-size: 15px;
    }

    .hero-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
      margin-top: 22px;
    }

    .hero-chip {
      padding: 14px 15px;
      border-radius: 18px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .hero-chip span {
      display: block;
      font-size: 12px;
      color: var(--muted);
      margin-bottom: 7px;
    }

    .hero-chip strong {
      display: block;
      font-size: 15px;
      line-height: 1.35;
      word-break: break-word;
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 24px;
    }

    .hero-link {
      text-decoration: none;
      border-radius: 15px;
      padding: 12px 17px;
      font-weight: 700;
      border: 1px solid var(--border);
      color: var(--text);
      background: #fff;
    }

    .hero-link.primary {
      color: #fff;
      background: linear-gradient(135deg, var(--primary), var(--primary-deep));
      border-color: transparent;
    }

    .hero-side {
      display: grid;
      gap: 14px;
      position: relative;
      z-index: 1;
    }

    .stat-card {
      padding: 20px;
      border-radius: 24px;
      background: linear-gradient(180deg, #ffffff, var(--panel-soft));
      border: 1px solid var(--border);
    }

    .stat-label {
      color: var(--muted);
      font-size: 13px;
      margin-bottom: 8px;
    }

    .stat-value {
      font-size: 24px;
      font-weight: 800;
      word-break: break-all;
    }

    .stat-note {
      margin-top: 10px;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.55;
    }

    .layout {
      display: grid;
      grid-template-columns: 1.02fr 0.98fr;
      gap: 20px;
    }

    .panel {
      padding: 24px;
    }

    .panel h2 {
      margin: 0 0 8px;
      font-size: 22px;
    }

    .panel p.lead {
      margin: 0 0 20px;
      color: var(--muted);
      line-height: 1.65;
      font-size: 14px;
    }

    .alert {
      padding: 14px 16px;
      border-radius: 16px;
      margin-bottom: 18px;
      font-size: 14px;
      font-weight: 600;
    }

    .alert.success {
      background: rgba(28, 157, 102, 0.1);
      color: var(--success);
      border: 1px solid rgba(28, 157, 102, 0.18);
    }

    .alert.error {
      background: rgba(217, 80, 97, 0.1);
      color: var(--danger);
      border: 1px solid rgba(217, 80, 97, 0.18);
    }

    .token-box {
      padding: 18px 18px;
      border-radius: 20px;
      background:
        radial-gradient(circle at top right, rgba(66, 133, 244, 0.18), transparent 28%),
        linear-gradient(145deg, #0e1e35, #122949);
      color: #dce8ff;
      font-size: 14px;
      line-height: 1.7;
      word-break: break-all;
      margin-bottom: 16px;
      border: 1px solid rgba(255, 255, 255, 0.08);
      box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.06);
    }

    .token-meta {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
      margin-bottom: 18px;
    }

    .token-meta-card {
      padding: 14px 15px;
      border-radius: 16px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .token-meta-card span {
      display: block;
      color: var(--muted);
      font-size: 12px;
      margin-bottom: 6px;
    }

    .token-meta-card strong {
      display: block;
      font-size: 14px;
      line-height: 1.45;
    }

    .grid {
      display: grid;
      gap: 16px;
    }

    label {
      display: block;
      margin-bottom: 8px;
      font-size: 13px;
      font-weight: 700;
      color: var(--muted);
    }

    input[type="text"] {
      width: 100%;
      border: 1px solid var(--border);
      background: #fff;
      border-radius: 16px;
      padding: 14px 15px;
      font: inherit;
      color: var(--text);
      box-shadow: inset 0 1px 2px rgba(18, 42, 72, 0.03);
    }

    .form-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 18px;
    }

    .btn {
      border: 0;
      border-radius: 14px;
      padding: 13px 18px;
      font: inherit;
      font-weight: 700;
      cursor: pointer;
    }

    .btn.primary {
      background: linear-gradient(135deg, var(--primary), var(--primary-deep));
      color: #fff;
    }

    .btn.secondary {
      background: #eef4fb;
      color: var(--text);
      border: 1px solid var(--border);
    }

    .tips {
      display: grid;
      gap: 12px;
      margin-top: 18px;
    }

    .tip-card {
      display: flex;
      gap: 12px;
      padding: 14px 15px;
      border-radius: 18px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
    }

    .tip-index {
      width: 32px;
      height: 32px;
      flex: 0 0 32px;
      display: grid;
      place-items: center;
      border-radius: 50%;
      background: var(--primary-soft);
      color: var(--primary);
      font-weight: 800;
      font-size: 13px;
    }

    .tip-card strong {
      display: block;
      margin-bottom: 4px;
      font-size: 15px;
    }

    .tip-card p {
      margin: 0;
      color: var(--muted);
      line-height: 1.6;
      font-size: 13px;
    }

    .endpoint-list {
      display: grid;
      gap: 14px;
    }

    .endpoint-card {
      border: 1px solid var(--border);
      border-radius: 20px;
      background: var(--panel-soft);
      padding: 16px;
    }

    .endpoint-top {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 10px;
    }

    .method {
      padding: 7px 10px;
      border-radius: 999px;
      background: rgba(21, 96, 215, 0.12);
      color: var(--primary);
      font-size: 12px;
      font-weight: 800;
    }

    .endpoint-title {
      font-size: 16px;
      font-weight: 700;
    }

    .endpoint-url {
      font-family: Consolas, monospace;
      padding: 12px 14px;
      border-radius: 14px;
      background: #fff;
      border: 1px solid var(--border);
      color: #183861;
      word-break: break-all;
      font-size: 13px;
    }

    .small-note {
      margin-top: 10px;
      color: var(--muted);
      line-height: 1.6;
      font-size: 13px;
    }

    .code {
      margin-top: 18px;
      padding: 16px;
      border-radius: 18px;
      background: #0f1d32;
      color: #dce8ff;
      font-family: Consolas, monospace;
      font-size: 13px;
      overflow: auto;
      line-height: 1.7;
    }

    .bottom-grid {
      display: grid;
      grid-template-columns: 1.1fr 0.9fr;
      gap: 20px;
      margin-top: 20px;
    }

    .guide-list {
      display: grid;
      gap: 12px;
      margin-top: 8px;
    }

    .guide-row {
      display: flex;
      justify-content: space-between;
      gap: 16px;
      padding: 14px 15px;
      border-radius: 16px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
    }

    .guide-row span {
      color: var(--muted);
      font-size: 13px;
    }

    .guide-row strong {
      text-align: right;
      font-size: 14px;
      word-break: break-word;
    }

    @media (max-width: 920px) {
      .topbar,
      .hero,
      .layout,
      .bottom-grid {
        grid-template-columns: 1fr;
      }

      .hero-grid,
      .token-meta {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 640px) {
      .page {
        width: min(100%, calc(100% - 18px));
      }

      .topbar {
        padding: 14px;
      }

      .hero,
      .panel {
        border-radius: 22px;
      }

      .hero,
      .panel {
        padding: 18px;
      }

      .hero-actions,
      .topbar-actions,
      .form-actions {
        flex-direction: column;
      }

      .hero-link,
      .btn {
        width: 100%;
        text-align: center;
      }
    }
  </style>
</head>
<body>
  <div class="page">
    <div class="topbar">
      <div class="topbar-title">
        <strong>API Generate</strong>
        <span>Secure Android app integration, access tokens and ready JSON endpoints</span>
      </div>
      <div class="topbar-actions">
        <a href="admin_dashboard.php" class="hero-link">Back to Dashboard</a>
        <a href="api_app.php?endpoint=dashboard_summary" target="_blank" class="hero-link primary">Test JSON API</a>
      </div>
    </div>

    <section class="hero">
      <div class="hero-main">
        <span class="eyebrow">Android API Access</span>
        <h1>Generate secure API access for your Android application.</h1>
        <p>Create one active token, connect your Android app with authorization headers, and use the ready endpoints below to load users, profile details, and dashboard summary data from this system.</p>
        <div class="hero-grid">
          <div class="hero-chip">
            <span>Admin</span>
            <strong><?= h((string) ($admin['admin_name'] ?? 'Admin')) ?></strong>
          </div>
          <div class="hero-chip">
            <span>Role</span>
            <strong><?= h((string) ($admin['admin_category'] ?? 'Not set')) ?></strong>
          </div>
          <div class="hero-chip">
            <span>Email</span>
            <strong><?= h((string) ($admin['email'] ?? 'No email available')) ?></strong>
          </div>
        </div>
        <div class="hero-actions">
          <a href="#tokenPanel" class="hero-link primary">Generate Token</a>
          <a href="#endpointPanel" class="hero-link">View Endpoints</a>
        </div>
      </div>
      <div class="hero-side">
        <div class="stat-card">
          <div class="stat-label">Logged In Admin</div>
          <div class="stat-value"><?= h((string) ($admin['admin_name'] ?? 'Admin')) ?></div>
          <div class="stat-note">Current panel owner for API token generation and app access control.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Active Token</div>
          <div class="stat-value"><?= $activeToken ? 'Available' : 'Not generated' ?></div>
          <div class="stat-note">Only one active token remains enabled at a time for simpler control.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">API Base</div>
          <div class="stat-value" style="font-size:16px;"><?= h($baseUrl . '/api_app.php') ?></div>
          <div class="stat-note">Use this base path from Android Retrofit, Volley, OkHttp or any HTTP client.</div>
        </div>
      </div>
    </section>

    <section class="layout">
      <div class="panel" id="tokenPanel">
        <h2>Generate Token</h2>
        <p class="lead">Generate one active token for your Android app. Creating a new token automatically disables the previous token so you always have a single active access key.</p>

        <?php if ($flash !== ''): ?>
          <div class="alert <?= h($flashType) ?>"><?= h($flash) ?></div>
        <?php endif; ?>

        <div class="token-box"><?= h($currentTokenValue) ?></div>

        <div class="token-meta">
          <div class="token-meta-card">
            <span>Token Name</span>
            <strong><?= h($currentTokenName) ?></strong>
          </div>
          <div class="token-meta-card">
            <span>Status</span>
            <strong><?= $activeToken ? 'Active and ready' : 'No active token' ?></strong>
          </div>
          <div class="token-meta-card">
            <span>Created At</span>
            <strong><?= h($currentTokenCreatedAt) ?></strong>
          </div>
          <div class="token-meta-card">
            <span>Last Used</span>
            <strong><?= h($currentTokenLastUsed) ?></strong>
          </div>
        </div>

        <form method="POST" class="grid">
          <div>
            <label for="token_name">Token Name</label>
            <input type="text" id="token_name" name="token_name" placeholder="Android App" value="<?= h((string) ($activeToken['token_name'] ?? 'Android App')) ?>">
          </div>
          <div class="form-actions">
            <button type="submit" class="btn primary" name="action" value="generate">Generate New Token</button>
            <button type="submit" class="btn secondary" name="action" value="revoke">Revoke Token</button>
          </div>
        </form>

        <div class="small-note">
          Send this token from Android app using `Authorization: Bearer YOUR_TOKEN` header or `X-API-KEY: YOUR_TOKEN`.
        </div>

        <div class="tips">
          <div class="tip-card">
            <div class="tip-index">1</div>
            <div>
              <strong>Generate your token</strong>
              <p>Create a token here and keep only the latest token inside your Android app configuration.</p>
            </div>
          </div>
          <div class="tip-card">
            <div class="tip-index">2</div>
            <div>
              <strong>Use authorization header</strong>
              <p>Send the token in every request so the API can verify your app before returning JSON.</p>
            </div>
          </div>
          <div class="tip-card">
            <div class="tip-index">3</div>
            <div>
              <strong>Rotate token anytime</strong>
              <p>If token leaks or app changes, generate a new one and the old token becomes inactive instantly.</p>
            </div>
          </div>
        </div>
      </div>

      <div class="panel" id="endpointPanel">
        <h2>Available Endpoints</h2>
        <p class="lead">Use these endpoints from your Android app after sending the generated token in the request header.</p>

        <div class="endpoint-list">
          <?php foreach ($endpoints as $endpoint): ?>
            <div class="endpoint-card">
              <div class="endpoint-top">
                <span class="method"><?= h($endpoint['method']) ?></span>
                <div class="endpoint-title"><?= h($endpoint['title']) ?></div>
              </div>
              <div class="endpoint-url"><?= h($endpoint['path']) ?></div>
              <div class="small-note"><?= h($endpoint['note']) ?></div>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="code">Authorization: Bearer <?= h($generatedToken !== '' ? $generatedToken : (string) ($activeToken['api_token'] ?? 'YOUR_TOKEN')) . "\n" ?>
GET <?= h($baseUrl . '/api_app.php?endpoint=users') ?></div>
      </div>
    </section>

    <section class="bottom-grid">
      <div class="panel">
        <h2>Android Integration Guide</h2>
        <p class="lead">Use this structure in your mobile app so requests stay simple and consistent.</p>
        <div class="code">Base URL: <?= h($baseUrl . '/') . "\n" ?>
Header 1: Authorization: Bearer <?= h($generatedToken !== '' ? $generatedToken : (string) ($activeToken['api_token'] ?? 'YOUR_TOKEN')) . "\n" ?>
Header 2: Accept: application/json

Example:
GET api_app.php?endpoint=dashboard_summary</div>
      </div>

      <div class="panel">
        <h2>Connection Overview</h2>
        <p class="lead">Keep these values in mind while configuring Android app networking and testing requests.</p>
        <div class="guide-list">
          <div class="guide-row">
            <span>Base API File</span>
            <strong><?= h($baseUrl . '/api_app.php') ?></strong>
          </div>
          <div class="guide-row">
            <span>Authentication</span>
            <strong>Bearer token or X-API-KEY header</strong>
          </div>
          <div class="guide-row">
            <span>Response Type</span>
            <strong>JSON</strong>
          </div>
          <div class="guide-row">
            <span>Current Active Token</span>
            <strong><?= $activeToken ? 'Enabled' : 'Not generated' ?></strong>
          </div>
        </div>
      </div>
    </section>
  </div>
</body>
</html>
