<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$currentAdminId = (int) $_SESSION['admin_id'];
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

$adminStmt = $conn->prepare("SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?");
if ($adminStmt) {
    $adminStmt->bind_param("i", $currentAdminId);
    $adminStmt->execute();
    $adminResult = $adminStmt->get_result();
    if ($adminResult && $adminResult->num_rows > 0) {
        $admin = $adminResult->fetch_assoc();
    }
    $adminStmt->close();
}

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

$admins = [];
$result = $conn->query("SELECT admin_id, admin_name, email, admin_category FROM admins ORDER BY admin_id ASC");
while ($result && $row = $result->fetch_assoc()) {
    $admins[] = $row;
}

$stats = [
    'total_admins' => count($admins),
    'super_admins' => 0,
    'other_admins' => 0,
];

foreach ($admins as $item) {
    if (strcasecmp((string) ($item['admin_category'] ?? ''), 'Super Admin') === 0) {
        $stats['super_admins']++;
    } else {
        $stats['other_admins']++;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Admin</title>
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
      --shadow: 0 20px 50px rgba(17, 37, 63, 0.12);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 12px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.18), transparent 26%),
        linear-gradient(180deg, #f7faff 0%, var(--bg) 100%);
    }

    .navbar {
      color: white;
      padding: 16px 28px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      position: sticky;
      top: 0;
      z-index: 40;
      background: linear-gradient(135deg, #0e2b4a, #163b65);
      box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
    }

    .nav-left, .nav-right { display: flex; align-items: center; gap: 16px; }
    .title { font-size: 22px; font-weight: 700; letter-spacing: 0.3px; }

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
      max-width: 1280px;
      margin: 0 auto;
      padding: 28px 20px 40px;
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 1.7fr) repeat(3, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 22px;
    }

    .hero-card,
    .stat-card,
    .panel {
      background: var(--surface);
      border: 1px solid var(--border);
      box-shadow: var(--shadow);
      border-radius: var(--radius-lg);
    }

    .hero-card {
      padding: 26px 28px;
      background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
      color: #fff;
    }

    .eyebrow {
      display: inline-block;
      background: rgba(255,255,255,0.14);
      padding: 7px 12px;
      border-radius: 999px;
      font-size: 13px;
      margin-bottom: 12px;
    }

    .hero-card h1 { margin: 0 0 10px; font-size: 30px; }
    .hero-card p { margin: 0; color: rgba(255,255,255,0.86); line-height: 1.7; }
    .hero-meta { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 18px; }

    .hero-pill {
      background: rgba(255,255,255,0.14);
      border-radius: 14px;
      padding: 10px 14px;
      min-width: 130px;
    }

    .hero-pill span { display: block; font-size: 12px; opacity: 0.76; margin-bottom: 3px; }
    .hero-pill strong { font-size: 15px; }

    .stat-card { padding: 22px; }
    .stat-label { margin: 0 0 8px; color: var(--muted); font-size: 13px; text-transform: uppercase; letter-spacing: 0.7px; }
    .stat-value { margin: 0; font-size: 32px; font-weight: 800; }
    .stat-note { margin-top: 10px; font-size: 13px; color: var(--muted); line-height: 1.5; }

    .panel { padding: 24px; }

    .panel-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-bottom: 18px;
      flex-wrap: wrap;
    }

    .panel h2 { margin: 0; font-size: 22px; }
    .panel-subtitle { margin: 6px 0 0; color: var(--muted); font-size: 14px; line-height: 1.6; }

    .panel-actions {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }

    .btn-primary,
    .btn-secondary {
      border: 0;
      border-radius: 999px;
      padding: 10px 16px;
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

    .table-wrap {
      overflow-x: auto;
      border: 1px solid #e5edf7;
      border-radius: 18px;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 14px;
      min-width: 860px;
      background: #fff;
    }

    th, td {
      padding: 13px 12px;
      border-bottom: 1px solid #e9eef5;
      text-align: left;
      white-space: nowrap;
    }

    th {
      background: #f5f8fd;
      color: #42536a;
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
    }

    tr:hover td { background: #fbfdff; }

    .role-badge {
      display: inline-flex;
      align-items: center;
      padding: 6px 10px;
      border-radius: 999px;
      font-weight: 700;
      font-size: 13px;
      background: var(--surface-soft);
      color: var(--primary);
    }

    .role-badge.super {
      background: var(--warning-soft);
      color: #b86500;
    }

    .action-group {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }

    .action-btn {
      padding: 8px 12px;
      border-radius: 10px;
      text-decoration: none;
      color: #fff;
      font-weight: 700;
      font-size: 12px;
    }

    .edit-btn { background:#28a745; }
    .delete-btn { background:#dc3545; }

    .empty-state {
      text-align: center;
      padding: 26px 16px;
      color: var(--muted);
      font-weight: 600;
    }

    @media (max-width: 1080px) {
      .hero { grid-template-columns: 1fr 1fr; }
      .hero-card { grid-column: 1 / -1; }
    }

    @media (max-width: 720px) {
      .navbar { padding: 14px 16px; flex-wrap: wrap; gap: 10px; }
      .nav-right { width: 100%; justify-content: space-between; }
      .page { padding: 18px 14px 30px; }
      .hero { grid-template-columns: 1fr; }
      .dropdown { right: 0; width: min(320px, calc(100vw - 30px)); }
      .profile-chip { display: none; }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <div class="navbar">
    <div class="nav-left">
      <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
      <div class="title">Manage Admin</div>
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
        <strong><?= h($admin['admin_name']) ?></strong>
      </div>

      <form action="admin_logout.php" method="POST">
        <button type="submit" class="logout-btn">Logout</button>
      </form>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Admin Control</span>
        <h1>Manage Administrator Accounts</h1>
        <p>Review all administrator accounts, check roles quickly, and jump into editing or adding new admins from one clean control panel.</p>
        <div class="hero-meta">
          <div class="hero-pill">
            <span>Total Admins</span>
            <strong><?= $stats['total_admins'] ?></strong>
          </div>
          <div class="hero-pill">
            <span>Super Admins</span>
            <strong><?= $stats['super_admins'] ?></strong>
          </div>
        </div>
      </div>

      <div class="stat-card">
        <p class="stat-label">Other Admins</p>
        <p class="stat-value"><?= $stats['other_admins'] ?></p>
        <div class="stat-note">All non-super-admin roles currently listed in the system.</div>
      </div>

      <div class="stat-card">
        <p class="stat-label">Pending Requests</p>
        <p class="stat-value"><?= $pendingCount ?></p>
        <div class="stat-note">Payments waiting for approval right now.</div>
      </div>

      <div class="stat-card">
        <p class="stat-label">Quick Action</p>
        <p class="stat-value">Add</p>
        <div class="stat-note">Create a new admin account from the shortcut below.</div>
      </div>
    </section>

    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>Admin Directory</h2>
          <p class="panel-subtitle">View every admin account with role and contact information in one place.</p>
        </div>
        <div class="panel-actions">
          <a href="admin_dashboard.php" class="btn-secondary">Back to Dashboard</a>
          <a href="add_admin.php" class="btn-primary">Add Admin</a>
        </div>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Name</th>
              <th>Email</th>
              <th>Role</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($admins)): ?>
              <?php $count = 1; ?>
              <?php foreach ($admins as $item): ?>
                <?php $isSuperAdmin = strcasecmp((string) ($item['admin_category'] ?? ''), 'Super Admin') === 0; ?>
                <tr>
                  <td><?= $count++ ?></td>
                  <td><?= h($item['admin_name']) ?></td>
                  <td><?= h($item['email']) ?></td>
                  <td>
                    <span class="role-badge <?= $isSuperAdmin ? 'super' : '' ?>">
                      <?= h($item['admin_category'] ?: 'Not Set') ?>
                    </span>
                  </td>
                  <td>
                    <div class="action-group">
                      <a href="edit_admin.php?id=<?= (int) $item['admin_id'] ?>" class="action-btn edit-btn">Edit</a>
                      <a href="delete_admin.php?id=<?= (int) $item['admin_id'] ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this admin?')">Delete</a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" class="empty-state">No admins found.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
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
