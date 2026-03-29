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

$selectedMonth = trim((string) ($_GET['month'] ?? ''));
$selectedYear = trim((string) ($_GET['year'] ?? ''));
$selectedLocation = trim((string) ($_GET['location'] ?? ''));

$months = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December"
];

$locations = [];
$locationQuery = $conn->query("SELECT DISTINCT location FROM users WHERE location IS NOT NULL AND TRIM(location) <> '' ORDER BY location ASC");
while ($locationQuery && $row = $locationQuery->fetch_assoc()) {
    $locations[] = $row['location'];
}

$payments = [];
$stats = [
    'total_users' => 0,
    'approved_amount' => 0,
    'rejected_amount' => 0,
    'grand_total' => 0,
];

if ($selectedMonth !== '' && $selectedYear !== '') {
    $sql = "
        SELECT p.*, u.username, u.userid, u.location
        FROM payments p
        JOIN users u ON p.user_id = u.userid
        WHERE p.payment_month = ? AND p.payment_year = ?
    ";

    if ($selectedLocation !== '') {
        $sql .= " AND u.location = ?";
    }

    $sql .= " ORDER BY u.username ASC, p.payment_date DESC";

    $stmt = $conn->prepare($sql);
    if ($selectedLocation !== '') {
        $stmt->bind_param("sis", $selectedMonth, $selectedYear, $selectedLocation);
    } else {
        $stmt->bind_param("si", $selectedMonth, $selectedYear);
    }

    $stmt->execute();
    $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $userIds = [];
    foreach ($payments as $payment) {
        $status = strtolower((string) ($payment['admin_status'] ?? ''));
        $amount = (float) ($payment['amount'] ?? 0);

        if ($status === 'approved' || $status === 'paid') {
            $stats['approved_amount'] += $amount;
        } elseif ($status === 'rejected') {
            $stats['rejected_amount'] += $amount;
        }

        if (isset($payment['userid'])) {
            $userIds[(int) $payment['userid']] = true;
        }
    }

    $stats['total_users'] = count($userIds);
    $stats['grand_total'] = $stats['approved_amount'] + $stats['rejected_amount'];
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>All Payments</title>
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
      max-width: 1320px;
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

    .filter-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 16px;
      margin-top: 18px;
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

    select {
      width: 100%;
      padding: 13px 14px;
      border-radius: 14px;
      border: 1px solid #d4deeb;
      background: #fff;
      font: inherit;
      color: var(--text);
    }

    select:focus {
      outline: none;
      border-color: #4f7db0;
      box-shadow: 0 0 0 4px rgba(79, 125, 176, 0.14);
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

    .table-wrap { overflow-x: auto; }

    table {
      width: 100%;
      border-collapse: collapse;
      background: #fff;
      border-radius: 18px;
      overflow: hidden;
    }

    th, td {
      padding: 14px 12px;
      text-align: left;
      border-bottom: 1px solid #e8edf4;
      white-space: nowrap;
    }

    th {
      background: #f4f8ff;
      color: var(--primary-strong);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    tr:last-child td { border-bottom: 0; }
    tbody tr:hover { background: #f9fbff; }

    .status-badge {
      display: inline-flex;
      align-items: center;
      padding: 6px 10px;
      border-radius: 999px;
      font-weight: 700;
      font-size: 13px;
    }

    .status-approved,
    .status-paid {
      background: var(--accent-soft);
      color: var(--accent);
    }

    .status-rejected {
      background: var(--danger-soft);
      color: var(--danger);
    }

    .status-pending {
      background: var(--warning-soft);
      color: #b86500;
    }

    .summary-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 16px;
      margin-bottom: 18px;
    }

    .summary-card {
      padding: 18px;
      border-radius: var(--radius-md);
      background: var(--surface-soft);
      border: 1px solid var(--border);
    }

    .summary-card span {
      display: block;
      margin-bottom: 8px;
      color: var(--muted);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .summary-card strong {
      font-size: 24px;
      color: var(--primary-strong);
    }

    .empty-state {
      padding: 28px;
      text-align: center;
      color: var(--muted);
    }

    @media (max-width: 1080px) {
      .hero {
        grid-template-columns: 1fr 1fr;
      }

      .hero-card {
        grid-column: 1 / -1;
      }
    }

    @media (max-width: 720px) {
      .navbar {
        padding: 14px 16px;
        flex-wrap: wrap;
        gap: 12px;
      }

      .nav-right { width: 100%; justify-content: space-between; }
      .title { font-size: 20px; }
      .page { padding: 18px 14px 30px; }
      .hero { grid-template-columns: 1fr; }
      .profile-chip { display: none; }
      .dropdown { width: min(320px, calc(100vw - 30px)); right: -30px; }
      .actions { flex-direction: column; }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <div class="navbar">
    <div class="nav-left">
      <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
      <div class="title">All Payments</div>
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
        <span class="eyebrow">Payments Overview</span>
        <h1>Track Monthly Payment Activity</h1>
        <p>Filter payments by month, year, and location, then review approval totals, rejected totals, and user coverage from one cleaner dashboard.</p>
        <div class="hero-meta">
          <div class="hero-pill">
            <span>Selected Month</span>
            <strong><?= h($selectedMonth !== '' ? $selectedMonth : 'Not Selected') ?></strong>
          </div>
          <div class="hero-pill">
            <span>Selected Year</span>
            <strong><?= h($selectedYear !== '' ? $selectedYear : 'Not Selected') ?></strong>
          </div>
          <div class="hero-pill">
            <span>Selected Location</span>
            <strong><?= h($selectedLocation !== '' ? $selectedLocation : 'All') ?></strong>
          </div>
        </div>
      </div>

      <div class="stat-card">
        <p class="stat-label">Pending Requests</p>
        <p class="stat-value"><?= $pendingCount ?></p>
        <div class="stat-note">Payments currently waiting for admin action.</div>
      </div>

      <div class="stat-card">
        <p class="stat-label">Approved Amount</p>
        <p class="stat-value">Tk <?= number_format($stats['approved_amount'], 2) ?></p>
        <div class="stat-note">Approved or paid transactions from the filtered view.</div>
      </div>

      <div class="stat-card">
        <p class="stat-label">Rejected Amount</p>
        <p class="stat-value">Tk <?= number_format($stats['rejected_amount'], 2) ?></p>
        <div class="stat-note">Rejected transaction total from the filtered view.</div>
      </div>
    </section>

    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>Filter Payments</h2>
          <p class="panel-subtitle">Choose a month, year, and optional location to load payment results.</p>
        </div>
      </div>

      <form method="GET">
        <div class="filter-grid">
          <div class="field">
            <label for="month">Month</label>
            <select id="month" name="month" required>
              <option value="">Select month</option>
              <?php foreach ($months as $month): ?>
                <option value="<?= h($month) ?>" <?= $selectedMonth === $month ? 'selected' : '' ?>><?= h($month) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="year">Year</label>
            <select id="year" name="year" required>
              <option value="">Select year</option>
              <?php for ($year = (int) date("Y"); $year >= 2020; $year--): ?>
                <option value="<?= $year ?>" <?= $selectedYear === (string) $year ? 'selected' : '' ?>><?= $year ?></option>
              <?php endfor; ?>
            </select>
          </div>

          <div class="field">
            <label for="location">Location</label>
            <select id="location" name="location">
              <option value="">All locations</option>
              <?php foreach ($locations as $location): ?>
                <option value="<?= h($location) ?>" <?= $selectedLocation === $location ? 'selected' : '' ?>><?= h($location) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="actions">
          <button class="btn-primary" type="submit">Apply Filter</button>
          <a class="btn-secondary" href="all_payments.php">Reset</a>
        </div>
      </form>
    </section>

    <?php if ($selectedMonth !== '' && $selectedYear !== ''): ?>
      <section class="panel">
        <div class="panel-header">
          <div>
            <h2>Payment Results</h2>
            <p class="panel-subtitle">
              Showing <?= h($selectedMonth) ?> <?= h($selectedYear) ?><?= $selectedLocation !== '' ? ' | Location: ' . h($selectedLocation) : '' ?> | Total Users Paid: <?= $stats['total_users'] ?>
            </p>
          </div>
        </div>

        <div class="summary-grid">
          <div class="summary-card">
            <span>Users Paid This Month</span>
            <strong><?= $stats['total_users'] ?> Users</strong>
          </div>
          <div class="summary-card">
            <span>Total Approved</span>
            <strong>Tk <?= number_format($stats['approved_amount'], 2) ?></strong>
          </div>
          <div class="summary-card">
            <span>Total Rejected</span>
            <strong>Tk <?= number_format($stats['rejected_amount'], 2) ?></strong>
          </div>
          <div class="summary-card">
            <span>Grand Total</span>
            <strong>Tk <?= number_format($stats['grand_total'], 2) ?></strong>
          </div>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Username</th>
                <th>Location</th>
                <th>Payment Date</th>
                <th>Method</th>
                <th>Transaction ID</th>
                <th>Note</th>
                <th>Amount</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($payments)): ?>
                <?php foreach ($payments as $payment): ?>
                  <?php $statusClass = 'status-' . strtolower((string) ($payment['admin_status'] ?? 'pending')); ?>
                  <tr>
                    <td><?= h($payment['username'] ?? '') ?></td>
                    <td><?= h($payment['location'] ?? '') ?></td>
                    <td><?= h($payment['payment_date'] ?? '') ?></td>
                    <td><?= h($payment['payment_method'] ?? '') ?></td>
                    <td><?= h($payment['transaction_id'] ?? '') ?></td>
                    <td><?= h($payment['payment_note'] ?? '') ?></td>
                    <td>Tk <?= number_format((float) ($payment['amount'] ?? 0), 2) ?></td>
                    <td><span class="status-badge <?= h($statusClass) ?>"><?= h($payment['admin_status'] ?? 'Pending') ?></span></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8" class="empty-state">No payments found for the selected filters.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>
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
