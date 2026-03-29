<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = (int) $_SESSION['admin_id'];

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();

$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$adminResult = $stmtAdmin->get_result();
$admin = $adminResult->fetch_assoc();
$stmtAdmin->close();

function addNotification(mysqli $conn, int $userId, string $message): void
{
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, status, created_at) VALUES (?, ?, 'unread', NOW())");
    $stmt->bind_param("is", $userId, $message);
    $stmt->execute();
    $stmt->close();
}

function normalizePaymentMethod(?string $method): string
{
    $method = trim((string) $method);

    if ($method === '' || strtolower($method) === 'unknown') {
        return '-';
    }

    if ($method === '0') {
        return 'Hand Cash';
    }

    return $method;
}

function buildPaymentPeriodLabel(?string $month, ?string $year): string
{
    $month = trim((string) $month);
    $year = trim((string) $year);

    if ($month !== '' && $year !== '') {
        return $month . ' ' . $year;
    }

    if ($month !== '') {
        return $month;
    }

    if ($year !== '') {
        return $year;
    }

    return '';
}

function buildPaymentNotificationMessage(int $paymentId, string $period, string $actionText): string
{
    if ($period !== '') {
        return "Your $period bill request (#$paymentId) has been $actionText.";
    }

    return "Your payment request #$paymentId has been $actionText.";
}

function backfillLegacyPaymentNotifications(mysqli $conn): void
{
    $sql = "SELECT user_id, message
            FROM notifications
            WHERE message LIKE 'Your payment request #% has been accepted.'
               OR message LIKE 'Your payment request #% has been rejected.'";
    $result = $conn->query($sql);

    if (!$result) {
        return;
    }

    $paymentStmt = $conn->prepare("SELECT payment_month, payment_year FROM payments WHERE payment_id = ? LIMIT 1");
    $updateStmt = $conn->prepare("UPDATE notifications SET message = ? WHERE user_id = ? AND message = ?");

    while ($row = $result->fetch_assoc()) {
        if (!preg_match('/#(\d+)/', (string) $row['message'], $matches)) {
            continue;
        }

        $paymentId = (int) $matches[1];
        $paymentStmt->bind_param("i", $paymentId);
        $paymentStmt->execute();
        $paymentResult = $paymentStmt->get_result();
        $payment = $paymentResult ? $paymentResult->fetch_assoc() : null;

        if (!$payment) {
            continue;
        }

        $period = buildPaymentPeriodLabel($payment['payment_month'] ?? '', $payment['payment_year'] ?? '');
        if ($period === '') {
            continue;
        }

        $actionText = strpos((string) $row['message'], 'accepted.') !== false ? 'accepted' : 'rejected';
        $newMessage = buildPaymentNotificationMessage($paymentId, $period, $actionText);

        $updateStmt->bind_param("sis", $newMessage, $row['user_id'], $row['message']);
        $updateStmt->execute();
    }

    $paymentStmt->close();
    $updateStmt->close();
}

backfillLegacyPaymentNotifications($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['payment_id'])) {
    $paymentId = (int) $_POST['payment_id'];
    $action = trim((string) $_POST['action']);

    $stmtUser = $conn->prepare("SELECT user_id, payment_month, payment_year FROM payments WHERE payment_id = ?");
    $stmtUser->bind_param("i", $paymentId);
    $stmtUser->execute();
    $resultUser = $stmtUser->get_result();

    if ($resultUser->num_rows === 0) {
        header("Location: payment_action.php");
        exit();
    }

    $userData = $resultUser->fetch_assoc();
    $userId = (int) $userData['user_id'];
    $paymentPeriod = buildPaymentPeriodLabel($userData['payment_month'] ?? '', $userData['payment_year'] ?? '');
    $stmtUser->close();

    if ($action === 'accept') {
        $stmt = $conn->prepare("UPDATE payments SET admin_status = 'Paid' WHERE payment_id = ?");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        $stmt->close();
        addNotification($conn, $userId, buildPaymentNotificationMessage($paymentId, $paymentPeriod, 'accepted'));
    } elseif ($action === 'reject') {
        $stmt = $conn->prepare("UPDATE payments SET admin_status = 'Rejected' WHERE payment_id = ?");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        $stmt->close();
        addNotification($conn, $userId, buildPaymentNotificationMessage($paymentId, $paymentPeriod, 'rejected'));
    } elseif ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM payments WHERE payment_id = ?");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        $stmt->close();
        addNotification($conn, $userId, buildPaymentNotificationMessage($paymentId, $paymentPeriod, 'deleted by admin'));
    }

    header("Location: payment_action.php");
    exit();
}

$sql = "
    SELECT p.payment_id, p.payment_month, p.payment_year, p.amount, p.payment_method, p.transaction_id,
           p.payment_note, p.admin_status, p.payment_date, u.fullname
    FROM payments p
    JOIN users u ON p.user_id = u.userid
    WHERE p.admin_status = 'Pending'
    ORDER BY p.payment_date DESC
";
$result = $conn->query($sql);

$pendingPayments = [];
$totalPendingAmount = 0;
$paymentMethods = [];

while ($result && $row = $result->fetch_assoc()) {
    $pendingPayments[] = $row;
    $totalPendingAmount += (float) ($row['amount'] ?? 0);
    $method = normalizePaymentMethod($row['payment_method'] ?? 'Unknown');
    $paymentMethods[$method] = ($paymentMethods[$method] ?? 0) + 1;
}

