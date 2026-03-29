<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = (int) $_SESSION['admin_id'];

if (!isset($_GET['id'])) {
    header("Location: view_user.php");
    exit();
}

$userid = (int) $_GET['id'];

$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$adminStmt = $conn->prepare("SELECT admin_name, email FROM admins WHERE admin_id = ?");
$adminStmt->bind_param("i", $adminId);
$adminStmt->execute();
$admin = $adminStmt->get_result()->fetch_assoc();
$adminStmt->close();

$notifSql = "
  SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
  FROM payments p
  JOIN users u ON p.user_id = u.userid
  WHERE p.admin_status = 'Pending'
  ORDER BY p.payment_date DESC
";
$notifResult = $conn->query($notifSql);
$pendingCount = $notifResult ? $notifResult->num_rows : 0;

$stmtUser = $conn->prepare("SELECT fullname, username FROM users WHERE userid = ?");
$stmtUser->bind_param("i", $userid);
$stmtUser->execute();
$resultUser = $stmtUser->get_result();

if ($resultUser->num_rows === 0) {
    echo "User not found!";
    exit();
}

$user = $resultUser->fetch_assoc();
$stmtUser->close();

$selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : (int) date("Y");

$months = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December"
];

$stmtPayments = $conn->prepare("
    SELECT payment_month, payment_date, amount, admin_status
    FROM payments
    WHERE user_id = ? AND payment_year = ?
    ORDER BY STR_TO_DATE(payment_date, '%Y-%m-%d') ASC
");
$stmtPayments->bind_param("ii", $userid, $selectedYear);
$stmtPayments->execute();
$resultPayments = $stmtPayments->get_result();

$payments = [];
$paidMonths = 0;
$totalAmount = 0;
$approvedCount = 0;
$pendingPaymentCount = 0;

while ($row = $resultPayments->fetch_assoc()) {
    $payments[$row['payment_month']] = $row;
    $paidMonths++;
    $totalAmount += (float) $row['amount'];

    $status = strtolower((string) $row['admin_status']);
    if (in_array($status, ['approved', 'paid'], true)) {
        $approvedCount++;
    } elseif ($status === 'pending') {
        $pendingPaymentCount++;
    }
}
$stmtPayments->close();

$missingMonths = max(count($months) - $paidMonths, 0);
$completionRate = count($months) > 0 ? round(($paidMonths / count($months)) * 100) : 0;
$availableYears = range((int) date("Y"), 2020);

$conn->close();

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payment History - <?= h($user['username']) ?></title>
<style>
:root {
  --primary: #163b65;
  --primary-deep: #0e2b4a;
  --surface: rgba(255,255,255,0.97);
  --border: rgba(22, 59, 101, 0.10);
  --shadow: 0 18px 42px rgba(15, 23, 42, 0.10);
  --muted: #64748b;
}
body {
  font-family: "Segoe UI", Arial, sans-serif;
  background:
    radial-gradient(circle at top left, rgba(22, 59, 101, 0.16), transparent 26%),
    linear-gradient(180deg, #f7faff 0%, #edf3ff 100%);
  margin: 0;
  color: #172133;
}
.navbar {
  color: white;
  padding: 16px 28px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  background: linear-gradient(135deg, var(--primary-deep), var(--primary));
  box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
  position: relative;
}
.nav-left,
.nav-right {
  display: flex;
  align-items: center;
  gap: 14px;
}
.title {
  font-size: 22px;
  font-weight: 700;
  letter-spacing: 0.3px;
}
.drawer-btn {
  width: 42px;
  height: 42px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: rgba(255,255,255,0.14);
  font-size: 24px;
  cursor: pointer;
}
.notification {
  position: relative;
  width: 42px;
  height: 42px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: rgba(255,255,255,0.14);
  cursor: pointer;
}
.notification .icon { font-size: 20px; }
.notification .badge {
  position: absolute;
  top: -4px;
  right: -2px;
  background: #ef4444;
  color: white;
  font-size: 12px;
  padding: 2px 6px;
  border-radius: 999px;
  font-weight: 700;
}
.dropdown {
  position: absolute;
  top: 68px;
  right: 128px;
  background: #fff;
  color: #0f172a;
  width: 300px;
  max-height: 320px;
  overflow-y: auto;
  border-radius: 16px;
  box-shadow: var(--shadow);
  display: none;
  z-index: 100;
  border: 1px solid rgba(22, 59, 101, 0.10);
}
.dropdown.show { display: block; }
.dropdown a {
  display: block;
  padding: 12px 14px;
  color: #334155;
  text-decoration: none;
  border-bottom: 1px solid rgba(22, 59, 101, 0.08);
}
.dropdown a:last-child { border-bottom: none; }
.profile {
  font-weight: 700;
  display: flex;
  align-items: center;
  gap: 8px;
}
.btn-logout {
  padding: 10px 16px;
  background-color: #dc3545;
  border: none;
  color: white;
  border-radius: 999px;
  cursor: pointer;
  font-size: 14px;
  font-weight: 700;
}
.app-drawer {
  height: 100%;
  width: 0;
  position: fixed;
  top: 0;
  left: 0;
  background: linear-gradient(180deg, #27415f 0%, #1f334c 100%);
  padding-top: 60px;
  transition: 0.3s;
  overflow-x: hidden;
  z-index: 200;
  box-shadow: 18px 0 36px rgba(15, 23, 42, 0.22);
}
.app-drawer a {
  padding: 14px 22px;
  text-decoration: none;
  display: flex;
  align-items: center;
  gap: 12px;
  color: white;
  font-size: 16px;
  border-bottom: 1px solid rgba(255,255,255,0.08);
  transition: background-color 0.2s ease, padding-left 0.2s ease;
}
.app-drawer a:hover,
.app-drawer a.active {
  background: rgba(255,255,255,0.10);
  padding-left: 28px;
}
.drawer-close {
  position: absolute;
  top: 10px;
  right: 16px;
  width: 38px;
  height: 38px;
  border: none;
  border-radius: 50%;
  background: rgba(255,255,255,0.10);
  color: white;
  font-size: 28px;
  cursor: pointer;
}
.drawer-icon {
  width: 20px;
  text-align: center;
  flex: 0 0 20px;
}
.drawer-label { white-space: nowrap; }
.page-shell {
  max-width: 1280px;
  margin: 0 auto;
  padding: 24px 18px 36px;
}
.hero-card {
  background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
  color: #fff;
  border-radius: 24px;
  padding: 26px 28px;
  box-shadow: var(--shadow);
  margin-bottom: 22px;
}
.eyebrow {
  display: inline-block;
  padding: 7px 12px;
  border-radius: 999px;
  background: rgba(255,255,255,0.14);
  font-size: 13px;
  margin-bottom: 12px;
}
.hero-card h1 { margin: 0 0 10px; font-size: 30px; }
.hero-card p { margin: 0; line-height: 1.7; color: rgba(255,255,255,0.86); }
.hero-meta {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 12px;
  margin-top: 18px;
}
.hero-pill {
  background: rgba(255,255,255,0.14);
  border-radius: 14px;
  padding: 12px 14px;
}
.hero-pill span {
  display: block;
  font-size: 12px;
  opacity: 0.78;
  margin-bottom: 4px;
}
.hero-pill strong { font-size: 15px; }
.content-grid {
  display: grid;
  grid-template-columns: 320px minmax(0, 1fr);
  gap: 22px;
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  border-radius: 22px;
  padding: 22px;
}
.card h2 {
  margin: 0 0 8px;
  font-size: 24px;
  color: #173154;
}
.card-note {
  margin: 0 0 18px;
  color: var(--muted);
  line-height: 1.6;
}
.filter-form {
  display: grid;
  gap: 14px;
}
label {
  display: block;
  font-size: 13px;
  font-weight: 700;
  color: #173154;
  margin-bottom: 8px;
}
select {
  width: 100%;
  box-sizing: border-box;
  padding: 12px 13px;
  border: 1px solid #d7e1ee;
  border-radius: 14px;
  font: inherit;
  background: #fff;
}
.quick-stats {
  display: grid;
  gap: 12px;
  margin-top: 18px;
}
.stat-box {
  border: 1px solid rgba(22, 59, 101, 0.10);
  border-radius: 16px;
  padding: 14px 15px;
  background: rgba(248, 251, 255, 0.88);
}
.stat-box span {
  display: block;
  font-size: 12px;
  color: var(--muted);
  margin-bottom: 4px;
}
.stat-box strong {
  color: #173154;
  font-size: 15px;
}
.table-tools {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 18px;
}
.status-chip {
  padding: 8px 12px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
}
.status-chip.good {
  background: rgba(34, 197, 94, 0.12);
  color: #15803d;
}
.status-chip.warn {
  background: rgba(245, 158, 11, 0.14);
  color: #b45309;
}
.table-wrap {
  overflow-x: auto;
  border-radius: 18px;
  border: 1px solid rgba(22, 59, 101, 0.10);
}
table {
  width: 100%;
  border-collapse: collapse;
  min-width: 860px;
}
th, td {
  padding: 14px 15px;
  text-align: left;
  border-bottom: 1px solid rgba(22, 59, 101, 0.08);
}
th {
  background: rgba(22, 59, 101, 0.05);
  color: #163b65;
  font-size: 13px;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}
td {
  color: #334155;
  font-size: 14px;
}
tbody tr:hover {
  background: rgba(22, 59, 101, 0.025);
}
.status-approved,
.status-pending,
.status-rejected {
  font-weight: 700;
}
.btn-table {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 8px 12px;
  border-radius: 10px;
  text-decoration: none;
  font-size: 13px;
  font-weight: 700;
  background: rgba(22, 59, 101, 0.08);
  color: #163b65;
  border: 1px solid rgba(22, 59, 101, 0.14);
}
.status-approved { color: #15803d; }
.status-pending { color: #b45309; }
.status-rejected { color: #b91c1c; }
.no-payment {
  color: #64748b;
  font-style: italic;
}
.actions-row {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 18px;
}
.btn-primary,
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
.btn-primary {
  background: linear-gradient(135deg, #2e86de, #1b5fa7);
  color: #fff;
  box-shadow: 0 10px 18px rgba(46, 134, 222, 0.20);
}
.btn-secondary {
  background: rgba(22, 59, 101, 0.08);
  color: #163b65;
  border: 1px solid rgba(22, 59, 101, 0.14);
}
@media (max-width: 980px) {
  .content-grid {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 700px) {
  .dropdown {
    right: 18px;
    width: calc(100% - 36px);
  }
  .navbar {
    padding: 14px 18px;
  }
  .page-shell {
    padding: 18px 14px 28px;
  }
}
</style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">Payment History</div>
  </div>
  <div class="nav-right">
    <div class="notification" onclick="toggleDropdown()">
      <span class="icon">&#128276;</span>
      <?php if ($pendingCount > 0): ?>
        <span class="badge"><?= $pendingCount ?></span>
      <?php endif; ?>
      <div class="dropdown" id="notifDropdown">
        <?php if ($pendingCount > 0): ?>
          <?php while ($row = $notifResult->fetch_assoc()): ?>
            <a href="payment_action.php"><?= h($row['fullname']) ?> - <?= h($row['payment_month']) ?> <?= h($row['payment_year']) ?></a>
          <?php endwhile; ?>
        <?php else: ?>
          <a>No new notifications</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="profile"><span style="opacity:.85;">Admin</span> <strong><?= h($admin['admin_name']) ?></strong></div>
    <form action="admin_logout.php" method="POST">
      <button type="submit" class="btn-logout">Logout</button>
    </form>
  </div>
</div>

<div class="page-shell">
  <div class="hero-card">
    <span class="eyebrow">Yearly Payment Ledger</span>
    <h1>Track <?= h($user['fullname']) ?>'s monthly payment status for <?= h((string) $selectedYear) ?> in one polished view.</h1>
    <p>Review paid months, missing months, approval status and total collection, then print the invoice directly when needed.</p>
    <div class="hero-meta">
      <div class="hero-pill">
        <span>User</span>
        <strong><?= h($user['fullname']) ?></strong>
      </div>
      <div class="hero-pill">
        <span>Username</span>
        <strong><?= h($user['username']) ?></strong>
      </div>
      <div class="hero-pill">
        <span>Paid Months</span>
        <strong><?= $paidMonths ?>/12</strong>
      </div>
      <div class="hero-pill">
        <span>Total Amount</span>
        <strong><?= number_format($totalAmount, 2) ?> Tk</strong>
      </div>
    </div>
  </div>

  <div class="content-grid">
    <div class="card">
      <h2>Year Filter</h2>
      <p class="card-note">Switch the year to review the full month-by-month payment timeline for this user.</p>

      <form method="GET" class="filter-form">
        <input type="hidden" name="id" value="<?= $userid ?>">
        <div>
          <label for="year">Select Year</label>
          <select name="year" id="year" onchange="this.form.submit()">
            <?php foreach ($availableYears as $year): ?>
              <option value="<?= $year ?>" <?= $year === $selectedYear ? 'selected' : '' ?>><?= $year ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>

      <div class="quick-stats">
        <div class="stat-box">
          <span>Completion Rate</span>
          <strong><?= $completionRate ?>%</strong>
        </div>
        <div class="stat-box">
          <span>Approved Months</span>
          <strong><?= $approvedCount ?> months</strong>
        </div>
        <div class="stat-box">
          <span>Pending Months</span>
          <strong><?= $pendingPaymentCount ?> months</strong>
        </div>
        <div class="stat-box">
          <span>Missing Months</span>
          <strong><?= $missingMonths ?> months</strong>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Monthly Payment Table</h2>
      <p class="card-note">Each month is listed whether it has a payment record or not, so missing months are easy to spot.</p>

      <div class="table-tools">
        <div class="status-chip <?= $missingMonths === 0 ? 'good' : 'warn' ?>">
          <?= $missingMonths === 0 ? 'All months recorded' : $missingMonths . ' month(s) still missing' ?>
        </div>
        <div style="color: var(--muted); font-size: 14px;">Viewing ledger for <?= h((string) $selectedYear) ?></div>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Month</th>
              <th>Payment Date</th>
              <th>Amount</th>
              <th>Status</th>
              <th>PDF</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($months as $month): ?>
              <tr>
                <td><?= h($month) ?></td>
                <?php if (isset($payments[$month])): ?>
                  <?php
                  $pay = $payments[$month];
                  $statusClass = strtolower($pay['admin_status']) === 'approved'
                      ? 'status-approved'
                      : (strtolower($pay['admin_status']) === 'pending' ? 'status-pending' : 'status-rejected');
                  ?>
                  <td><?= h($pay['payment_date']) ?></td>
                  <td><?= number_format((float) $pay['amount'], 2) ?> Tk</td>
                  <td class="<?= $statusClass ?>"><?= h($pay['admin_status']) ?></td>
                  <td>
                    <a class="btn-table" href="invoice.php?id=<?= $userid ?>&year=<?= $selectedYear ?>&month=<?= urlencode($month) ?>" target="_blank">Single PDF</a>
                  </td>
                <?php else: ?>
                  <td colspan="3" class="no-payment">No payment recorded</td>
                  <td class="no-payment">-</td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="actions-row">
        <a class="btn-primary" href="invoice.php?id=<?= $userid ?>&year=<?= $selectedYear ?>" target="_blank">Print Invoice (PDF)</a>
        <a class="btn-secondary" href="edit_payment.php?id=<?= $userid ?>">Edit Payment</a>
        <a class="btn-secondary" href="view_user.php">Back To Users</a>
      </div>
    </div>
  </div>
</div>

<script>
function openDrawer() {
  document.getElementById("appDrawer").style.width = "250px";
}

function closeDrawer() {
  document.getElementById("appDrawer").style.width = "0";
}

function toggleDropdown() {
  document.getElementById("notifDropdown").classList.toggle("show");
}

window.onclick = function (event) {
  if (!event.target.closest('.notification')) {
    const dropdown = document.getElementById('notifDropdown');
    if (dropdown && dropdown.classList.contains('show')) {
      dropdown.classList.remove('show');
    }
  }
};
</script>
</body>
</html>
