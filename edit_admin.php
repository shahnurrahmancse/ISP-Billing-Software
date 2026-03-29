<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

mysqli_report(MYSQLI_REPORT_OFF);

$conn = null;
$dbError = '';

$conn = @new mysqli("localhost", "root", "", "testdb");
if (!($conn instanceof mysqli) || $conn->connect_errno) {
    $dbError = 'Database connection is unavailable right now. Please start MySQL in XAMPP and try again.';
}

$currentAdminId = (int) $_SESSION['admin_id'];
$editAdminId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$success = '';
$error = '';

if ($editAdminId <= 0) {
    die("Admin ID not provided.");
}

$currentAdmin = [
    'admin_name' => 'Administrator',
    'email' => '',
    'admin_category' => 'Not Set',
];

$notifications = [];
$pendingCount = 0;

$admin = [
    'admin_name' => 'Unavailable',
    'email' => '',
    'admin_category' => 'Not Set',
];

$stats = [
    'total_admins' => 0,
    'super_admins' => 0,
];

if ($conn instanceof mysqli && $dbError === '') {
    $currentAdminStmt = $conn->prepare("SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?");
    if ($currentAdminStmt) {
        $currentAdminStmt->bind_param("i", $currentAdminId);
        $currentAdminStmt->execute();
        $currentAdminResult = $currentAdminStmt->get_result();
        if ($currentAdminResult && $currentAdminResult->num_rows > 0) {
            $currentAdmin = $currentAdminResult->fetch_assoc();
        }
        $currentAdminStmt->close();
    }

    $notifSql = "
        SELECT p.payment_month, p.payment_year, u.fullname
        FROM payments p
        JOIN users u ON p.user_id = u.userid
        WHERE p.admin_status = 'Pending'
        ORDER BY p.payment_date DESC
    ";
    $notifResult = $conn->query($notifSql);
    while ($notifResult && $row = $notifResult->fetch_assoc()) {
        $notifications[] = $row;
    }
    $pendingCount = count($notifications);

    $adminStmt = $conn->prepare("SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?");
    $adminStmt->bind_param("i", $editAdminId);
    $adminStmt->execute();
    $adminResult = $adminStmt->get_result();

    if (!$adminResult || $adminResult->num_rows === 0) {
        $adminStmt->close();
        $conn->close();
        die("Admin not found.");
    }

    $admin = $adminResult->fetch_assoc();
    $adminStmt->close();

    $statsResult = $conn->query("
        SELECT
            COUNT(*) AS total_admins,
            SUM(CASE WHEN admin_category = 'Super Admin' THEN 1 ELSE 0 END) AS super_admins
        FROM admins
    ");
    if ($statsResult) {
        $statsRow = $statsResult->fetch_assoc();
        $stats['total_admins'] = (int) ($statsRow['total_admins'] ?? 0);
        $stats['super_admins'] = (int) ($statsRow['super_admins'] ?? 0);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim((string) ($_POST['admin_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $category = trim((string) ($_POST['admin_category'] ?? ''));

        if ($name === '' || $email === '' || $category === '') {
            $error = 'All fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $updateStmt = $conn->prepare("UPDATE admins SET admin_name = ?, email = ?, admin_category = ? WHERE admin_id = ?");
            $updateStmt->bind_param("sssi", $name, $email, $category, $editAdminId);

            if ($updateStmt->execute()) {
                $success = 'Admin information updated successfully.';
                $admin['admin_name'] = $name;
                $admin['email'] = $email;
                $admin['admin_category'] = $category;
            } else {
                $error = 'Failed to update admin information.';
            }

            $updateStmt->close();
        }
    }

    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Admin</title>
  <style>
    :root {
      --bg: #eef4ff;
      --surface: rgba(255, 255, 255, 0.96);
      --surface-soft: #f7faff;
      --primary: #163b65;
      --primary-strong: #0e2b4a;
      --accent: #28a745;
      --accent-soft: #eaf8ef;
      --warning: #ff8a00;
      --warning-soft: #fff1df;
      --danger: #dc3545;
      --danger-soft: #ffe8eb;
      --text: #172133;
      --muted: #64748b;
      --border: rgba(22, 59, 101, 0.10);
      --shadow: 0 22px 52px rgba(17, 37, 63, 0.12);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 12px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.18), transparent 28%),
        linear-gradient(180deg, #f7faff 0%, var(--bg) 100%);
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 40;
      padding: 16px 28px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      color: #fff;
      background: linear-gradient(135deg, #0e2b4a, #163b65);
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

    .app-drawer a:hover,
    .app-drawer a.active {
      background: rgba(255, 255, 255, 0.10);
      padding-left: 30px;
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

    .drawer-label { flex: 1; }

    .drawer-btn,
    .notification-toggle,
    .drawer-close {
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

    .drawer-close {
      position: absolute;
      top: 18px;
      right: 18px;
      font-size: 24px;
    }

    .drawer-btn:hover,
    .notification-toggle:hover,
    .drawer-close:hover {
      transform: translateY(-1px);
      background: rgba(255, 255, 255, 0.22);
    }

    .notification { position: relative; }

    .badge {
      position: absolute;
      top: -4px;
      right: -4px;
      min-width: 20px;
      height: 20px;
      border-radius: 999px;
      padding: 0 5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #ff5e6c;
      color: #fff;
      font-size: 11px;
      font-weight: 700;
    }

    .dropdown {
      position: absolute;
      top: 54px;
      right: 0;
      width: min(340px, 90vw);
      max-height: 340px;
      overflow-y: auto;
      padding: 8px;
      border-radius: 18px;
      background: #fff;
      border: 1px solid rgba(22, 59, 101, 0.12);
      box-shadow: 0 18px 36px rgba(17, 37, 63, 0.16);
      display: none;
    }

    .dropdown.show { display: block; }

    .dropdown-header {
      padding: 10px 12px;
      font-size: 13px;
      font-weight: 700;
      color: var(--primary-strong);
    }

    .dropdown a,
    .dropdown .empty {
      display: block;
      padding: 12px 14px;
      border-radius: 12px;
      color: var(--text);
      text-decoration: none;
      font-size: 14px;
      line-height: 1.5;
    }

    .dropdown a:hover { background: var(--surface-soft); }

    .profile-chip {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 14px;
      font-weight: 600;
    }

    .logout-btn {
      padding: 10px 16px;
      border: 0;
      border-radius: 999px;
      background: #ff6b5b;
      color: #fff;
      cursor: pointer;
      font-weight: 700;
      font-size: 14px;
    }

    .page {
      max-width: 1240px;
      margin: 0 auto;
      padding: 28px 20px 40px;
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 1.6fr) minmax(280px, 0.9fr);
      gap: 22px;
      margin-bottom: 22px;
    }

    .hero-card,
    .summary-card,
    .form-shell {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 28px;
      color: #fff;
      background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
      position: relative;
      overflow: hidden;
    }

    .hero-card::after {
      content: "";
      position: absolute;
      width: 220px;
      height: 220px;
      top: -80px;
      right: -60px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .eyebrow {
      display: inline-block;
      background: rgba(255,255,255,0.14);
      padding: 7px 12px;
      border-radius: 999px;
      font-size: 13px;
      margin-bottom: 12px;
    }

    .hero-card h1 {
      margin: 0 0 10px;
      font-size: 32px;
      line-height: 1.2;
    }

    .hero-card p {
      margin: 0;
      color: rgba(255,255,255,0.86);
      line-height: 1.7;
      max-width: 620px;
    }

    .hero-meta {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 18px;
    }

    .hero-pill {
      background: rgba(255,255,255,0.14);
      border-radius: 14px;
      padding: 10px 14px;
      min-width: 140px;
    }

    .hero-pill span {
      display: block;
      font-size: 12px;
      opacity: 0.78;
      margin-bottom: 3px;
    }

    .hero-pill strong { font-size: 15px; }

    .summary-card {
      padding: 24px;
      display: grid;
      gap: 16px;
      align-content: start;
    }

    .summary-card h2 {
      margin: 0;
      font-size: 20px;
      color: var(--primary-strong);
    }

    .summary-item {
      padding: 16px;
      border-radius: 16px;
      background: var(--surface-soft);
      border: 1px solid var(--border);
    }

    .summary-label {
      display: block;
      margin-bottom: 8px;
      color: var(--muted);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .summary-value {
      font-size: 28px;
      font-weight: 800;
      color: var(--primary-strong);
    }

    .summary-note {
      margin-top: 8px;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.5;
    }

    .form-shell { padding: 26px; }

    .form-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 18px;
    }

    .form-header h2 {
      margin: 0;
      font-size: 24px;
    }

    .form-copy {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 14px;
      line-height: 1.6;
    }

    .top-actions {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }

    .btn-primary,
    .btn-secondary {
      border: 0;
      border-radius: 999px;
      padding: 11px 16px;
      font-weight: 700;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }

    .btn-primary {
      background: linear-gradient(135deg, #2e86de, #1b5fa7);
      color: #fff;
    }

    .btn-secondary {
      background: #eef4ff;
      color: var(--primary);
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

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 18px;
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

    input,
    select {
      width: 100%;
      padding: 13px 14px;
      border-radius: 14px;
      border: 1px solid #d4deeb;
      background: #fff;
      font: inherit;
      color: var(--text);
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    input:focus,
    select:focus {
      outline: none;
      border-color: #4f7db0;
      box-shadow: 0 0 0 4px rgba(79, 125, 176, 0.14);
    }

    .helper {
      margin-top: 6px;
      font-size: 13px;
      color: var(--muted);
      line-height: 1.5;
    }

    .actions {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 22px;
    }

    @media (max-width: 960px) {
      .hero { grid-template-columns: 1fr; }
    }

    @media (max-width: 720px) {
      .navbar {
        padding: 14px 16px;
        flex-wrap: wrap;
        gap: 10px;
      }

      .nav-right {
        width: 100%;
        justify-content: space-between;
      }

      .title { font-size: 18px; }
      .page { padding: 18px 14px 30px; }
      .hero-card, .summary-card, .form-shell { padding: 20px; }
      .hero-card h1 { font-size: 26px; }
      .profile-chip { display: none; }
      .actions { flex-direction: column; }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <div class="navbar">
    <div class="nav-left">
      <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
      <div class="title">Edit Admin</div>
    </div>

    <div class="nav-right">
      <div class="notification">
        <button type="button" class="notification-toggle" onclick="toggleDropdown()">&#128276;</button>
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

      <div class="profile-chip">
        <span>Admin</span>
        <strong><?= h($currentAdmin['admin_name']) ?></strong>
      </div>

      <form action="admin_logout.php" method="POST">
        <button type="submit" class="logout-btn">Logout</button>
      </form>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Administrator Update</span>
        <h1>Edit Admin Account Details</h1>
        <p>Update administrator profile information with a cleaner editing experience that matches the rest of your admin panel.</p>

        <div class="hero-meta">
          <div class="hero-pill">
            <span>Editing Admin</span>
            <strong><?= h($admin['admin_name']) ?></strong>
          </div>
          <div class="hero-pill">
            <span>Current Role</span>
            <strong><?= h($admin['admin_category']) ?></strong>
          </div>
        </div>
      </div>

      <div class="summary-card">
        <h2>Quick Summary</h2>

        <div class="summary-item">
          <span class="summary-label">Total Admins</span>
          <div class="summary-value"><?= $stats['total_admins'] ?></div>
          <div class="summary-note">Total administrator accounts currently available in the system.</div>
        </div>

        <div class="summary-item">
          <span class="summary-label">Super Admins</span>
          <div class="summary-value"><?= $stats['super_admins'] ?></div>
          <div class="summary-note">This helps you review role distribution before making changes.</div>
        </div>
      </div>
    </section>

    <section class="form-shell">
      <div class="form-header">
        <div>
          <h2>Admin Information</h2>
          <p class="form-copy">Update the name, email, and role below. Changes are saved directly to the existing admin record.</p>
        </div>

        <div class="top-actions">
          <a href="manage_admin.php" class="btn-secondary">Manage Admins</a>
          <a href="add_admin.php" class="btn-primary">Add New Admin</a>
        </div>
      </div>

      <?php if ($dbError !== ''): ?>
        <div class="alert error"><?= h($dbError) ?></div>
      <?php elseif ($success !== ''): ?>
        <div class="alert success"><?= h($success) ?></div>
      <?php elseif ($error !== ''): ?>
        <div class="alert error"><?= h($error) ?></div>
      <?php endif; ?>

      <form method="POST">
        <div class="form-grid">
          <div class="field">
            <label for="admin_name">Admin Name</label>
            <input type="text" id="admin_name" name="admin_name" value="<?= h($admin['admin_name']) ?>" <?= $dbError !== '' ? 'disabled' : '' ?> required>
          </div>

          <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= h($admin['email']) ?>" <?= $dbError !== '' ? 'disabled' : '' ?> required>
          </div>

          <div class="field">
            <label for="admin_category">Role</label>
            <select id="admin_category" name="admin_category" <?= $dbError !== '' ? 'disabled' : '' ?> required>
              <option value="Super Admin" <?= $admin['admin_category'] === 'Super Admin' ? 'selected' : '' ?>>Super Admin</option>
              <option value="Moderator" <?= $admin['admin_category'] === 'Moderator' ? 'selected' : '' ?>>Moderator</option>
              <option value="Editor" <?= $admin['admin_category'] === 'Editor' ? 'selected' : '' ?>>Editor</option>
              <option value="Viewer" <?= $admin['admin_category'] === 'Viewer' ? 'selected' : '' ?>>Viewer</option>
            </select>
            <div class="helper">Choose the role carefully because it controls the admin's access level in the panel.</div>
          </div>
        </div>

        <div class="actions">
          <button type="submit" class="btn-primary" <?= $dbError !== '' ? 'disabled' : '' ?>>Update Admin</button>
          <a href="manage_admin.php" class="btn-secondary">Back to Admin List</a>
        </div>
      </form>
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

    window.addEventListener("click", function (event) {
      if (!event.target.closest(".notification")) {
        const dropdown = document.getElementById("notifDropdown");
        if (dropdown && dropdown.classList.contains("show")) {
          dropdown.classList.remove("show");
        }
      }
    });
  </script>
</body>
</html>