$latestMethod = '-';
if (!empty($paymentMethods)) {
    arsort($paymentMethods);
    $latestMethod = array_key_first($paymentMethods);
}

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
<title>Pending Payment Requests</title>
<style>
:root {
  --primary: #163b65;
  --primary-deep: #0e2b4a;
  --surface: rgba(255,255,255,0.97);
  --border: rgba(22, 59, 101, 0.10);
  --shadow: 0 18px 42px rgba(15, 23, 42, 0.10);
  --muted: #64748b;
  --accept: #198754;
  --reject: #dc3545;
  --delete: #64748b;
}
body {
  font-family: 'Segoe UI', sans-serif;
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
  max-width: 1400px;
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
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
.page-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 22px;
  box-shadow: var(--shadow);
  padding: 22px;
}
.page-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  flex-wrap: wrap;
  margin-bottom: 18px;
}
.page-title {
  margin: 0;
  font-size: 28px;
  color: #173154;
}
.page-note {
  margin: 6px 0 0;
  color: var(--muted);
}
.status-chip {
  padding: 9px 14px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
  background: rgba(245, 158, 11, 0.14);
  color: #b45309;
}
.table-wrap {
  overflow-x: auto;
  border: 1px solid rgba(22, 59, 101, 0.10);
  border-radius: 18px;
}
table {
  width: 100%;
  min-width: 1080px;
  border-collapse: collapse;
  background: #fff;
}
th,
td {
  padding: 14px 15px;
  text-align: left;
  border-bottom: 1px solid rgba(22, 59, 101, 0.08);
  vertical-align: top;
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
.amount {
  font-weight: 700;
  color: #173154;
}
.status-pending {
  color: #b45309;
  font-weight: 700;
}
.action-btns {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.action-btns form {
  margin: 0;
}
.action-btns button {
  padding: 8px 12px;
  border: none;
  border-radius: 10px;
  color: white;
  cursor: pointer;
  font-size: 13px;
  font-weight: 700;
}
.btn-accept { background: var(--accept); }
.btn-reject { background: var(--reject); }
.btn-delete { background: var(--delete); }
.empty-state {
  text-align: center;
  padding: 32px 18px;
  color: var(--muted);
  font-weight: 600;
}
@media (max-width: 768px) {
  .navbar {
    padding: 14px 18px;
  }
  .page-shell {
    padding: 18px 14px 28px;
  }
  .page-title {
    font-size: 24px;
  }
}
</style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">Pending Payment Requests</div>
  </div>
  <div class="nav-right">
    <div class="profile"><span style="opacity:.85;">Admin</span> <strong><?= h($admin['admin_name']) ?></strong></div>
    <form action="admin_logout.php" method="POST">
      <button type="submit" class="btn-logout">Logout</button>
    </form>
  </div>
</div>

<div class="page-shell">
  <div class="hero-card">
    <span class="eyebrow">Payment Review Desk</span>
    <h1>Review, approve, reject or remove pending payment submissions from one streamlined admin screen.</h1>
    <p>Each request keeps the original user note, transaction reference and submitted amount visible so review can be done quickly without opening extra pages.</p>
    <div class="hero-meta">
      <div class="hero-pill">
        <span>Total Pending</span>
        <strong><?= count($pendingPayments) ?> requests</strong>
      </div>
      <div class="hero-pill">
        <span>Pending Amount</span>
        <strong><?= number_format($totalPendingAmount, 2) ?> Tk</strong>
      </div>
      <div class="hero-pill">
        <span>Top Method</span>
        <strong><?= h($latestMethod) ?></strong>
      </div>
      <div class="hero-pill">
        <span>Reviewed By</span>
        <strong><?= h($admin['admin_name']) ?></strong>
      </div>
    </div>
  </div>

  <div class="page-card">
    <div class="page-header">
      <div>
        <h2 class="page-title">Pending Request Table</h2>
        <p class="page-note">Approve when the payment is valid, reject when details are incorrect, or delete if the request should be removed entirely.</p>
      </div>
      <div class="status-chip"><?= count($pendingPayments) ?> request(s) waiting</div>
    </div>

    <?php if (!empty($pendingPayments)): ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>User</th>
              <th>Month / Year</th>
              <th>Amount</th>
              <th>Method</th>
              <th>Transaction ID</th>
              <th>Note</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingPayments as $row): ?>
              <tr>
                <td><?= h($row['fullname']) ?></td>
                <td><?= h($row['payment_month'] . ' ' . $row['payment_year']) ?></td>
                <td class="amount"><?= number_format((float) $row['amount'], 2) ?> Tk</td>
                <td><?= h(normalizePaymentMethod($row['payment_method'] ?? '')) ?></td>
                <td><?= $row['transaction_id'] !== '' ? h($row['transaction_id']) : '-' ?></td>
                <td><?= $row['payment_note'] !== '' ? h($row['payment_note']) : '-' ?></td>
                <td class="status-pending"><?= h($row['admin_status']) ?></td>
                <td>
                  <div class="action-btns">
                    <form method="POST">
                      <input type="hidden" name="payment_id" value="<?= (int) $row['payment_id'] ?>">
                      <button type="submit" name="action" value="accept" class="btn-accept">Accept</button>
                    </form>
                    <form method="POST">
                      <input type="hidden" name="payment_id" value="<?= (int) $row['payment_id'] ?>">
                      <button type="submit" name="action" value="reject" class="btn-reject">Reject</button>
                    </form>
                    <form method="POST" onsubmit="return confirm('Are you sure to delete this payment?');">
                      <input type="hidden" name="payment_id" value="<?= (int) $row['payment_id'] ?>">
                      <button type="submit" name="action" value="delete" class="btn-delete">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty-state">No pending payment requests found.</div>
    <?php endif; ?>
  </div>
</div>

<script>
function openDrawer() {
  document.getElementById('appDrawer').style.width = '250px';
}

function closeDrawer() {
  document.getElementById('appDrawer').style.width = '0';
}
</script>

</body>
</html>
