<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = (int) $_SESSION['admin_id'];
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";
$conn = new mysqli($servername, $username, $password, $dbname);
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
$pendingCount = $notifResult ? $notifResult->num_rows : 0;

$currentMonth = date("F");
$currentYear = (int) date("Y");
$monthNumber = (int) date("m");

$earningSql = "SELECT SUM(amount) AS total_income FROM payments WHERE payment_month = ? AND payment_year = ?";
$earningStmt = $conn->prepare($earningSql);
$earningStmt->bind_param("si", $currentMonth, $currentYear);
$earningStmt->execute();
$earningResult = $earningStmt->get_result()->fetch_assoc();
$monthlyIncome = (float) ($earningResult['total_income'] ?? 0);
$earningStmt->close();

$conn->query("
    CREATE TABLE IF NOT EXISTS expenses (
        expense_id INT AUTO_INCREMENT PRIMARY KEY,
        product_name VARCHAR(255) NOT NULL,
        quantity INT NOT NULL,
        price DECIMAL(12,2) NOT NULL,
        shop_name VARCHAR(255) NOT NULL,
        expense_date DATE NOT NULL,
        status VARCHAR(50) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

$costingSql = "SELECT SUM(price * quantity) AS total_costing FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?";
$costingStmt = $conn->prepare($costingSql);
$costingStmt->bind_param("ii", $monthNumber, $currentYear);
$costingStmt->execute();
$costingResult = $costingStmt->get_result()->fetch_assoc();
$monthlyCosting = (float) ($costingResult['total_costing'] ?? 0);
$costingStmt->close();

$profit = $monthlyIncome - $monthlyCosting;
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Financial Management</title>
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

.workspace {
  display: grid;
  grid-template-columns: minmax(0, 1.8fr) minmax(320px, 0.9fr);
  gap: 22px;
}

.panel {
  padding: 24px;
}

.panel h2 {
  margin: 0;
  font-size: 24px;
}

.panel-subtitle {
  margin: 8px 0 0;
  color: var(--muted);
  font-size: 14px;
  line-height: 1.6;
}

.grid-actions {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
  gap: 16px;
  margin-top: 22px;
}

.action-btn {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 18px;
  width: 100%;
  border-radius: 18px;
  text-decoration: none;
  font-weight: 700;
  font-size: 15px;
  color: #fff;
  box-shadow: 0 12px 24px rgba(17, 37, 63, 0.12);
  transition: transform 0.15s ease, box-shadow 0.15s ease, opacity 0.15s ease;
}

.action-btn:hover {
  transform: translateY(-3px);
  box-shadow: 0 16px 30px rgba(17, 37, 63, 0.16);
  opacity: 0.98;
}

.action-label {
  display: block;
  line-height: 1.45;
}

.action-icon {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: rgba(255,255,255,0.18);
  font-size: 18px;
  flex: 0 0 38px;
}

.action-blue { background: linear-gradient(135deg, #2e86de, #1b5fa7); }
.action-green { background: linear-gradient(135deg, #2fb46e, #1d8c52); }
.action-orange { background: linear-gradient(135deg, #ff9f43, #e67e22); }
.action-red { background: linear-gradient(135deg, #ff6b6b, #d64545); }
.action-indigo { background: linear-gradient(135deg, #6c63ff, #4a46c6); }
.action-teal { background: linear-gradient(135deg, #21b7b7, #138a8a); }

.snapshot-grid {
  display: grid;
  gap: 16px;
}

.snapshot {
  padding: 20px;
  border-radius: 22px;
  color: #fff;
  box-shadow: 0 16px 34px rgba(17, 37, 63, 0.16);
}

.snapshot small {
  display: block;
  font-size: 13px;
  opacity: 0.86;
  margin-bottom: 8px;
}

.snapshot strong {
  display: block;
  font-size: 30px;
  margin-bottom: 8px;
}

.snapshot span {
  display: block;
  font-size: 14px;
  opacity: 0.92;
}

.snapshot-income { background: radial-gradient(circle at top, #4caf50, #2e7d32); }
.snapshot-costing { background: radial-gradient(circle at top, #f44336, #c62828); }
.snapshot-profit { background: radial-gradient(circle at top, #2563eb, #1e40af); }

@media (max-width: 1080px) {
  .hero {
    grid-template-columns: 1fr 1fr;
  }

  .hero-card {
    grid-column: 1 / -1;
  }

  .workspace {
    grid-template-columns: 1fr;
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
}
</style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
    <div class="title">Financial Management</div>
  </div>

  <div class="nav-right">
    <div class="notification">
      <button type="button" class="notification-toggle" onclick="toggleDropdown()" aria-label="Toggle notifications">&#128276;</button>
      <?php if ($pendingCount > 0): ?>
        <span class="badge"><?= $pendingCount ?></span>
      <?php endif; ?>

      <div class="dropdown" id="notifDropdown">
        <?php if ($pendingCount > 0): ?>
          <?php while ($row = $notifResult->fetch_assoc()): ?>
            <a href="payment_action.php">
              Payment pending: <?= h($row['fullname']) ?>, <?= h($row['payment_month']) ?> <?= h($row['payment_year']) ?>
            </a>
          <?php endwhile; ?>
        <?php else: ?>
          <a href="#">No new notifications</a>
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
      <span class="eyebrow">Finance Desk</span>
      <h1>Track Income, Costing, and Profit Faster</h1>
      <p>Open monthly reports, costing tools, expense records, and profit summaries from one cleaner workspace that matches the rest of the admin panel.</p>
      <div class="hero-meta">
        <div class="hero-pill">
          <span>Current Month</span>
          <strong><?= h($currentMonth . ' ' . $currentYear) ?></strong>
        </div>
        <div class="hero-pill">
          <span>Admin Category</span>
          <strong><?= h($admin['admin_category'] ?: 'Not Set') ?></strong>
        </div>
      </div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Monthly Income</p>
      <p class="stat-value"><?= number_format($monthlyIncome, 2) ?></p>
      <div class="stat-note">Total collected income for <?= h($currentMonth) ?>.</div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Monthly Costing</p>
      <p class="stat-value"><?= number_format($monthlyCosting, 2) ?></p>
      <div class="stat-note">Combined expense total recorded this month.</div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Estimated Profit</p>
      <p class="stat-value"><?= number_format($profit, 2) ?></p>
      <div class="stat-note">Income minus monthly costing based on current entries.</div>
    </div>
  </section>

  <section class="workspace">
    <div class="panel">
      <h2>Financial Actions</h2>
      <p class="panel-subtitle">Open the exact report or costing workflow you need without digging through multiple pages.</p>

      <div class="grid-actions">
        <a href="add_costing.php" class="action-btn action-blue">
          <span class="action-label">Add Costing</span>
          <span class="action-icon">&#43;</span>
        </a>
        <a href="expenses_list.php" class="action-btn action-red">
          <span class="action-label">Costing List</span>
          <span class="action-icon">&#9776;</span>
        </a>
        <a href="income_report_monthly.php" class="action-btn action-green">
          <span class="action-label">Income Report Per Month</span>
          <span class="action-icon">&#128200;</span>
        </a>
        <a href="expenses_report_monthly.php" class="action-btn action-orange">
          <span class="action-label">Expenses Report Per Month</span>
          <span class="action-icon">&#128184;</span>
        </a>
        <a href="profit_report_monthly.php" class="action-btn action-indigo">
          <span class="action-label">Profit Report Per Month</span>
          <span class="action-icon">&#128176;</span>
        </a>
        <a href="bandwidth_costing.php" class="action-btn action-teal">
          <span class="action-label">Bandwidth Costing</span>
          <span class="action-icon">&#128246;</span>
        </a>
      </div>
    </div>

    <div class="snapshot-grid">
      <div class="snapshot snapshot-income">
        <small><?= h($currentMonth) ?> Income</small>
        <strong><?= number_format($monthlyIncome, 2) ?></strong>
        <span>Current month collections from payment records.</span>
      </div>

      <div class="snapshot snapshot-costing">
        <small><?= h($currentMonth) ?> Costing</small>
        <strong><?= number_format($monthlyCosting, 2) ?></strong>
        <span>Total expenses based on quantity and unit price entries.</span>
      </div>

      <div class="snapshot snapshot-profit">
        <small>Estimated Profit</small>
        <strong><?= number_format($profit, 2) ?></strong>
        <span>Live difference between recorded monthly income and costing.</span>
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
