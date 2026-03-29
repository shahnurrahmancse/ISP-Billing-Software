<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = $_SESSION['admin_id'];

if (!isset($_GET['id'])) {
    die("Invalid Request");
}

$userId = (int) $_GET['id'];

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();

$success = '';
$error = '';

$sql = "SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $adminId);
$stmt->execute();
$adminResult = $stmt->get_result();
$admin = $adminResult->fetch_assoc();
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

$userSql = "SELECT fullname FROM users WHERE userid = ?";
$stmtUser = $conn->prepare($userSql);
$stmtUser->bind_param("i", $userId);
$stmtUser->execute();
$userResult = $stmtUser->get_result();
$user = $userResult->fetch_assoc();
$stmtUser->close();

if (!$user) {
    die("User not found");
}

$paySql = "
    SELECT payment_id, payment_month, payment_year, amount, payment_date
    FROM payments
    WHERE user_id = ?
    ORDER BY payment_year DESC, payment_month DESC
";
$stmtPayments = $conn->prepare($paySql);
$stmtPayments->bind_param("i", $userId);
$stmtPayments->execute();
$paymentData = $stmtPayments->get_result();

$payments = [];
while ($row = $paymentData->fetch_assoc()) {
    $payments[] = $row;
}
$stmtPayments->close();

if (isset($_POST['update_payment'])) {
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    $month = trim((string) ($_POST['payment_month'] ?? ''));
    $year = trim((string) ($_POST['payment_year'] ?? ''));
    $amount = (float) ($_POST['amount'] ?? 0);
    $paymentDate = trim((string) ($_POST['payment_date'] ?? ''));

    $updateSql = "
        UPDATE payments
        SET payment_month = ?, payment_year = ?, amount = ?, payment_date = ?
        WHERE payment_id = ? AND user_id = ?
    ";
    $stmtUpdate = $conn->prepare($updateSql);
    $stmtUpdate->bind_param("ssdsii", $month, $year, $amount, $paymentDate, $paymentId, $userId);

    if ($stmtUpdate->execute()) {
        $success = "Payment updated successfully!";

        $payments = [];
        $stmtRefresh = $conn->prepare($paySql);
        $stmtRefresh->bind_param("i", $userId);
        $stmtRefresh->execute();
        $refreshResult = $stmtRefresh->get_result();
        while ($row = $refreshResult->fetch_assoc()) {
            $payments[] = $row;
        }
        $stmtRefresh->close();
    } else {
        $error = "Update failed!";
    }

    $stmtUpdate->close();
}

if (isset($_POST['delete_payment'])) {
    $paymentId = (int) ($_POST['payment_id'] ?? 0);

    if ($paymentId <= 0) {
        $error = "Please select a payment record to delete.";
    } else {
        $deleteSql = "DELETE FROM payments WHERE payment_id = ? AND user_id = ?";
        $stmtDelete = $conn->prepare($deleteSql);
        $stmtDelete->bind_param("ii", $paymentId, $userId);

        if ($stmtDelete->execute() && $stmtDelete->affected_rows > 0) {
            $success = "Selected payment record deleted successfully!";

            $payments = [];
            $stmtRefresh = $conn->prepare($paySql);
            $stmtRefresh->bind_param("i", $userId);
            $stmtRefresh->execute();
            $refreshResult = $stmtRefresh->get_result();
            while ($row = $refreshResult->fetch_assoc()) {
                $payments[] = $row;
            }
            $stmtRefresh->close();
        } else {
            $error = "Delete failed!";
        }

        $stmtDelete->close();
    }
}

