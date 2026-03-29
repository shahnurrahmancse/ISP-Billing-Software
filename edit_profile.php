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
    header("Location: login.php");
    exit();
}

$user = $result->fetch_assoc();
$stmt->close();

$theme = in_array($user['theme'] ?? '', ['dark', 'light']) ? $user['theme'] : 'dark';
$feedback = '';
$feedbackType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim((string) ($_POST['fullname'] ?? ''));
    $usernameBangla = trim((string) ($_POST['UsernameBangla'] ?? ''));
    $fatherNameBangla = trim((string) ($_POST['fathers_namebangla'] ?? ''));
    $motherNameBangla = trim((string) ($_POST['mothers_namebangla'] ?? ''));
    $phone = trim((string) ($_POST['phone_number'] ?? ''));
    $location = trim((string) ($_POST['location'] ?? ''));

    if ($fullname === '') {
        $feedback = "Full name cannot be empty.";
        $feedbackType = 'error';
    } else {
        $updateStmt = $conn->prepare("UPDATE users SET fullname = ?, UsernameBangla = ?, fathers_namebangla = ?, mothers_namebangla = ?, phone_number = ?, location = ? WHERE userid = ?");
        $updateStmt->bind_param("ssssssi", $fullname, $usernameBangla, $fatherNameBangla, $motherNameBangla, $phone, $location, $userid);

        if ($updateStmt->execute()) {
            $feedback = "Profile updated successfully.";
            $feedbackType = 'success';
            $user['fullname'] = $fullname;
            $user['UsernameBangla'] = $usernameBangla;
            $user['fathers_namebangla'] = $fatherNameBangla;
            $user['mothers_namebangla'] = $motherNameBangla;
            $user['phone_number'] = $phone;
            $user['location'] = $location;
        } else {
            $feedback = "Failed to update profile.";
            $feedbackType = 'error';
        }

        $updateStmt->close();
    }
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
  <title>Edit Profile</title>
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
      width: min(1160px, calc(100% - 24px));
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

    .layout-grid {
      display: grid;
      grid-template-columns: 0.86fr 1.14fr;
      gap: 20px;
    }

    .panel-card { padding: 24px; }

    .panel-head {
      margin-bottom: 18px;
    }

    .panel-head h2 { margin: 0; font-size: 22px; }
    .panel-head p { margin: 8px 0 0; color: var(--muted); line-height: 1.7; }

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

    .form-grid {
      display: grid;
      gap: 16px;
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
      background: var(--panel-soft);
      color: var(--text);
      font: inherit;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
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

    .form-actions {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 8px;
    }

    .btn-save,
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

    .btn-save {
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
      .layout-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 700px) {
      body { padding-top: 78px; }
      .topbar-inner, .page-shell { width: min(100% - 16px, 1160px); }
      .welcome-chip { display: none; }
      .hero-actions { flex-direction: column; }
      .hero-btn { width: 100%; justify-content: center; }
      .form-actions { flex-direction: column; }
      .btn-save, .btn-secondary { width: 100%; }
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
        <strong>Edit Profile</strong>
        <span>Update your personal contact information with a cleaner form</span>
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
        <span class="hero-kicker">Profile Editor</span>
        <h1><?= h($user['fullname']) ?></h1>
        <p>Keep your subscriber account information up to date. You can edit your display name, phone number and location from this polished profile editor.</p>
        <div class="hero-actions">
          <a href="user_profile.php" class="hero-btn primary"><i class="bi bi-person-circle me-2"></i>View Profile</a>
          <a href="dashboard.php" class="hero-btn"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a>
          <a href="setting.php" class="hero-btn"><i class="bi bi-gear me-2"></i>Account Settings</a>
        </div>
      </div>
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-label">Current Name</div>
          <div class="summary-value"><?= displayValue($user['fullname'] ?? '') ?></div>
          <div class="summary-note">Shown across your user dashboard and account pages.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Current Phone</div>
          <div class="summary-value"><?= displayValue($user['phone_number'] ?? '') ?></div>
          <div class="summary-note">Used for service communication and billing contact.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Current Location</div>
          <div class="summary-value"><?= displayValue($user['location'] ?? '') ?></div>
          <div class="summary-note">Registered area linked with your connection profile.</div>
        </div>
      </div>
    </section>

    <section class="layout-grid">
      <div class="panel-card">
        <div class="panel-head">
          <h2>Current Snapshot</h2>
          <p>Review the current information before saving any changes.</p>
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
            <span>Name (Bangla)</span>
            <strong><?= displayValue($user['UsernameBangla'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Father's Name</span>
            <strong><?= displayValue($user['fathers_namebangla'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Mother's Name</span>
            <strong><?= displayValue($user['mothers_namebangla'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Location</span>
            <strong><?= displayValue($user['location'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Username</span>
            <strong><?= displayValue($user['username'] ?? '') ?></strong>
          </div>
        </div>
      </div>

      <div class="panel-card">
        <div class="panel-head">
          <h2>Update Information</h2>
          <p>Edit only the fields you want to change. Save once the information is correct.</p>
        </div>

        <?php if ($feedback !== ''): ?>
          <div class="feedback <?= h($feedbackType) ?>"><?= h($feedback) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
          <div class="form-grid">
            <div class="field">
              <label for="fullname">Full Name</label>
              <input type="text" id="fullname" name="fullname" value="<?= h($user['fullname'] ?? '') ?>" required>
              <small>This is the primary name displayed on your account pages.</small>
            </div>

            <div class="field">
              <label for="phone_number">Phone Number</label>
              <input type="text" id="phone_number" name="phone_number" value="<?= h($user['phone_number'] ?? '') ?>">
              <small>Use an active phone number so billing and support contact stays accurate.</small>
            </div>

            <div class="field">
              <label for="UsernameBangla">Name in Bangla</label>
              <input type="text" id="UsernameBangla" name="UsernameBangla" value="<?= h($user['UsernameBangla'] ?? '') ?>">
              <small>আপনার নাম বাংলায় যেভাবে রাখতে চান, এখানে সেটি লিখুন।</small>
            </div>

            <div class="field">
              <label for="fathers_namebangla">Father's Name</label>
              <input type="text" id="fathers_namebangla" name="fathers_namebangla" value="<?= h($user['fathers_namebangla'] ?? '') ?>">
              <small>বাংলায় সংরক্ষিত পিতার নাম আপডেট করতে এই field ব্যবহার করুন।</small>
            </div>

            <div class="field">
              <label for="mothers_namebangla">Mother's Name</label>
              <input type="text" id="mothers_namebangla" name="mothers_namebangla" value="<?= h($user['mothers_namebangla'] ?? '') ?>">
              <small>বাংলায় সংরক্ষিত মাতার নাম আপডেট করতে এই field ব্যবহার করুন।</small>
            </div>

            <div class="field">
              <label for="location">Location</label>
              <input type="text" id="location" name="location" value="<?= h($user['location'] ?? '') ?>">
              <small>Keep your service area updated for profile accuracy.</small>
            </div>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn-save">Save Changes</button>
            <a href="user_profile.php" class="btn-secondary">Cancel</a>
          </div>
        </form>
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
