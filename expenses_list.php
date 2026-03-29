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

$filterYear = trim((string) ($_GET['year'] ?? ''));
$filterMonth = trim((string) ($_GET['month'] ?? ''));
$filterShop = trim((string) ($_GET['shop'] ?? ''));

$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$query = "SELECT * FROM expenses WHERE 1=1";
$countQuery = "SELECT COUNT(*) AS total_records FROM expenses WHERE 1=1";
$params = [];
$types = "";
$countParams = [];
$countTypes = "";

if ($filterYear !== '') {
    $query .= " AND YEAR(expense_date) = ?";
    $countQuery .= " AND YEAR(expense_date) = ?";
    $types .= "i";
    $params[] = (int) $filterYear;
    $countTypes .= "i";
    $countParams[] = (int) $filterYear;
}

if ($filterMonth !== '') {
    $query .= " AND MONTH(expense_date) = ?";
    $countQuery .= " AND MONTH(expense_date) = ?";
    $types .= "i";
    $params[] = (int) $filterMonth;
    $countTypes .= "i";
    $countParams[] = (int) $filterMonth;
}

if ($filterShop !== '') {
    $query .= " AND shop_name LIKE ?";
    $countQuery .= " AND shop_name LIKE ?";
    $shopLike = "%" . $filterShop . "%";
    $types .= "s";
    $params[] = $shopLike;
    $countTypes .= "s";
    $countParams[] = $shopLike;
}

$query .= " ORDER BY expense_id ASC LIMIT ? OFFSET ?";
$types .= "ii";
$params[] = $limit;
$params[] = $offset;

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$expenses = $stmt->get_result();

$countStmt = $conn->prepare($countQuery);
if (!empty($countParams)) {
    $countStmt->bind_param($countTypes, ...$countParams);
}
$countStmt->execute();
$totalRecords = (int) ($countStmt->get_result()->fetch_assoc()['total_records'] ?? 0);
$countStmt->close();
$totalPages = max(1, (int) ceil($totalRecords / $limit));

$totalSql = "SELECT SUM(price * quantity) AS total_expense FROM expenses WHERE 1=1";
$totalParams = [];
$totalTypes = "";

if ($filterYear !== '') {
    $totalSql .= " AND YEAR(expense_date) = ?";
    $totalTypes .= "i";
    $totalParams[] = (int) $filterYear;
}
if ($filterMonth !== '') {
    $totalSql .= " AND MONTH(expense_date) = ?";
    $totalTypes .= "i";
    $totalParams[] = (int) $filterMonth;
}
if ($filterShop !== '') {
    $totalSql .= " AND shop_name LIKE ?";
    $totalTypes .= "s";
    $totalParams[] = "%" . $filterShop . "%";
}

$totalStmt = $conn->prepare($totalSql);
if (!empty($totalParams)) {
    $totalStmt->bind_param($totalTypes, ...$totalParams);
}
$totalStmt->execute();
$totalExpense = (float) ($totalStmt->get_result()->fetch_assoc()['total_expense'] ?? 0);
$totalStmt->close();

$monthExpenseCount = 0;
$monthCountSql = "SELECT COUNT(*) AS total_month_expenses FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?";
$monthNumber = (int) date('m');
$currentYear = (int) date('Y');
$monthCountStmt = $conn->prepare($monthCountSql);
$monthCountStmt->bind_param("ii", $monthNumber, $currentYear);
$monthCountStmt->execute();
$monthExpenseCount = (int) ($monthCountStmt->get_result()->fetch_assoc()['total_month_expenses'] ?? 0);
$monthCountStmt->close();

