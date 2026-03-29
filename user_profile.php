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

$identityFields = [
    ['label' => 'Full Name', 'value' => $user['fullname'] ?? ''],
    ['label' => 'Username', 'value' => $user['username'] ?? ''],
    ['label' => 'Username (Bangla)', 'value' => $user['UsernameBangla'] ?? ''],
    ['label' => 'Gender', 'value' => $user['gender'] ?? ''],
    ['label' => 'Date of Birth', 'value' => $user['date_of_birth'] ?? ''],
    ['label' => 'NID Number', 'value' => $user['nid_number'] ?? ''],
];

$familyFields = [
    ['label' => "Father's Name (Bangla)", 'value' => $user['fathers_namebangla'] ?? ''],
    ['label' => "Mother's Name (Bangla)", 'value' => $user['mothers_namebangla'] ?? ''],
];

$contactFields = [
    ['label' => 'Phone Number', 'value' => $user['phone_number'] ?? ''],
    ['label' => 'Location', 'value' => $user['location'] ?? ''],
    ['label' => 'Address', 'value' => $user['address'] ?? ''],
];

$serviceFields = [
    ['label' => 'Package Name', 'value' => $user['package_name'] ?? ''],
    ['label' => 'ONU Serial', 'value' => $user['onu_serial'] ?? ''],
    ['label' => 'Connection Date', 'value' => $user['connection_date'] ?? ''],
    ['label' => 'Billing Date', 'value' => $user['billing_date'] ?? ''],
    ['label' => 'Created At', 'value' => $user['created_at'] ?? ''],
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>User Profile</title>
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
      grid-template-columns: 1.2fr 0.8fr;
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
    .summary-value { font-size: 26px; font-weight: 700; line-height: 1.15; }
    .summary-note { margin-top: 8px; color: var(--muted); font-size: 13px; line-height: 1.6; }

    .profile-grid {
      display: grid;
      grid-template-columns: repeat(12, minmax(0, 1fr));
      gap: 20px;
    }

    .span-4 { grid-column: span 4; }
    .span-8 { grid-column: span 8; }
    .span-12 { grid-column: span 12; }

    .panel-card { padding: 24px; }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-bottom: 18px;
    }

    .panel-head h2 { margin: 0; font-size: 20px; }
    .panel-head p { margin: 6px 0 0; color: var(--muted); font-size: 14px; }

    .detail-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    .detail-card {
      padding: 16px;
      border-radius: 18px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .detail-card span {
      display: block;
      color: var(--muted);
      font-size: 12px;
      margin-bottom: 6px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }

    .detail-card strong {
      font-size: 15px;
      line-height: 1.5;
      word-break: break-word;
    }

    @media (max-width: 992px) {
      .hero { grid-template-columns: 1fr; }
      .span-4, .span-8 { grid-column: span 12; }
    }

    @media (max-width: 700px) {
      body { padding-top: 78px; }
      .topbar-inner, .page-shell { width: min(100% - 16px, 1220px); }
      .welcome-chip { display: none; }
      .detail-grid { grid-template-columns: 1fr; }
      .hero-actions { flex-direction: column; }
      .hero-btn { width: 100%; justify-content: center; }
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
        <strong>User Profile</strong>
        <span>Personal information, contact details and service profile</span>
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
        <span class="hero-kicker">Profile Center</span>
        <h1><?= displayValue($user['fullname'] ?? '') ?></h1>
        <p>Review your registered identity, family, contact and service information from one organized profile page with the same polished user interface as the dashboard.</p>
        <div class="hero-actions">
          <a href="dashboard.php" class="hero-btn primary"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a>
          <a href="edit_profile.php" class="hero-btn"><i class="bi bi-pencil-square me-2"></i>Edit Profile</a>
          <a href="setting.php" class="hero-btn"><i class="bi bi-gear me-2"></i>Account Settings</a>
        </div>
      </div>
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-label">Username</div>
          <div class="summary-value"><?= displayValue($user['username'] ?? '') ?></div>
          <div class="summary-note">Primary account identifier for login and records.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Package</div>
          <div class="summary-value"><?= displayValue($user['package_name'] ?? '') ?></div>
          <div class="summary-note">Current subscribed internet package.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Location</div>
          <div class="summary-value"><?= displayValue($user['location'] ?? '') ?></div>
          <div class="summary-note">Registered area for your connection profile.</div>
        </div>
      </div>
    </section>

    <section class="profile-grid">
      <div class="panel-card span-4">
        <div class="panel-head">
          <div>
            <h2>Quick Contact</h2>
            <p>Primary communication and registered address details.</p>
          </div>
        </div>
        <div class="detail-grid">
          <?php foreach ($contactFields as $field): ?>
            <div class="detail-card">
              <span><?= h($field['label']) ?></span>
              <strong><?= displayValue($field['value']) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="panel-card span-8">
        <div class="panel-head">
          <div>
            <h2>Identity Information</h2>
            <p>Core identity fields saved with your subscriber profile.</p>
          </div>
        </div>
        <div class="detail-grid">
          <?php foreach ($identityFields as $field): ?>
            <div class="detail-card">
              <span><?= h($field['label']) ?></span>
              <strong><?= displayValue($field['value']) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="panel-card span-12">
        <div class="panel-head">
          <div>
            <h2>Family Information</h2>
            <p>Stored family name details attached to your user account.</p>
          </div>
        </div>
        <div class="detail-grid">
          <?php foreach ($familyFields as $field): ?>
            <div class="detail-card">
              <span><?= h($field['label']) ?></span>
              <strong><?= displayValue($field['value']) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="panel-card span-12">
        <div class="panel-head">
          <div>
            <h2>Service Information</h2>
            <p>Connection and ISP service data linked with this account.</p>
          </div>
        </div>
        <div class="detail-grid">
          <?php foreach ($serviceFields as $field): ?>
            <div class="detail-card">
              <span><?= h($field['label']) ?></span>
              <strong><?= displayValue($field['value']) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  </main>

  <script>
    const notifIcon = document.getElementById('notificationDropdown');
    const notifCountBadge = document.getElementById('notifCount');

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
  </script>
</body>
</html>
