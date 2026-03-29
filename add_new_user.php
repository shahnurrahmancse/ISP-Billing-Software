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

$adminStmt = $conn->prepare("SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?");
if ($adminStmt) {
    $adminStmt->bind_param("i", $adminId);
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

$packages = [];
$packageResult = $conn->query("SELECT package_id, package_name FROM package ORDER BY package_name ASC");
if ($packageResult) {
    while ($row = $packageResult->fetch_assoc()) {
        $packages[] = $row;
    }
}

$formData = [
    'username' => '',
    'fullname' => '',
    'onu_serial' => '',
    'nid_number' => '',
    'date_of_birth' => '',
    'location' => '',
    'phone_number' => '',
    'connection_date' => '',
    'package_id' => '',
];

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($formData as $key => $value) {
        $formData[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    $userPassword = trim((string) ($_POST['upassword'] ?? ''));
    $packageId = (int) ($formData['package_id'] !== '' ? $formData['package_id'] : 0);

    if (
        $formData['username'] === '' ||
        $userPassword === '' ||
        $formData['fullname'] === '' ||
        $formData['onu_serial'] === '' ||
        $formData['nid_number'] === '' ||
        $formData['date_of_birth'] === '' ||
        $formData['location'] === '' ||
        $formData['phone_number'] === '' ||
        $formData['connection_date'] === '' ||
        $packageId === 0
    ) {
        $message = 'Please fill in all required fields.';
        $messageType = 'error';
    } elseif (strlen($userPassword) < 6) {
        $message = 'Password must be at least 6 characters long.';
        $messageType = 'error';
    } else {
        $checkStmt = $conn->prepare("SELECT userid FROM users WHERE username = ? LIMIT 1");
        $checkStmt->bind_param("s", $formData['username']);
        $checkStmt->execute();
        $existingUser = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if ($existingUser) {
            $message = 'This username already exists. Please choose another one.';
            $messageType = 'error';
        } else {
            $hashedPassword = password_hash($userPassword, PASSWORD_DEFAULT);

            $insertStmt = $conn->prepare(
                "INSERT INTO users
                (username, userpassword, fullname, onu_serial, nid_number, date_of_birth, location, phone_number, connection_date, package_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $insertStmt->bind_param(
                "sssssssssi",
                $formData['username'],
                $hashedPassword,
                $formData['fullname'],
                $formData['onu_serial'],
                $formData['nid_number'],
                $formData['date_of_birth'],
                $formData['location'],
                $formData['phone_number'],
                $formData['connection_date'],
                $packageId
            );

            if ($insertStmt->execute()) {
                $message = 'User added successfully.';
                $messageType = 'success';
                foreach ($formData as $key => $value) {
                    $formData[$key] = '';
                }
            } else {
                $message = 'Failed to add user: ' . $insertStmt->error;
                $messageType = 'error';
            }

            $insertStmt->close();
        }
    }
}

$totalPackages = count($packages);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Add New User</title>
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
      display: block;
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
      max-width: 1240px;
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
    .summary-card,
    .form-shell {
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
      max-width: 560px;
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

    .summary-card {
      padding: 24px;
      display: grid;
      gap: 18px;
      align-content: start;
    }

    .summary-card h2 {
      margin: 0;
      font-size: 20px;
    }

    .summary-stat {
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

    .form-shell {
      padding: 24px;
    }

    .section-title {
      margin: 0 0 8px;
      font-size: 24px;
    }

    .section-copy {
      margin: 0 0 20px;
      color: var(--muted);
      line-height: 1.6;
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
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 18px;
    }

    .field {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .field.full {
      grid-column: 1 / -1;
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

    .btn-primary,
    .btn-secondary {
      border: 0;
      border-radius: 999px;
      padding: 13px 18px;
      font-weight: 700;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .btn-primary {
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
    }

    .btn-secondary {
      color: var(--primary);
      background: #eef4ff;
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

      .profile-chip {
        display: none;
      }

      .hero-card,
      .summary-card,
      .form-shell {
        padding: 20px;
      }

      .hero-card h1 {
        font-size: 26px;
      }

      .actions {
        flex-direction: column;
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <div class="navbar">
    <div class="nav-left">
      <button class="drawer-btn" type="button" onclick="openDrawer()">&#9776;</button>
      <div class="title">Add New User</div>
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
        <span class="eyebrow">User Onboarding</span>
        <h1>Create a New Subscriber</h1>
        <p>Add a new user with connection details, identity information, and package assignment from a cleaner and faster onboarding form.</p>
        <div class="hero-meta">
          <span class="hero-pill">Available Packages: <?= $totalPackages ?></span>
          <span class="hero-pill">Pending Requests: <?= $pendingCount ?></span>
        </div>
      </div>

      <div class="summary-card">
        <h2>Quick Notes</h2>
        <div class="summary-stat">
          <span class="summary-label">Required Fields</span>
          <div class="summary-value">10</div>
        </div>
        <div class="summary-stat">
          <span class="summary-label">Password Rule</span>
          <div class="summary-value">6+</div>
        </div>
      </div>
    </section>

    <section class="form-shell">
      <h2 class="section-title">New User Details</h2>
      <p class="section-copy">Complete the required fields below to register a new subscriber in the system.</p>

      <?php if ($message !== ''): ?>
        <div class="alert <?= $messageType === 'success' ? 'success' : 'error' ?>"><?= h($message) ?></div>
      <?php endif; ?>

      <form method="POST">
        <div class="form-grid">
          <div class="field">
            <label for="username">Username</label>
            <input id="username" type="text" name="username" value="<?= h($formData['username']) ?>" required>
          </div>

          <div class="field">
            <label for="upassword">Password</label>
            <input id="upassword" type="password" name="upassword" required>
            <div class="helper">Use at least 6 characters.</div>
          </div>

          <div class="field full">
            <label for="fullname">Full Name</label>
            <input id="fullname" type="text" name="fullname" value="<?= h($formData['fullname']) ?>" required>
          </div>

          <div class="field">
            <label for="onu_serial">ONU Serial</label>
            <input id="onu_serial" type="text" name="onu_serial" value="<?= h($formData['onu_serial']) ?>" required>
          </div>

          <div class="field">
            <label for="nid_number">NID Number</label>
            <input id="nid_number" type="text" name="nid_number" value="<?= h($formData['nid_number']) ?>" required>
          </div>

          <div class="field">
            <label for="date_of_birth">Date of Birth</label>
            <input id="date_of_birth" type="date" name="date_of_birth" value="<?= h($formData['date_of_birth']) ?>" required>
          </div>

          <div class="field">
            <label for="connection_date">Connection Date</label>
            <input id="connection_date" type="date" name="connection_date" value="<?= h($formData['connection_date']) ?>" required>
          </div>

          <div class="field">
            <label for="location">Location</label>
            <input id="location" type="text" name="location" value="<?= h($formData['location']) ?>" required>
          </div>

          <div class="field">
            <label for="phone_number">Phone Number</label>
            <input id="phone_number" type="text" name="phone_number" value="<?= h($formData['phone_number']) ?>" required>
          </div>

          <div class="field full">
            <label for="package_id">Package</label>
            <select id="package_id" name="package_id" required>
              <option value="">Select a package</option>
              <?php foreach ($packages as $package): ?>
                <option value="<?= (int) $package['package_id'] ?>" <?= $formData['package_id'] == (string) $package['package_id'] ? 'selected' : '' ?>>
                  <?= h($package['package_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="actions">
          <button class="btn-primary" type="submit">Add User</button>
          <a class="btn-secondary" href="view_user.php">Back to User List</a>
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
        if (dropdown) {
          dropdown.classList.remove("show");
        }
      }
    });
  </script>
</body>
</html>