$currentMonth = date('F');
$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Expenses List</title>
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
.btn-secondary,
.print-btn,
.pdf-btn {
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

.btn-primary,
.pdf-btn {
  background: linear-gradient(135deg, #2e86de, #1b5fa7);
  color: #fff;
}

.btn-secondary,
.print-btn {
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

.filter-form {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 14px;
  align-items: end;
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
}

.summary-line {
  margin: 0 0 18px;
  font-size: 16px;
  font-weight: 700;
  color: var(--primary-strong);
}

.table-shell {
  overflow-x: auto;
  border: 1px solid #e5edf7;
  border-radius: 18px;
}

table {
  width: 100%;
  border-collapse: collapse;
  min-width: 1100px;
  background: #fff;
}

th, td {
  padding: 12px 12px;
  border-bottom: 1px solid #e9eef5;
  text-align: center;
  white-space: nowrap;
}

th {
  background: #f5f8fd;
  color: #42536a;
  font-size: 13px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

tr:hover td { background: #fbfdff; }

.status-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 6px 10px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 13px;
}

.status-paid {
  background: #eaf8ef;
  color: #17643b;
}

.status-pending {
  background: #fff1df;
  color: #b86500;
}

.action-btn {
  padding: 8px 12px;
  border-radius: 10px;
  text-decoration: none;
  color: #fff;
  font-weight: 700;
  font-size: 12px;
  display: inline-flex;
}

.edit-btn { background: #28a745; }
.delete-btn { background: #dc3545; }

.pagination {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 20px;
}

.pagination a {
  min-width: 40px;
  height: 40px;
  padding: 0 12px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #eef4ff;
  color: var(--primary);
  text-decoration: none;
  font-weight: 700;
}

.pagination a.active {
  background: linear-gradient(135deg, #2e86de, #1b5fa7);
  color: #fff;
}

.print-header { display: none; }

@media print {
  .navbar, .filter-card, .print-btn, .pdf-btn, .pagination, .action-btn, .panel-actions { display: none !important; }
  th:nth-child(10), td:nth-child(10) { display: none !important; }
  .print-header { display: block !important; text-align: center; margin-bottom: 20px; font-size: 20px; font-weight: bold; }
  body { background: #fff; }
  .page, .panel { padding: 0; box-shadow: none; border: none; }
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
}
</style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
    <div class="title">Expenses List</div>
  </div>

  <div class="nav-right">
    <div class="notification">
      <button type="button" class="notification-toggle" onclick="toggleDropdown()">&#128276;</button>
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
      <span class="eyebrow">Costing Records</span>
      <h1>Review and Filter Expense Entries</h1>
      <p>Track all costing entries with filters, print support, PDF export, and quick edit/delete actions from one cleaner list view.</p>
      <div class="hero-meta">
        <div class="hero-pill">
          <span>Current Month</span>
          <strong><?= h($currentMonth . ' ' . date('Y')) ?></strong>
        </div>
        <div class="hero-pill">
          <span>Active Filters</span>
          <strong><?= h(($filterYear !== '' || $filterMonth !== '' || $filterShop !== '') ? 'Applied' : 'None') ?></strong>
        </div>
      </div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Filtered Total</p>
      <p class="stat-value"><?= number_format($totalExpense, 2) ?></p>
      <div class="stat-note">Total expense based on the currently selected filters.</div>
    </div>

    <div class="stat-card">
      <p class="stat-label">Records Found</p>
      <p class="stat-value"><?= $totalRecords ?></p>
      <div class="stat-note">Total number of expense rows matching the current list view.</div>
    </div>

    <div class="stat-card">
      <p class="stat-label"><?= h($currentMonth) ?> Entries</p>
      <p class="stat-value"><?= $monthExpenseCount ?></p>
      <div class="stat-note">Costing entries created in the current month.</div>
    </div>
  </section>

  <section class="panel">
    <div class="print-header">
      SR COMMUNICATION<br>
      Faguardiar, Bagatipara, Natore.
    </div>

    <div class="panel-header">
      <div>
        <h2>Expense Directory</h2>
        <p class="panel-subtitle">Filter by year, month, or shop name and export the exact expense list you need.</p>
      </div>

      <div class="panel-actions">
        <a href="add_costing.php" class="btn-secondary">Add Costing</a>
        <button type="button" class="print-btn" onclick="window.print()">Print</button>
        <button type="button" class="pdf-btn" id="generatePdf">Generate PDF</button>
      </div>
    </div>

    <div class="filter-card">
      <form class="filter-form" method="GET">
        <div class="field">
          <label for="year">Year</label>
          <input id="year" type="number" name="year" value="<?= h($filterYear) ?>">
        </div>

        <div class="field">
          <label for="month">Month</label>
          <input id="month" type="number" name="month" min="1" max="12" value="<?= h($filterMonth) ?>">
        </div>

        <div class="field">
          <label for="shop">Shop Name</label>
          <input id="shop" type="text" name="shop" value="<?= h($filterShop) ?>">
        </div>

        <div class="field">
          <button type="submit" class="btn-primary">Apply Filter</button>
        </div>
      </form>
    </div>

    <p class="summary-line">Total Expense: <?= number_format($totalExpense, 2) ?> BDT</p>

    <div class="table-shell">
      <table id="expenseTable">
        <thead>
          <tr>
            <th>ID</th>
            <th>Product Name</th>
            <th>Quantity</th>
            <th>Price</th>
            <th>Total Amount</th>
            <th>Shop Name</th>
            <th>Company Name</th>
            <th>Date</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($expenses && $expenses->num_rows > 0): ?>
            <?php while ($row = $expenses->fetch_assoc()): ?>
              <tr>
                <td><?= (int) $row['expense_id'] ?></td>
                <td><?= h($row['product_name']) ?></td>
                <td><?= (int) $row['quantity'] ?></td>
                <td><?= number_format((float) $row['price'], 2) ?></td>
                <td><?= number_format((float) $row['price'] * (int) $row['quantity'], 2) ?></td>
                <td><?= h($row['shop_name']) ?></td>
                <td><?= h($row['company_name'] ?? '') ?></td>
                <td><?= h($row['expense_date']) ?></td>
                <td>
                  <span class="status-badge <?= strcasecmp((string) $row['status'], 'Paid') === 0 ? 'status-paid' : 'status-pending' ?>">
                    <?= h($row['status']) ?>
                  </span>
                </td>
                <td>
                  <a class="action-btn edit-btn" href="edit_costing.php?id=<?= (int) $row['expense_id'] ?>">Edit</a>
                  <a class="action-btn delete-btn" href="delete_costing.php?id=<?= (int) $row['expense_id'] ?>" onclick="return confirm('Are you sure?');">Delete</a>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="10">No expense records found.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="pagination">
      <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a class="<?= $i === $page ? 'active' : '' ?>" href="?page=<?= $i ?>&year=<?= urlencode($filterYear) ?>&month=<?= urlencode($filterMonth) ?>&shop=<?= urlencode($filterShop) ?>">
          <?= $i ?>
        </a>
      <?php endfor; ?>
    </div>
  </section>
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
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

document.getElementById('generatePdf').addEventListener('click', function() {
  const { jsPDF } = window.jspdf;
  const doc = new jsPDF();
  doc.setFontSize(18);
  doc.text("SR COMMUNICATION - Expenses", 14, 22);

  doc.autoTable({
    html: '#expenseTable',
    startY: 30,
    theme: 'grid',
    headStyles: { fillColor: [27, 95, 167] },
    styles: { fontSize: 9 },
    columnStyles: { 9: { cellWidth: 32 } }
  });

  doc.save('Expenses.pdf');
});
</script>

</body>
</html>