$years = array_unique(array_column($payments, 'payment_year'));
rsort($years);
$months = ["January","February","March","April","May","June","July","August","September","October","November","December"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Edit Payment</title>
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
  font-family: 'Segoe UI', sans-serif;
  margin: 0;
  color: #172133;
  background:
    radial-gradient(circle at top left, rgba(22, 59, 101, 0.16), transparent 26%),
    linear-gradient(180deg, #f7faff 0%, #edf3ff 100%);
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
.navbar .title { font-size: 22px; font-weight: 700; letter-spacing: 0.3px; }
.nav-right { display: flex; align-items: center; gap: 18px; }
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
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 999px;
}
.dropdown {
  position: absolute;
  top: 68px;
  right: 120px;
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
.drawer-label {
  white-space: nowrap;
}
.page-shell {
  max-width: 1180px;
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
.layout-grid {
  display: grid;
  grid-template-columns: 1.02fr 1.48fr;
  gap: 22px;
}
.panel {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 22px;
  box-shadow: var(--shadow);
  padding: 22px;
}
.panel h2 {
  margin: 0 0 8px;
  font-size: 24px;
  color: #173154;
}
.panel-note {
  margin: 0 0 18px;
  color: var(--muted);
  line-height: 1.6;
}
.message {
  padding: 12px 14px;
  border-radius: 14px;
  margin-bottom: 14px;
  font-size: 14px;
  font-weight: 600;
}
.message.success {
  background: rgba(34, 197, 94, 0.12);
  color: #15803d;
  border: 1px solid rgba(34, 197, 94, 0.18);
}
.message.error {
  background: rgba(239, 68, 68, 0.12);
  color: #b91c1c;
  border: 1px solid rgba(239, 68, 68, 0.18);
}
.info-list {
  display: grid;
  gap: 12px;
}
.info-card {
  border: 1px solid rgba(22, 59, 101, 0.10);
  border-radius: 16px;
  padding: 14px 15px;
  background: rgba(248, 251, 255, 0.88);
}
.info-card span {
  display: block;
  font-size: 12px;
  color: var(--muted);
  margin-bottom: 4px;
}
.info-card strong {
  color: #173154;
  font-size: 15px;
}
.record-preview {
  margin-top: 18px;
  border-top: 1px solid rgba(22, 59, 101, 0.10);
  padding-top: 18px;
}
.record-preview h3 {
  margin: 0 0 12px;
  font-size: 17px;
  color: #173154;
}
.preview-list {
  display: grid;
  gap: 10px;
}
.preview-item {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 14px;
  border-radius: 14px;
  background: rgba(22, 59, 101, 0.05);
  color: #334155;
  font-size: 14px;
}
.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
.field {
  display: flex;
  flex-direction: column;
}
label {
  font-size: 13px;
  font-weight: 700;
  color: #173154;
  margin-bottom: 8px;
}
input,
select {
  width: 100%;
  box-sizing: border-box;
  padding: 12px 13px;
  border: 1px solid #d7e1ee;
  border-radius: 14px;
  font: inherit;
  color: #172133;
  background: #fff;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
input:focus,
select:focus {
  outline: none;
  border-color: rgba(30, 88, 144, 0.55);
  box-shadow: 0 0 0 4px rgba(30, 88, 144, 0.12);
}
.form-actions {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 8px;
}
.btn-primary,
.btn-secondary,
.btn-danger {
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
.btn-danger {
  background: linear-gradient(135deg, #ef4444, #c62828);
  color: #fff;
  box-shadow: 0 10px 18px rgba(239, 68, 68, 0.18);
}
@media (max-width: 980px) {
  .layout-grid { grid-template-columns: 1fr; }
}
@media (max-width: 700px) {
  .form-grid { grid-template-columns: 1fr; }
  .dropdown { right: 18px; width: calc(100% - 36px); }
  .navbar { padding: 14px 18px; }
  .page-shell { padding: 18px 14px 28px; }
}
</style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">Edit Payment</div>
  </div>
  <div class="nav-right">
    <div class="notification" onclick="toggleDropdown()">
      <span class="icon">&#128276;</span>
      <?php if ($pendingCount > 0): ?>
        <span class="badge"><?= $pendingCount ?></span>
      <?php endif; ?>
      <div class="dropdown" id="notifDropdown">
        <?php if ($pendingCount > 0): ?>
          <?php while ($n = $notifResult->fetch_assoc()): ?>
            <a><?= htmlspecialchars($n['fullname']) ?> - <?= htmlspecialchars($n['payment_month']) ?> <?= htmlspecialchars($n['payment_year']) ?></a>
          <?php endwhile; ?>
        <?php else: ?>
          <a>No pending payment notification.</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="profile"><span style="opacity:.85;">Admin</span> <strong><?= htmlspecialchars($admin['admin_name']) ?></strong></div>
  </div>
</div>

<div class="page-shell">
  <div class="hero-card">
    <span class="eyebrow">Payment Editor</span>
    <h1>Update saved payment records for <?= htmlspecialchars($user['fullname']) ?> in one clean edit flow.</h1>
    <p>Select a year, load an existing payment record, then adjust month, year, amount or payment date without leaving the page.</p>
    <div class="hero-meta">
      <div class="hero-pill">
        <span>User</span>
        <strong><?= htmlspecialchars($user['fullname']) ?></strong>
      </div>
      <div class="hero-pill">
        <span>Total Records</span>
        <strong><?= count($payments) ?> payments</strong>
      </div>
      <div class="hero-pill">
        <span>Pending Alerts</span>
        <strong><?= (int) $pendingCount ?> requests</strong>
      </div>
      <div class="hero-pill">
        <span>Edited By</span>
        <strong><?= htmlspecialchars($admin['admin_name']) ?></strong>
      </div>
    </div>
  </div>

  <div class="layout-grid">
    <div class="panel">
      <h2>Record Overview</h2>
      <p class="panel-note">Pick a year first, then choose the payment entry you want to update. The form will auto-fill the saved values for faster editing.</p>

      <div class="info-list">
        <div class="info-card">
          <span>Customer Name</span>
          <strong><?= htmlspecialchars($user['fullname']) ?></strong>
        </div>
        <div class="info-card">
          <span>User ID</span>
          <strong><?= (int) $userId ?></strong>
        </div>
        <div class="info-card">
          <span>Available Years</span>
          <strong><?= count($years) ?> years</strong>
        </div>
      </div>

      <div class="record-preview">
        <h3>Recent Saved Payments</h3>
        <div class="preview-list">
          <?php foreach (array_slice($payments, 0, 4) as $payment): ?>
            <div class="preview-item">
              <span><?= htmlspecialchars($payment['payment_month']) ?> <?= htmlspecialchars($payment['payment_year']) ?></span>
              <strong><?= number_format((float) $payment['amount'], 2) ?> Tk</strong>
            </div>
          <?php endforeach; ?>
          <?php if (empty($payments)): ?>
            <div class="preview-item">
              <span>No saved payment record found.</span>
              <strong>-</strong>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="panel">
      <h2>Edit Payment For <?= htmlspecialchars($user['fullname']) ?></h2>
      <p class="panel-note">Load a payment record from the selectors below, then save the updated values.</p>

      <?php if ($success !== ''): ?>
        <div class="message success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST">
        <div class="form-grid">
          <div class="field">
            <label for="filterYear">Select Payment Year</label>
            <select id="filterYear" required onchange="filterPayments()">
              <option value="">Select Year</option>
              <?php foreach ($years as $year): ?>
                <option value="<?= htmlspecialchars($year) ?>"><?= htmlspecialchars($year) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="payment_id">Select Payment Record</label>
            <select name="payment_id" id="payment_id" required onchange="autoFill()">
              <option value="">Select Year First</option>
            </select>
          </div>

          <div class="field">
            <label for="payment_month">Payment Month</label>
            <select name="payment_month" id="payment_month" required>
              <?php foreach ($months as $month): ?>
                <option value="<?= htmlspecialchars($month) ?>"><?= htmlspecialchars($month) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="payment_year">Payment Year</label>
            <select name="payment_year" id="payment_year" required>
              <?php foreach ($years as $year): ?>
                <option value="<?= htmlspecialchars($year) ?>"><?= htmlspecialchars($year) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="payment_date">Payment Date</label>
            <input type="date" name="payment_date" id="payment_date" required>
          </div>

          <div class="field">
            <label for="amount">Amount</label>
            <input type="number" name="amount" id="amount" step="0.01" required>
          </div>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn-primary" name="update_payment">Update Payment</button>
          <button type="submit" class="btn-danger" name="delete_payment" onclick="return confirmDeletePayment()">Delete This Month Bill</button>
          <a href="view_payment.php?id=<?= (int) $userId ?>" class="btn-secondary">Back To Payments</a>
        </div>
      </form>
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

const allPayments = <?= json_encode($payments) ?>;
const paymentMonthField = document.getElementById("payment_month");
const paymentYearField = document.getElementById("payment_year");
const amountField = document.getElementById("amount");
const paymentDateField = document.getElementById("payment_date");

function filterPayments() {
  const year = document.getElementById("filterYear").value;
  const select = document.getElementById("payment_id");
  select.innerHTML = "<option value=''>Select Payment Record</option>";

  allPayments.forEach(function (payment) {
    if (payment.payment_year == year) {
      const option = document.createElement("option");
      option.value = payment.payment_id;
      option.text = payment.payment_month + " (" + payment.amount + " Tk)";
      option.dataset.month = payment.payment_month;
      option.dataset.year = payment.payment_year;
      option.dataset.amount = payment.amount;
      option.dataset.date = payment.payment_date;
      select.appendChild(option);
    }
  });
}

function autoFill() {
  const option = document.getElementById("payment_id").selectedOptions[0];
  if (!option || !option.dataset.month) {
    return;
  }

  paymentMonthField.value = option.dataset.month;
  paymentYearField.value = option.dataset.year;
  amountField.value = option.dataset.amount;
  paymentDateField.value = option.dataset.date;
}

function confirmDeletePayment() {
  const option = document.getElementById("payment_id").selectedOptions[0];
  if (!option || !option.value) {
    alert("Please select a payment record first.");
    return false;
  }

  return confirm("Are you sure you want to delete the bill for " + option.dataset.month + " " + option.dataset.year + "?");
}
</script>
</body>
</html>
