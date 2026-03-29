<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = (int) $_SESSION['admin_id'];
$conn = new mysqli("localhost", "root", "", "testdb");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$admin = [
    'admin_name' => 'Administrator',
    'email' => '',
    'admin_category' => 'Not Set',
];

$sql = "SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $adminId);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $result->num_rows > 0) {
    $admin = $result->fetch_assoc();
}
$stmt->close();

$notifSql = "
    SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
    FROM payments p
    JOIN users u ON p.user_id = u.userid
    WHERE p.admin_status = 'Pending'
    ORDER BY p.payment_date DESC
";
$notifResult = $conn->query($notifSql);
$notifications = [];
while ($notifResult && $row = $notifResult->fetch_assoc()) {
    $notifications[] = $row;
}
$pendingCount = count($notifications);

$message = '';
$messageType = '';
$activeTab = 'profile';

if (isset($_POST['update_profile'])) {
    $activeTab = 'edit';
    $newName = trim($_POST['admin_name'] ?? '');
    $newEmail = trim($_POST['email'] ?? '');

    if ($newName === '' || $newEmail === '') {
        $message = 'Name and email are required.';
        $messageType = 'error';
    } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } else {
        $updateSql = "UPDATE admins SET admin_name = ?, email = ? WHERE admin_id = ?";
        $updateStmt = $conn->prepare($updateSql);
        $updateStmt->bind_param("ssi", $newName, $newEmail, $adminId);

        if ($updateStmt->execute()) {
            $message = 'Profile updated successfully.';
            $messageType = 'success';
            $admin['admin_name'] = $newName;
            $admin['email'] = $newEmail;
        } else {
            $message = 'Profile update failed. Please try again.';
            $messageType = 'error';
        }

        $updateStmt->close();
    }
}

if (isset($_POST['change_pass'])) {
    $activeTab = 'password';
    $oldPassword = $_POST['old_pass'] ?? '';
    $newPassword = $_POST['new_pass'] ?? '';
    $confirmPassword = $_POST['confirm_pass'] ?? '';

    if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $message = 'All password fields are required.';
        $messageType = 'error';
    } elseif (strlen($newPassword) < 6) {
        $message = 'New password must be at least 6 characters long.';
        $messageType = 'error';
    } elseif ($newPassword !== $confirmPassword) {
        $message = 'New password and confirm password do not match.';
        $messageType = 'error';
    } else {
        $checkStmt = $conn->prepare("SELECT password FROM admins WHERE admin_id = ?");
        $checkStmt->bind_param("i", $adminId);
        $checkStmt->execute();
        $passwordRow = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if (!$passwordRow || !password_verify($oldPassword, $passwordRow['password'])) {
            $message = 'Old password is incorrect.';
            $messageType = 'error';
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $passwordStmt = $conn->prepare("UPDATE admins SET password = ? WHERE admin_id = ?");
            $passwordStmt->bind_param("si", $hashedPassword, $adminId);

            if ($passwordStmt->execute()) {
                $message = 'Password changed successfully.';
                $messageType = 'success';
            } else {
                $message = 'Password update failed. Please try again.';
                $messageType = 'error';
            }

            $passwordStmt->close();
        }
    }
}

