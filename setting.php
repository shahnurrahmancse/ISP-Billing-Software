<?php
session_start();

if (!isset($_SESSION['userid'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/user_notification_helper.php';

$conn = getDbConnection();
$userid = (int) $_SESSION['userid'];

$stmt = $conn->prepare("SELECT * FROM users WHERE userid = ?");
$stmt->bind_param("i", $userid);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "User not found.";
    exit();
}

$user = $result->fetch_assoc();
$stmt->close();

$theme = in_array($user['theme'] ?? '', ['dark', 'light']) ? $user['theme'] : 'dark';
$changePasswordError = '';
$changePasswordSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $checkStmt = $conn->prepare("SELECT userpassword FROM users WHERE userid = ?");
    $checkStmt->bind_param("i", $userid);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
        $changePasswordError = "User not found.";
    } else {
        $row = $checkResult->fetch_assoc();
        $storedPassword = (string) ($row['userpassword'] ?? '');
        $currentPasswordMatched = $storedPassword === $currentPassword || password_verify($currentPassword, $storedPassword);

        if (!$currentPasswordMatched) {
            $changePasswordError = "Current password is incorrect.";
        } elseif ($newPassword !== $confirmPassword) {
            $changePasswordError = "New password and confirm password do not match.";
        } elseif (strlen($newPassword) < 6) {
            $changePasswordError = "Password must be at least 6 characters long.";
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $updateStmt = $conn->prepare("UPDATE users SET userpassword = ? WHERE userid = ?");
            $updateStmt->bind_param("si", $hashedPassword, $userid);

            if ($updateStmt->execute()) {
                $changePasswordSuccess = "Password changed successfully.";
            } else {
                $changePasswordError = "Failed to change password.";
            }

            $updateStmt->close();
        }
    }

    $checkStmt->close();
}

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

$currentMonthName = date('F');
$currentYear = date('Y');
$profileCompletionFields = [
    $user['fullname'] ?? '',
    $user['phone_number'] ?? '',
    $user['location'] ?? '',
    $user['address'] ?? '',
    $user['UsernameBangla'] ?? '',
    $user['fathers_namebangla'] ?? '',
    $user['mothers_namebangla'] ?? '',
    $user['nid_number'] ?? '',
];
$profileCompletionFilled = 0;
foreach ($profileCompletionFields as $fieldValue) {
    if (trim((string) $fieldValue) !== '') {
        $profileCompletionFilled++;
    }
}
$profileCompletionPercent = (int) round(($profileCompletionFilled / max(count($profileCompletionFields), 1)) * 100);

