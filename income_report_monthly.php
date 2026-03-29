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
    'admin_category' => 'Not Set',
];

$adminStmt = $conn->prepare("SELECT admin_name, admin_category FROM admins WHERE admin_id = ?");
$adminStmt->bind_param("i", $adminId);
$adminStmt->execute();
$adminResult = $adminStmt->get_result();
if ($adminResult && $adminResult->num_rows > 0) {
    $admin = $adminResult->fetch_assoc();
}
$adminStmt->close();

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

$selectedMonth = isset($_GET['month']) ? (int) $_GET['month'] : (int) date("m");
$selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : (int) date("Y");
$monthName = date("F", mktime(0, 0, 0, $selectedMonth, 1));

$totalStmt = $conn->prepare("
    SELECT SUM(amount) AS total_income
    FROM payments
    WHERE payment_month = ? AND payment_year = ?
");
$totalStmt->bind_param("si", $monthName, $selectedYear);
$totalStmt->execute();
$totalIncome = (float) ($totalStmt->get_result()->fetch_assoc()['total_income'] ?? 0);
$totalStmt->close();

$listStmt = $conn->prepare("
    SELECT payment_date, fullname, amount
    FROM payments p
    JOIN users u ON p.user_id = u.userid
    WHERE payment_month = ? AND payment_year = ?
    ORDER BY payment_date ASC
");
$listStmt->bind_param("si", $monthName, $selectedYear);
$listStmt->execute();
$listResult = $listStmt->get_result();

$rows = [];
$maxAmount = 0;
while ($r = $listResult->fetch_assoc()) {
    $rows[] = $r;
    if ((float) $r['amount'] > $maxAmount) {
        $maxAmount = (float) $r['amount'];
    }
}
$listStmt->close();

$entryCount = count($rows);
$averageIncome = $entryCount > 0 ? $totalIncome / $entryCount : 0;
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Monthly Income Report</title>
<style>
:root {
  --bg: #eef4ff;
  --surface: rgba(255, 255, 255, 0.96);
  --surface-soft: #f7faff;
  --primary: #163b65;
  --primary-strong: #0e2b4a;
  --text: #172133;
  --muted: #64748b;
  --border: rgba(22, 59, 101, 0.10);
  --shadow: 0 20px 50px rgba(17, 37, 63, 0.12);
  --radius-lg: 24px;
  --radius-md: 18px;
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
  padding: 28px;
  color: #fff;
  background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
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
  font-size: 30px;
}

.hero-card p {
  margin: 0;
  color: rgba(255,255,255,0.86);
  line-height: 1.7;
  max-width: 680px;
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
  min-width: 130px;
}

.hero-pill span {
  display: block;
  font-size: 12px;
  opacity: 0.76;
  margin-bottom: 3px;
}

.hero-pill strong { font-size: 15px; }

.stat-card { padding: 22px; }

.stat-label {
  margin: 0 0 8px;
  color: var(--muted);
  font-size: 13px;
  text-transform: uppercase;
  letter-spacing: 0.7px;
}

.stat-value {
  margin: 0;
  font-size: 32px;
  font-weight: 800;
}

.stat-note {
  margin-top: 10px;
  font-size: 13px;
  color: var(--muted);
  line-height: 1.5;
}

.panel {
  padding: 24px;
}

.panel-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 18px;
  flex-wrap: wrap;
}

.panel h2 {
  margin: 0;
  font-size: 24px;
}

.panel-subtitle {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 14px;
  line-height: 1.6;
}

.panel-actions {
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

.filter-card {
  margin-bottom: 20px;
  padding: 18px;
  border-radius: var(--radius-md);
  background: var(--surface-soft);
  border: 1px solid #e5edf7;
}

.form-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 14px;
  align-items: end;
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

.summary {
  background: linear-gradient(135deg, #4caf50, #2e7d32);
  color: #fff;
  padding: 25px;
  border-radius: 18px;
  text-align: center;
  margin-bottom: 24px;
}

.summary h3 {
  margin: 0;
  font-size: 22px;
}

.summary p {
  margin: 10px 0 0;
  font-size: 34px;
  font-weight: 800;
}

.table-shell {
  overflow-x: auto;
  border: 1px solid #e5edf7;
  border-radius: 18px;
  margin-bottom: 24px;
}

table {
  width: 100%;
  border-collapse: collapse;
  min-width: 760px;
  background: #fff;
}

th, td {
  border-bottom: 1px solid #e9eef5;
  padding: 12px 12px;
  text-align: left;
}

th {
  background: #f5f8fd;
  color: #42536a;
  font-size: 13px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.amount-cell {
  font-weight: 700;
  color: #17643b;
}

.chart {
  display: grid;
  gap: 10px;
}

.bar-row {
  display: grid;
  grid-template-columns: minmax(140px, 220px) 1fr auto;
  gap: 12px;
  align-items: center;
}

.bar-label {
  font-size: 13px;
  color: var(--primary-strong);
  font-weight: 700;
}

.bar-track {
  width: 100%;
  height: 18px;
  border-radius: 999px;
  background: #e8eef8;
  overflow: hidden;
}

.bar {
  height: 100%;
  background: linear-gradient(135deg, #4caf50, #2e7d32);
  border-radius: 999px;
}

.bar-value {
  font-size: 13px;
  font-weight: 700;
  color: var(--primary-strong);
}

@media print {
  .navbar, .filter-card, .panel-actions { display: none !important; }
  body { background: #fff; }
  .page, .panel { padding: 0; border: none; box-shadow: none; }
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
    gap: 10px;
  }

  .nav-right {
    width: 100%;
    justify-content: space-between;
  }

  .title { font-size: 18px; }
  .profile-chip { display: none; }
  .page { padding: 18px 14px 30px; }
  .hero { grid-template-columns: 1fr; }
  .bar-row { grid-template-columns: 1fr; }
}
</style>
</head>

<body>
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
    <div class="title">Income Report (Monthly)</div>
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
          <?php foreach ($notifications as $n): ?>
            <a href="payment_action.php"><?= h($n['fullname']) ?> - <?= h($n['payment_month']) ?> <?= h($n['payment_year']) ?></a>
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
      <span class="eyebrow">Income Analytics</span>
      <h1>Review Monthly Income at a Glance</h1>
      <p>Filter by month and year to inspect total income, transaction details, and a visual income chart from one cleaner finance report screen.</p>
      <div class="hero-meta">
        <div class="hero-pill">
          <span>Report Month</span>
          <strong><?= h($monthName . ' ' . $selectedYear) ?></strong>
        </div>
        <div class="hero-pill">
          <span>Admin Category</span>
          <strong><?= h($admin['admin_category'] ?: 'Not Set') ?></strong>
        </div>
      </div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Total Income</p>
      <p class="stat-value"><?= number_format($totalIncome, 2) ?></p>
      <div class="stat-note">Combined income for the selected month and year.</div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Transactions</p>
      <p class="stat-value"><?= $entryCount ?></p>
      <div class="stat-note">Number of payment rows included in this report.</div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Average Income</p>
      <p class="stat-value"><?= number_format($averageIncome, 2) ?></p>
      <div class="stat-note">Average amount per listed income entry.</div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Monthly Income Report</h2>
        <p class="panel-subtitle">Choose a month and year to update the report instantly, then print it if needed.</p>
      </div>

      <div class="panel-actions">
        <a href="financial_management.php" class="btn-secondary">Finance Panel</a>
        <button type="button" class="btn-primary" onclick="window.print()">Print Report</button>
      </div>
    </div>

    <div class="filter-card">
      <form method="GET" class="form-row">
        <div>
          <select name="month">
            <?php for ($m = 1; $m <= 12; $m++): ?>
              <option value="<?= $m ?>" <?= $selectedMonth === $m ? 'selected' : '' ?>>
                <?= h(date("F", mktime(0, 0, 0, $m, 1))) ?>
              </option>
            <?php endfor; ?>
          </select>
        </div>

        <div>
          <select name="year">
            <?php for ($y = date("Y") - 5; $y <= date("Y") + 1; $y++): ?>
              <option value="<?= $y ?>" <?= $selectedYear === (int) $y ? 'selected' : '' ?>>
                <?= $y ?>
              </option>
            <?php endfor; ?>
          </select>
        </div>

        <div>
          <button type="submit" class="btn-primary">View Report</button>
        </div>
      </form>
    </div>

    <div class="summary">
      <h3><?= h($monthName) ?> <?= $selectedYear ?> Total Income</h3>
      <p><?= number_format($totalIncome, 2) ?> BDT</p>
    </div>

    <h3>Income Details</h3>
    <div class="table-shell">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Customer Name</th>
            <th>Amount</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($rows)): ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><?= h(date("d M Y", strtotime((string) $r['payment_date']))) ?></td>
                <td><?= h($r['fullname']) ?></td>
                <td class="amount-cell"><?= number_format((float) $r['amount'], 2) ?> BDT</td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="3">No income found.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <h3>Income Chart</h3>
    <div class="chart">
      <?php if (!empty($rows)): ?>
        <?php foreach ($rows as $r): ?>
          <?php $width = $maxAmount > 0 ? (((float) $r['amount'] / $maxAmount) * 100) : 0; ?>
          <div class="bar-row">
            <div class="bar-label"><?= h($r['fullname']) ?></div>
            <div class="bar-track">
              <div class="bar" style="width: <?= $width ?>%"></div>
            </div>
            <div class="bar-value"><?= number_format((float) $r['amount'], 0) ?> BDT</div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div>No chart data available for the selected period.</div>
      <?php endif; ?>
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