$profileCompleteness = 0;
if ($admin['admin_name'] !== '') {
    $profileCompleteness += 40;
}
if ($admin['email'] !== '') {
    $profileCompleteness += 40;
}
if (trim((string) ($admin['admin_category'] ?? '')) !== '') {
    $profileCompleteness += 20;
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Profile</title>
  <style>
    :root {
      --bg: #eef4ff;
      --surface: #ffffff;
      --surface-soft: #f7faff;
      --primary: #163b65;
      --primary-strong: #0e2b4a;
      --accent: #28a745;
      --accent-soft: #eaf8ef;
      --warning: #ff8a00;
      --warning-soft: #fff1df;
      --danger: #dc3545;
      --danger-soft: #ffe8eb;
      --text: #152033;
      --muted: #64748b;
      --border: rgba(22, 59, 101, 0.10);
      --shadow: 0 22px 52px rgba(17, 37, 63, 0.12);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 12px;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.18), transparent 28%),
        linear-gradient(180deg, #f6f9ff 0%, var(--bg) 100%);
      color: var(--text);
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 50;
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 16px 28px;
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
      box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
    }

    .nav-left,
    .nav-right {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .title {
      font-size: 22px;
      font-weight: 700;
      letter-spacing: 0.3px;
    }

    .drawer-btn,
    .notification-toggle {
      width: 42px;
      height: 42px;
      border: 0;
      border-radius: 50%;
      color: #fff;
      background: rgba(255, 255, 255, 0.14);
      cursor: pointer;
      font-size: 20px;
      transition: transform 0.2s ease, background 0.2s ease;
    }

    .drawer-btn:hover,
    .notification-toggle:hover {
      transform: translateY(-1px);
      background: rgba(255, 255, 255, 0.22);
    }

    .app-drawer {
      position: fixed;
      inset: 0 auto 0 0;
      width: 0;
      overflow-x: hidden;
      background: linear-gradient(180deg, #102b49 0%, #1b4978 100%);
      box-shadow: 16px 0 40px rgba(16, 43, 73, 0.25);
      transition: width 0.25s ease;
      z-index: 200;
      padding-top: 74px;
    }

    .app-drawer a {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 15px 24px;
      color: rgba(255, 255, 255, 0.92);
      text-decoration: none;
      font-size: 16px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
      transition: background 0.2s ease, padding-left 0.2s ease;
    }

    .drawer-icon {
      width: 26px;
      height: 26px;
      border-radius: 8px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex: 0 0 26px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 14px;
      font-weight: 700;
    }

    .drawer-label {
      flex: 1;
    }

    .app-drawer a:hover,
    .app-drawer a.active {
      background: rgba(255, 255, 255, 0.10);
      padding-left: 30px;
    }

    .drawer-close {
      position: absolute;
      top: 18px;
      right: 18px;
      width: 40px;
      height: 40px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.14);
      color: #fff;
      font-size: 24px;
      cursor: pointer;
    }

    .notification {
      position: relative;
    }

    .badge {
      position: absolute;
      top: -3px;
      right: -4px;
      min-width: 20px;
      height: 20px;
      padding: 0 6px;
      border-radius: 999px;
      background: #ff5c5c;
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border: 2px solid var(--primary);
    }

    .dropdown {
      position: absolute;
      top: calc(100% + 12px);
      right: 0;
      width: min(320px, 90vw);
      border-radius: 16px;
      background: #fff;
      border: 1px solid var(--border);
      box-shadow: var(--shadow);
      overflow: hidden;
      display: none;
    }

    .dropdown.show {
      display: block;
    }

    .dropdown-header {
      padding: 14px 16px;
      font-size: 14px;
      font-weight: 700;
      color: var(--primary-strong);
      background: var(--surface-soft);
      border-bottom: 1px solid var(--border);
    }

    .dropdown a,
    .dropdown .empty {
      display: block;
      padding: 13px 16px;
      text-decoration: none;
      color: var(--text);
      border-bottom: 1px solid #eef2f7;
      line-height: 1.45;
    }

    .dropdown a:hover {
      background: #f6f9ff;
    }

    .dropdown a:last-child,
    .dropdown .empty:last-child {
      border-bottom: 0;
    }

    .profile-chip {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 10px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-weight: 600;
    }

    .logout-btn {
      border: 0;
      border-radius: 999px;
      padding: 11px 18px;
      color: #fff;
      background: linear-gradient(135deg, #d63c50, #b9293d);
      font-weight: 700;
      cursor: pointer;
    }

    .page {
      max-width: 1180px;
      margin: 0 auto;
      padding: 28px 20px 40px;
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 1.5fr) minmax(280px, 0.9fr);
      gap: 22px;
      margin-bottom: 22px;
    }

    .hero-card,
    .profile-shell,
    .mini-card {
      background: rgba(255, 255, 255, 0.96);
      border: 1px solid var(--border);
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 28px;
      color: #fff;
      background:
        linear-gradient(135deg, rgba(22, 59, 101, 0.98), rgba(30, 88, 144, 0.92)),
        #163b65;
      position: relative;
      overflow: hidden;
    }

    .hero-card::after {
      content: "";
      position: absolute;
      width: 220px;
      height: 220px;
      right: -60px;
      top: -80px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .eyebrow {
      display: inline-block;
      margin-bottom: 12px;
      padding: 7px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
      letter-spacing: 0.4px;
    }

    .hero-card h1 {
      margin: 0 0 10px;
      font-size: 32px;
      line-height: 1.2;
    }

    .hero-card p {
      margin: 0 0 20px;
      max-width: 540px;
      color: rgba(255, 255, 255, 0.86);
      line-height: 1.65;
    }

    .hero-meta {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
    }

    .hero-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-weight: 600;
    }

    .mini-card {
      padding: 24px;
      display: grid;
      gap: 18px;
      align-content: start;
    }

    .mini-card h2 {
      margin: 0;
      font-size: 20px;
    }

    .mini-stat {
      padding: 16px;
      border-radius: 16px;
      background: var(--surface-soft);
      border: 1px solid var(--border);
    }

    .mini-label {
      display: block;
      margin-bottom: 8px;
      color: var(--muted);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .mini-value {
      font-size: 28px;
      font-weight: 800;
      color: var(--primary-strong);
    }

    .profile-shell {
      padding: 24px;
    }

    .tabs {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 24px;
      padding-bottom: 8px;
      border-bottom: 1px solid #edf1f6;
    }

    .tab {
      border: 0;
      padding: 12px 16px;
      border-radius: 999px;
      background: #eef4ff;
      color: var(--primary);
      font-weight: 700;
      cursor: pointer;
      transition: transform 0.2s ease, background 0.2s ease, color 0.2s ease;
    }

    .tab:hover {
      transform: translateY(-1px);
    }

    .tab.active {
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
      color: #fff;
    }

    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
    }

    .alert {
      margin-bottom: 18px;
      padding: 14px 16px;
      border-radius: 14px;
      font-weight: 600;
    }

    .alert.success {
      background: var(--accent-soft);
      color: #17643b;
      border: 1px solid rgba(40, 167, 69, 0.18);
    }

    .alert.error {
      background: var(--danger-soft);
      color: #8f2432;
      border: 1px solid rgba(220, 53, 69, 0.16);
    }

    .profile-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
    }

    .info-card {
      padding: 18px;
      border-radius: 18px;
      background: var(--surface-soft);
      border: 1px solid var(--border);
    }

    .info-label {
      display: block;
      margin-bottom: 8px;
      color: var(--muted);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }

    .info-value {
      font-size: 17px;
      font-weight: 700;
      color: var(--text);
      word-break: break-word;
    }

    .section-title {
      margin: 0 0 8px;
      font-size: 22px;
    }

    .section-copy {
      margin: 0 0 20px;
      color: var(--muted);
      line-height: 1.6;
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
    }

    .field {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .field label {
      font-weight: 700;
      color: var(--primary-strong);
    }

    input {
      width: 100%;
      padding: 13px 14px;
      border-radius: 14px;
      border: 1px solid #d4deeb;
      background: #fff;
      font: inherit;
      color: var(--text);
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    input:focus {
      outline: none;
      border-color: #4f7db0;
      box-shadow: 0 0 0 4px rgba(79, 125, 176, 0.14);
    }

    .actions {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 6px;
    }

    .btn-primary,
    .btn-secondary {
      border: 0;
      border-radius: 999px;
      padding: 13px 18px;
      font-weight: 700;
      cursor: pointer;
    }

    .btn-primary {
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
    }

    .btn-secondary {
      color: var(--primary);
      background: #eef4ff;
    }

    .security-note {
      margin-top: 18px;
      padding: 16px 18px;
      border-radius: 16px;
      background: var(--warning-soft);
      color: #8b5f13;
      border: 1px solid rgba(255, 138, 0, 0.18);
      line-height: 1.6;
    }

    @media (max-width: 960px) {
      .hero {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 720px) {
      .navbar {
        padding: 16px 18px;
      }

      .title {
        font-size: 18px;
      }

      .nav-right {
        gap: 10px;
      }

      .profile-chip {
        display: none;
      }

      .hero-card,
      .mini-card,
      .profile-shell {
        padding: 20px;
      }

      .hero-card h1 {
        font-size: 26px;
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <div class="navbar">
    <div class="nav-left">
      <button class="drawer-btn" type="button" onclick="openDrawer()">&#9776;</button>
      <div class="title">Admin Profile</div>
    </div>

    <div class="nav-right">
      <div class="notification">
        <button class="notification-toggle" type="button" onclick="toggleDropdown()">&#128276;</button>
        <?php if ($pendingCount > 0): ?>
          <span class="badge"><?= $pendingCount ?></span>
        <?php endif; ?>

        <div class="dropdown" id="notifDropdown">
          <div class="dropdown-header">Pending Payments</div>
          <?php if ($pendingCount > 0): ?>
            <?php foreach ($notifications as $notification): ?>
              <a href="payment_action.php">
                <?= h($notification['fullname']) ?> submitted <?= h($notification['payment_month']) ?> <?= h($notification['payment_year']) ?>
              </a>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty">No new notifications</div>
          <?php endif; ?>
        </div>
      </div>

      <div class="profile-chip">Admin | <?= h($admin['admin_name']) ?></div>

      <form action="admin_logout.php" method="POST">
        <button class="logout-btn" type="submit">Logout</button>
      </form>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Admin Workspace</span>
        <h1><?= h($admin['admin_name']) ?></h1>
        <p>Review your profile details, keep your contact information current, and update account security from one polished control panel.</p>
        <div class="hero-meta">
          <span class="hero-pill">Role: <?= h($admin['admin_category'] ?: 'Not Set') ?></span>
          <span class="hero-pill">Email: <?= h($admin['email'] ?: 'Not Added') ?></span>
        </div>
      </div>

      <div class="mini-card">
        <h2>Profile Snapshot</h2>
        <div class="mini-stat">
          <span class="mini-label">Profile Completion</span>
          <div class="mini-value"><?= $profileCompleteness ?>%</div>
        </div>
        <div class="mini-stat">
          <span class="mini-label">Pending Requests</span>
          <div class="mini-value"><?= $pendingCount ?></div>
        </div>
      </div>
    </section>

    <section class="profile-shell">
      <div class="tabs">
        <button class="tab <?= $activeTab === 'profile' ? 'active' : '' ?>" type="button" onclick="showTab('profile')">My Profile</button>
        <button class="tab <?= $activeTab === 'edit' ? 'active' : '' ?>" type="button" onclick="showTab('edit')">Edit Profile</button>
        <button class="tab <?= $activeTab === 'password' ? 'active' : '' ?>" type="button" onclick="showTab('password')">Change Password</button>
      </div>

      <?php if ($message !== ''): ?>
        <div class="alert <?= $messageType === 'success' ? 'success' : 'error' ?>"><?= h($message) ?></div>
      <?php endif; ?>

      <div class="tab-content <?= $activeTab === 'profile' ? 'active' : '' ?>" id="tab-profile">
        <h2 class="section-title">Profile Overview</h2>
        <p class="section-copy">These are the current administrator details saved in the system.</p>

        <div class="profile-grid">
          <div class="info-card">
            <span class="info-label">Full Name</span>
            <div class="info-value"><?= h($admin['admin_name']) ?></div>
          </div>
          <div class="info-card">
            <span class="info-label">Email Address</span>
            <div class="info-value"><?= h($admin['email'] ?: 'Not Added') ?></div>
          </div>
          <div class="info-card">
            <span class="info-label">Admin Role</span>
            <div class="info-value"><?= h($admin['admin_category'] ?: 'Not Set') ?></div>
          </div>
        </div>
      </div>

      <div class="tab-content <?= $activeTab === 'edit' ? 'active' : '' ?>" id="tab-edit">
        <h2 class="section-title">Edit Profile</h2>
        <p class="section-copy">Update your display name and email so dashboard records stay accurate.</p>

        <form method="POST">
          <div class="form-grid">
            <div class="field">
              <label for="admin_name">Admin Name</label>
              <input id="admin_name" type="text" name="admin_name" value="<?= h($admin['admin_name']) ?>" required>
            </div>
            <div class="field">
              <label for="email">Email Address</label>
              <input id="email" type="email" name="email" value="<?= h($admin['email']) ?>" required>
            </div>
          </div>

          <div class="actions">
            <button class="btn-primary" type="submit" name="update_profile">Save Changes</button>
            <button class="btn-secondary" type="button" onclick="showTab('profile')">View Profile</button>
          </div>
        </form>
      </div>

      <div class="tab-content <?= $activeTab === 'password' ? 'active' : '' ?>" id="tab-password">
        <h2 class="section-title">Change Password</h2>
        <p class="section-copy">Choose a strong password you do not use anywhere else.</p>

        <form method="POST">
          <div class="form-grid">
            <div class="field">
              <label for="old_pass">Old Password</label>
              <input id="old_pass" type="password" name="old_pass" placeholder="Enter current password" required>
            </div>
            <div class="field">
              <label for="new_pass">New Password</label>
              <input id="new_pass" type="password" name="new_pass" placeholder="Minimum 6 characters" required>
            </div>
            <div class="field">
              <label for="confirm_pass">Confirm Password</label>
              <input id="confirm_pass" type="password" name="confirm_pass" placeholder="Re-enter new password" required>
            </div>
          </div>

          <div class="actions">
            <button class="btn-primary" type="submit" name="change_pass">Change Password</button>
          </div>
        </form>

        <div class="security-note">
          Use a memorable but strong password with a mix of uppercase letters, lowercase letters, numbers, and symbols when possible.
        </div>
      </div>
    </section>
  </main>

  <script>
    function openDrawer() {
      document.getElementById("appDrawer").style.width = "280px";
    }

    function closeDrawer() {
      document.getElementById("appDrawer").style.width = "0";
    }

    function toggleDropdown() {
      document.getElementById("notifDropdown").classList.toggle("show");
    }

    function showTab(name) {
      document.querySelectorAll(".tab").forEach((tab) => {
        tab.classList.toggle("active", tab.textContent.trim().toLowerCase().includes(name === "profile" ? "my profile" : name === "edit" ? "edit profile" : "change password"));
      });

      document.querySelectorAll(".tab-content").forEach((content) => {
        content.classList.remove("active");
      });

      const selected = document.getElementById("tab-" + name);
      if (selected) {
        selected.classList.add("active");
      }

      const tabButtons = document.querySelectorAll(".tab");
      tabButtons.forEach((button) => {
        const tabText = button.textContent.trim();
        const isActive =
          (name === "profile" && tabText === "My Profile") ||
          (name === "edit" && tabText === "Edit Profile") ||
          (name === "password" && tabText === "Change Password");
        button.classList.toggle("active", isActive);
      });
    }

    window.addEventListener("click", function (event) {
      if (!event.target.closest(".notification")) {
        const dropdown = document.getElementById("notifDropdown");
        if (dropdown) {
          dropdown.classList.remove("show");
        }
      }
    });
  </script>
</body>
</html>