$conn->close();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function displayValue($value): string
{
    $value = trim((string) $value);
    return $value !== '' ? h($value) : 'N/A';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Settings</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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
      --danger: #df5a64;
      --warning: #f4a629;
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
      background:
        radial-gradient(circle at top left, rgba(45, 121, 207, 0.14), transparent 18%),
        radial-gradient(circle at bottom right, rgba(21, 59, 104, 0.12), transparent 18%),
        linear-gradient(180deg, var(--bg) 0%, color-mix(in srgb, var(--bg) 90%, #ffffff 10%) 100%);
      color: var(--text);
      padding-top: 86px;
    }

    body.reduced-motion *,
    body.reduced-motion *::before,
    body.reduced-motion *::after {
      transition: none !important;
      animation: none !important;
      scroll-behavior: auto !important;
    }

    body.compact-layout .panel-card,
    body.compact-layout .summary-card,
    body.compact-layout .setting-box,
    body.compact-layout .info-card {
      padding: 16px;
    }

    body.compact-layout .hero-card {
      padding: 22px;
    }

    .topbar {
      position: fixed;
      inset: 0 0 auto 0;
      z-index: 1040;
      backdrop-filter: blur(16px);
      background: color-mix(in srgb, var(--panel) 84%, transparent);
      border-bottom: 1px solid var(--border);
    }

    .topbar-inner {
      width: min(1220px, calc(100% - 24px));
      margin: 0 auto;
      min-height: 78px;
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
      width: min(1220px, calc(100% - 24px));
      margin: 0 auto 32px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.1fr 0.9fr;
      gap: 20px;
      margin-bottom: 24px;
    }

    .hero-card,
    .summary-card,
    .panel-card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 26px;
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 30px;
      background:
        linear-gradient(135deg, color-mix(in srgb, var(--primary) 92%, #0b1b31 8%), color-mix(in srgb, var(--primary-soft) 68%, var(--primary) 32%));
      color: #fff;
      position: relative;
      overflow: hidden;
    }

    .hero-card::after {
      content: "";
      position: absolute;
      inset: auto -70px -85px auto;
      width: 220px;
      height: 220px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .hero-kicker {
      display: inline-flex;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
    }

    .hero-card h1 {
      margin: 16px 0 10px;
      font-size: clamp(28px, 4vw, 40px);
      line-height: 1.1;
    }

    .hero-card p {
      margin: 0;
      max-width: 620px;
      color: rgba(255, 255, 255, 0.84);
      line-height: 1.7;
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 24px;
    }

    .hero-btn {
      text-decoration: none;
      padding: 12px 16px;
      border-radius: 14px;
      font-weight: 600;
      border: 1px solid rgba(255, 255, 255, 0.18);
      color: #fff;
      background: rgba(255, 255, 255, 0.12);
    }

    .hero-btn.primary {
      background: #fff;
      color: #153b68;
      border-color: #fff;
    }

    .summary-grid {
      display: grid;
      gap: 16px;
    }

    .summary-card { padding: 22px; }
    .summary-label {
      color: var(--muted);
      font-size: 13px;
      margin-bottom: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .summary-value { font-size: 24px; font-weight: 700; line-height: 1.15; }
    .summary-note { margin-top: 8px; color: var(--muted); font-size: 13px; line-height: 1.6; }
    .progress-track {
      margin-top: 10px;
      height: 10px;
      border-radius: 999px;
      background: rgba(128, 128, 128, 0.16);
      overflow: hidden;
    }
    .progress-bar {
      height: 100%;
      border-radius: inherit;
      background: linear-gradient(90deg, #2d79cf, #1d9c62);
    }

    .settings-grid {
      display: grid;
      grid-template-columns: 0.9fr 1.1fr;
      gap: 20px;
    }

    .panel-card { padding: 24px; }

    .panel-head {
      margin-bottom: 18px;
    }

    .panel-head h2 { margin: 0; font-size: 22px; }
    .panel-head p { margin: 8px 0 0; color: var(--muted); line-height: 1.7; }

    .info-list {
      display: grid;
      gap: 14px;
    }

    .info-card {
      padding: 16px;
      border-radius: 18px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .info-card span {
      display: block;
      color: var(--muted);
      font-size: 12px;
      margin-bottom: 6px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }

    .info-card strong {
      font-size: 15px;
      line-height: 1.5;
      word-break: break-word;
    }

    .setting-stack {
      display: grid;
      gap: 20px;
    }

    .setting-box {
      padding: 18px;
      border-radius: 20px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .setting-box-head {
      display: flex;
      justify-content: space-between;
      gap: 16px;
      align-items: center;
      margin-bottom: 14px;
    }

    .setting-box-head h3 {
      margin: 0;
      font-size: 18px;
    }

    .setting-box-head p {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.6;
    }

    .theme-preview {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 14px;
      margin-top: 14px;
    }

    .theme-card {
      border-radius: 18px;
      border: 1px solid var(--border);
      padding: 16px;
    }

    .theme-card.light {
      background: linear-gradient(180deg, #ffffff, #f3f7ff);
      color: #162033;
    }

    .theme-card.dark {
      background: linear-gradient(180deg, #182232, #0f1724);
      color: #e8edf7;
    }

    .theme-card strong {
      display: block;
      margin-bottom: 6px;
    }

    .theme-toggle-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-top: 14px;
    }

    .theme-badge {
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(45, 121, 207, 0.12);
      color: var(--primary);
      font-size: 12px;
      font-weight: 700;
    }

    .feedback {
      margin-bottom: 16px;
      padding: 12px 14px;
      border-radius: 14px;
      font-size: 14px;
      font-weight: 600;
      border: 1px solid transparent;
    }

    .feedback.success {
      background: rgba(29, 156, 98, 0.12);
      color: var(--success);
      border-color: rgba(29, 156, 98, 0.18);
    }

    .feedback.error {
      background: rgba(223, 90, 100, 0.12);
      color: var(--danger);
      border-color: rgba(223, 90, 100, 0.18);
    }

    .field-grid {
      display: grid;
      gap: 14px;
    }

    .field {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .field label {
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
    }

    .field input {
      width: 100%;
      padding: 13px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: #fff;
      color: #162033;
      font: inherit;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    html[data-theme='dark'] .field input {
      background: #111b2a;
      color: #e8edf7;
    }

    .field input:focus {
      outline: none;
      border-color: color-mix(in srgb, var(--primary) 70%, white 30%);
      box-shadow: 0 0 0 4px rgba(45, 121, 207, 0.12);
    }

    .field small {
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .switch-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      padding: 14px 0;
      border-bottom: 1px solid var(--border);
    }

    .switch-row:last-child {
      border-bottom: 0;
      padding-bottom: 0;
    }

    .switch-row:first-child {
      padding-top: 0;
    }

    .switch-copy strong {
      display: block;
      font-size: 15px;
      margin-bottom: 4px;
    }

    .switch-copy span {
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .password-meter {
      height: 10px;
      border-radius: 999px;
      background: rgba(128, 128, 128, 0.16);
      overflow: hidden;
      margin-top: 6px;
    }

    .password-meter-bar {
      height: 100%;
      width: 0;
      border-radius: inherit;
      background: var(--danger);
      transition: width 0.2s ease, background-color 0.2s ease;
    }

    .password-hint {
      margin-top: 8px;
      color: var(--muted);
      font-size: 12px;
    }

    .helper-actions {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
      margin-top: 12px;
    }

    .helper-link {
      border: 1px solid var(--border);
      background: rgba(22, 59, 101, 0.08);
      color: var(--text);
      border-radius: 12px;
      padding: 10px 12px;
      font-size: 13px;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
    }

    .utility-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
      margin-top: 14px;
    }

    .utility-btn {
      border: 1px solid var(--border);
      background: var(--panel);
      color: var(--text);
      border-radius: 16px;
      padding: 16px;
      text-align: left;
      text-decoration: none;
      font-size: 14px;
    }

    .utility-btn strong {
      display: block;
      margin-bottom: 6px;
      font-size: 15px;
    }

    .utility-btn span {
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .utility-btn:hover {
      background: color-mix(in srgb, var(--panel) 82%, var(--primary) 18%);
      color: var(--text);
    }

    .mini-note {
      margin-top: 12px;
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .action-row {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 16px;
    }

    .btn-primary,
    .btn-secondary {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 12px 18px;
      border-radius: 14px;
      text-decoration: none;
      font-size: 14px;
      font-weight: 700;
      border: none;
      cursor: pointer;
    }

    .btn-primary {
      background: linear-gradient(135deg, #2e86de, #1b5fa7);
      color: #fff;
      box-shadow: 0 10px 18px rgba(46, 134, 222, 0.20);
    }

    .btn-secondary {
      background: rgba(22, 59, 101, 0.08);
      color: #163b65;
      border: 1px solid rgba(22, 59, 101, 0.14);
    }

    @media (max-width: 992px) {
      .hero,
      .settings-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 700px) {
      body { padding-top: 78px; }
      .topbar-inner, .page-shell { width: min(100% - 16px, 1220px); }
      .welcome-chip { display: none; }
      .hero-actions,
      .action-row {
        flex-direction: column;
      }
      .hero-btn,
      .btn-primary,
      .btn-secondary {
        width: 100%;
        justify-content: center;
      }
      .theme-preview {
        grid-template-columns: 1fr;
      }
      .utility-grid {
        grid-template-columns: 1fr;
      }
      .theme-toggle-row {
        flex-direction: column;
        align-items: flex-start;
      }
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
        <strong>Settings</strong>
        <span>Theme, password and account preferences</span>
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
        <span class="hero-kicker">Account Control</span>
        <h1>Manage your account settings from one polished page.</h1>
        <p>Switch your preferred theme, update your password securely, and use quick links to reach the pages you manage most often.</p>
        <div class="hero-actions">
          <a href="dashboard.php" class="hero-btn primary"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a>
          <a href="edit_profile.php" class="hero-btn"><i class="bi bi-pencil-square me-2"></i>Edit Profile</a>
          <a href="user_profile.php" class="hero-btn"><i class="bi bi-person-circle me-2"></i>View Profile</a>
        </div>
      </div>
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-label">Current Theme</div>
          <div class="summary-value"><?= h(ucfirst($theme)) ?></div>
          <div class="summary-note">Instantly switch between light and dark appearance.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Username</div>
          <div class="summary-value"><?= displayValue($user['username'] ?? '') ?></div>
          <div class="summary-note">Your primary account identifier for user access.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Notifications</div>
          <div class="summary-value"><?= (int) $unreadCount ?></div>
          <div class="summary-note">Unread account updates waiting in your notification list.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Profile Completion</div>
          <div class="summary-value"><?= (int) $profileCompletionPercent ?>%</div>
          <div class="progress-track"><div class="progress-bar" style="width: <?= (int) $profileCompletionPercent ?>%;"></div></div>
          <div class="summary-note"><?= $profileCompletionFilled ?> of <?= count($profileCompletionFields) ?> common profile fields are filled.</div>
        </div>
      </div>
    </section>

    <section class="settings-grid">
      <div class="panel-card">
        <div class="panel-head">
          <h2>Account Overview</h2>
          <p>Quick access to core account details and useful shortcuts.</p>
        </div>
        <div class="info-list">
          <div class="info-card">
            <span>Full Name</span>
            <strong><?= displayValue($user['fullname'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Phone Number</span>
            <strong><?= displayValue($user['phone_number'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Location</span>
            <strong><?= displayValue($user['location'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Account Actions</span>
            <div class="action-row">
              <a href="payment_request.php" class="btn-secondary">Payment Status</a>
              <a href="submit_payment.php" class="btn-secondary">Submit Payment</a>
            </div>
          </div>
          <div class="info-card">
            <span>Current Bill</span>
            <strong><?= h($currentMonthName . ' ' . $currentYear) ?></strong>
            <div class="mini-note">Open printable bill or payment pages directly from the tools panel.</div>
          </div>
        </div>
      </div>

      <div class="panel-card">
        <div class="panel-head">
          <h2>Preferences & Security</h2>
          <p>Personalize how your account looks and strengthen access security.</p>
        </div>

        <div class="setting-stack">
          <div class="setting-box">
            <div class="setting-box-head">
              <div>
                <h3>Theme Settings</h3>
                <p>Choose the appearance that feels comfortable on your device.</p>
              </div>
              <span class="theme-badge" id="themeLabel"><?= h(ucfirst($theme)) ?> Mode</span>
            </div>

            <div class="theme-preview">
              <div class="theme-card light">
                <strong>Light Mode</strong>
                <span>Bright surfaces, clean contrast and airy layout.</span>
              </div>
              <div class="theme-card dark">
                <strong>Dark Mode</strong>
                <span>Low-glare interface for evening use and focused reading.</span>
              </div>
            </div>

            <div class="theme-toggle-row">
              <div>
                <strong>Enable Dark Mode</strong>
                <div class="summary-note">Changes are saved directly to your account preference.</div>
              </div>
              <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" id="themeToggle" <?= $theme === 'dark' ? 'checked' : '' ?>>
              </div>
            </div>
          </div>

          <div class="setting-box">
            <div class="setting-box-head">
              <div>
                <h3>Interface Preferences</h3>
                <p>Personalize how this settings page behaves on your device.</p>
              </div>
            </div>

            <div class="switch-row">
              <div class="switch-copy">
                <strong>Compact Cards</strong>
                <span>Reduce spacing and fit more content on screen.</span>
              </div>
              <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" id="compactToggle">
              </div>
            </div>

            <div class="switch-row">
              <div class="switch-copy">
                <strong>Reduced Motion</strong>
                <span>Minimize animated transitions for a calmer interface.</span>
              </div>
              <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" id="motionToggle">
              </div>
            </div>

            <div class="mini-note">These interface preferences are saved in this browser only.</div>
          </div>

          <div class="setting-box">
            <div class="setting-box-head">
              <div>
                <h3>Change Password</h3>
                <p>Use a strong password to secure your subscriber account.</p>
              </div>
            </div>

            <?php if ($changePasswordError !== ''): ?>
              <div class="feedback error"><?= h($changePasswordError) ?></div>
            <?php endif; ?>
            <?php if ($changePasswordSuccess !== ''): ?>
              <div class="feedback success"><?= h($changePasswordSuccess) ?></div>
            <?php endif; ?>

            <form method="POST">
              <input type="hidden" name="change_password" value="1">
              <div class="field-grid">
                <div class="field">
                  <label for="current_password">Current Password</label>
                  <input type="password" id="current_password" name="current_password" required>
                  <small>Enter the password you currently use for login.</small>
                </div>

                <div class="field">
                  <label for="new_password">New Password</label>
                  <input type="password" id="new_password" name="new_password" required minlength="6">
                  <div class="password-meter"><div class="password-meter-bar" id="passwordMeterBar"></div></div>
                  <div class="password-hint" id="passwordHint">Use at least 6 characters, ideally with letters and numbers.</div>
                </div>

                <div class="field">
                  <label for="confirm_password">Confirm New Password</label>
                  <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                  <small>Re-enter the new password to avoid mistakes.</small>
                </div>
              </div>

              <div class="helper-actions">
                <button type="button" class="helper-link" id="togglePasswordVisibility">Show Passwords</button>
                <button type="button" class="helper-link" id="generatePassword">Generate Strong Password</button>
              </div>

              <div class="action-row">
                <button type="submit" class="btn-primary">Change Password</button>
                <a href="edit_profile.php" class="btn-secondary">Edit Profile</a>
              </div>
            </form>
          </div>

          <div class="setting-box">
            <div class="setting-box-head">
              <div>
                <h3>Quick Tools</h3>
                <p>Fast shortcuts for common account and billing actions.</p>
              </div>
            </div>

            <div class="utility-grid">
              <button type="button" class="utility-btn" id="copyAccountSummary">
                <strong>Copy Account Summary</strong>
                <span>Copy your name, username, phone and location to the clipboard.</span>
              </button>
              <a href="print_user_bill.php?id=<?= (int) $userid ?>&month=<?= urlencode($currentMonthName) ?>&year=<?= urlencode($currentYear) ?>" target="_blank" class="utility-btn">
                <strong>Print Current Bill</strong>
                <span>Open a printable view for the current month's bill.</span>
              </a>
              <a href="payment_request.php" class="utility-btn">
                <strong>Review Payment Status</strong>
                <span>Check submitted payment requests and approval updates.</span>
              </a>
              <a href="edit_profile.php" class="utility-btn">
                <strong>Update Personal Info</strong>
                <span>Jump to profile editing for contact and identity changes.</span>
              </a>
            </div>

            <div class="mini-note" id="copyStatus">Use these shortcuts to get to your most-used account tasks faster.</div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <script>
    const notifIcon = document.getElementById('notificationDropdown');
    const notifCountBadge = document.getElementById('notifCount');
    const themeToggle = document.getElementById('themeToggle');
    const themeLabel = document.getElementById('themeLabel');
    const newPasswordInput = document.getElementById('new_password');
    const currentPasswordInput = document.getElementById('current_password');
    const confirmPasswordInput = document.getElementById('confirm_password');
    const passwordMeterBar = document.getElementById('passwordMeterBar');
    const passwordHint = document.getElementById('passwordHint');
    const compactToggle = document.getElementById('compactToggle');
    const motionToggle = document.getElementById('motionToggle');
    const togglePasswordVisibility = document.getElementById('togglePasswordVisibility');
    const generatePassword = document.getElementById('generatePassword');
    const copyAccountSummary = document.getElementById('copyAccountSummary');
    const copyStatus = document.getElementById('copyStatus');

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

    if (themeToggle) {
      themeToggle.addEventListener('change', function () {
        const selectedTheme = themeToggle.checked ? 'dark' : 'light';

        fetch('update_theme.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'theme=' + encodeURIComponent(selectedTheme),
          credentials: 'same-origin'
        })
        .then(function (res) {
          return res.json();
        })
        .then(function (data) {
          if (data.success) {
            document.documentElement.setAttribute('data-theme', selectedTheme);
            if (themeLabel) {
              themeLabel.textContent = (selectedTheme.charAt(0).toUpperCase() + selectedTheme.slice(1)) + ' Mode';
            }
          } else {
            alert('Failed to change theme.');
            themeToggle.checked = !themeToggle.checked;
          }
        })
        .catch(function () {
          alert('Theme update failed.');
          themeToggle.checked = !themeToggle.checked;
        });
      });
    }

    function updatePasswordStrength() {
      if (!newPasswordInput || !passwordMeterBar || !passwordHint) {
        return;
      }

      const value = newPasswordInput.value;
      let score = 0;

      if (value.length >= 6) score += 1;
      if (/[A-Z]/.test(value)) score += 1;
      if (/[a-z]/.test(value)) score += 1;
      if (/\d/.test(value)) score += 1;
      if (/[^A-Za-z0-9]/.test(value)) score += 1;

      const width = Math.min(score * 20, 100);
      passwordMeterBar.style.width = width + '%';

      if (score <= 1) {
        passwordMeterBar.style.backgroundColor = '#df5a64';
        passwordHint.textContent = 'Weak password. Add more characters and mix letters or numbers.';
      } else if (score <= 3) {
        passwordMeterBar.style.backgroundColor = '#f4a629';
        passwordHint.textContent = 'Moderate password. Add uppercase, numbers or symbols for better strength.';
      } else {
        passwordMeterBar.style.backgroundColor = '#1d9c62';
        passwordHint.textContent = 'Strong password. This is better for account security.';
      }
    }

    if (newPasswordInput) {
      newPasswordInput.addEventListener('input', updatePasswordStrength);
      updatePasswordStrength();
    }

    function applyInterfacePrefs() {
      const compactEnabled = localStorage.getItem('user_settings_compact') === '1';
      const reducedMotionEnabled = localStorage.getItem('user_settings_reduced_motion') === '1';

      if (compactToggle) {
        compactToggle.checked = compactEnabled;
      }
      if (motionToggle) {
        motionToggle.checked = reducedMotionEnabled;
      }

      document.body.classList.toggle('compact-layout', compactEnabled);
      document.body.classList.toggle('reduced-motion', reducedMotionEnabled);
    }

    if (compactToggle) {
      compactToggle.addEventListener('change', function () {
        localStorage.setItem('user_settings_compact', compactToggle.checked ? '1' : '0');
        applyInterfacePrefs();
      });
    }

    if (motionToggle) {
      motionToggle.addEventListener('change', function () {
        localStorage.setItem('user_settings_reduced_motion', motionToggle.checked ? '1' : '0');
        applyInterfacePrefs();
      });
    }

    if (togglePasswordVisibility) {
      togglePasswordVisibility.addEventListener('click', function () {
        const inputs = [currentPasswordInput, newPasswordInput, confirmPasswordInput].filter(Boolean);
        const show = inputs.length > 0 && inputs[0].type === 'password';
        inputs.forEach(function (input) {
          input.type = show ? 'text' : 'password';
        });
        togglePasswordVisibility.textContent = show ? 'Hide Passwords' : 'Show Passwords';
      });
    }

    if (generatePassword) {
      generatePassword.addEventListener('click', function () {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
        let password = '';
        for (let i = 0; i < 12; i++) {
          password += chars.charAt(Math.floor(Math.random() * chars.length));
        }

        if (newPasswordInput) {
          newPasswordInput.value = password;
        }
        if (confirmPasswordInput) {
          confirmPasswordInput.value = password;
        }
        updatePasswordStrength();
      });
    }

    if (copyAccountSummary) {
      copyAccountSummary.addEventListener('click', function () {
        const summary = [
          'Name: <?= addslashes((string) ($user['fullname'] ?? '')) ?>',
          'Username: <?= addslashes((string) ($user['username'] ?? '')) ?>',
          'Phone: <?= addslashes((string) ($user['phone_number'] ?? '')) ?>',
          'Location: <?= addslashes((string) ($user['location'] ?? '')) ?>'
        ].join('\n');

        navigator.clipboard.writeText(summary)
          .then(function () {
            if (copyStatus) {
              copyStatus.textContent = 'Account summary copied to clipboard.';
            }
          })
          .catch(function () {
            if (copyStatus) {
              copyStatus.textContent = 'Could not copy automatically. Please try again.';
            }
          });
      });
    }

    applyInterfacePrefs();
  </script>
</body>
</html>
