<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection Failed: " . $conn->connect_error);
}

$adminId = (int) $_SESSION['admin_id'];
$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$adminCategoryLabel = '';

$adminInfoStmt = $conn->prepare("SELECT admin_name, COALESCE(NULLIF(TRIM(admin_category), ''), 'No Category') AS admin_category FROM admins WHERE admin_id = ? LIMIT 1");
$adminInfoStmt->bind_param("i", $adminId);
$adminInfoStmt->execute();
$adminInfoResult = $adminInfoStmt->get_result();
if ($adminRow = $adminInfoResult->fetch_assoc()) {
    $adminName = $adminRow['admin_name'];
    $adminCategoryLabel = $adminRow['admin_category'];
}
$adminInfoStmt->close();

$months = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December"
];

$currentMonth = date("F");
$currentYear = (int) date("Y");
$selectedYear = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);

if (!$selectedYear) {
    $selectedYear = $currentYear;
}

if ($selectedYear < ($currentYear - 5) || $selectedYear > ($currentYear + 2)) {
    $selectedYear = $currentYear;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_payment_id'])) {
    $paymentId = filter_input(INPUT_POST, 'delete_payment_id', FILTER_VALIDATE_INT);
    $redirectYear = filter_input(INPUT_POST, 'year', FILTER_VALIDATE_INT) ?: $selectedYear;

    if ($paymentId) {
        $stmt = $conn->prepare("DELETE FROM payments WHERE payment_id = ?");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: monthly_pay.php?year=" . $redirectYear);
    exit();
}

$users = $conn->query("
    SELECT u.userid, u.username, u.fullname, COALESCE(p.package_price, 0) AS package_price
    FROM users u
    LEFT JOIN package p ON u.package_id = p.package_id
    ORDER BY u.username ASC
");

$payments = [];
$paymentStmt = $conn->prepare("
    SELECT payment_id, user_id, payment_month, payment_year, amount, payment_method, payment_date
    FROM payments
    WHERE payment_year = ?
");
$paymentStmt->bind_param("i", $selectedYear);
$paymentStmt->execute();
$paymentResult = $paymentStmt->get_result();

$totalCollection = 0;
while ($row = $paymentResult->fetch_assoc()) {
    $payments[$row['user_id']][$row['payment_month']] = $row;
    $totalCollection += (float) $row['amount'];
}
$paymentStmt->close();

$totalUsers = 0;
$fullyPaidUsers = 0;
$totalDueMonths = 0;
$monthPaymentCount = 0;

$usersForSummary = $conn->query("
    SELECT u.userid
    FROM users u
    ORDER BY u.username ASC
");

while ($usersForSummary && ($summaryUser = $usersForSummary->fetch_assoc())) {
    $totalUsers++;
    $paidMonths = 0;

    foreach ($months as $month) {
        if (isset($payments[$summaryUser['userid']][$month])) {
            $paidMonths++;
            $monthPaymentCount++;
        }
    }

    if ($paidMonths === count($months)) {
        $fullyPaidUsers++;
    }

    $totalDueMonths += max(count($months) - $paidMonths, 0);
}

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
<title>Monthly Payment</title>
<style>
body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.16), transparent 26%),
        linear-gradient(180deg, #f7faff 0%, #edf3ff 100%);
    color: #1f2937;
}

:root {
    --primary: #163b65;
    --primary-deep: #0e2b4a;
    --surface-soft: #f8fbff;
    --border-soft: rgba(22, 59, 101, 0.10);
    --text-muted: #64748b;
}

.navbar {
    color: white;
    padding: 16px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 150;
    background: linear-gradient(135deg, #0e2b4a, #163b65);
    box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
}

.nav-left,
.nav-right {
    display: flex;
    align-items: center;
    gap: 14px;
}

.title {
    font-size: 20px;
    font-weight: bold;
}

.drawer-btn {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.14);
    font-size: 24px;
    cursor: pointer;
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
    font-size: 28px;
    cursor: pointer;
    color: white;
}

.drawer-icon {
    width: 20px;
    text-align: center;
    flex: 0 0 20px;
}

.drawer-label {
    white-space: nowrap;
}

.profile-chip {
    background: rgba(255, 255, 255, 0.12);
    border-radius: 999px;
    padding: 9px 14px;
    font-size: 14px;
    white-space: nowrap;
}

.page {
    max-width: 1500px;
    margin: 24px auto;
    padding: 0 16px 24px;
}

.hero-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 20px;
}

.hero-card,
.stats-card,
.page-card {
    background: rgba(255, 255, 255, 0.97);
    border-radius: 24px;
    box-shadow: 0 18px 42px rgba(15, 23, 42, 0.08);
    border: 1px solid rgba(22, 59, 101, 0.08);
}

.hero-card {
    padding: 26px 28px;
    background: linear-gradient(135deg, rgba(22, 59, 101, 0.98), rgba(30, 88, 144, 0.92));
    color: #fff;
}

.eyebrow {
    display: inline-block;
    margin-bottom: 12px;
    padding: 7px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    font-size: 13px;
}

.hero-card h1 {
    margin: 0 0 10px;
    font-size: 30px;
}

.hero-card p {
    margin: 0;
    line-height: 1.7;
    color: rgba(255, 255, 255, 0.86);
}

.hero-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
}

.hero-pill {
    background: rgba(255, 255, 255, 0.14);
    border-radius: 14px;
    padding: 10px 14px;
    min-width: 140px;
}

.hero-pill span {
    display: block;
    font-size: 12px;
    opacity: 0.78;
    margin-bottom: 4px;
}

.hero-pill strong {
    font-size: 15px;
}

.stats-card {
    padding: 22px;
    position: relative;
    overflow: hidden;
}

.stats-card::after {
    content: "";
    position: absolute;
    right: -18px;
    top: -18px;
    width: 88px;
    height: 88px;
    border-radius: 50%;
    background: linear-gradient(135deg, rgba(22, 59, 101, 0.08), rgba(30, 88, 144, 0.02));
}

.stats-label {
    margin: 0 0 8px;
    color: #64748b;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.7px;
}

.stats-value {
    margin: 0;
    font-size: 30px;
    font-weight: 800;
}

.stats-note {
    margin-top: 10px;
    color: #64748b;
    font-size: 13px;
    line-height: 1.5;
}

.page-card {
    padding: 24px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.page-title {
    margin: 0;
    font-size: 28px;
    color: var(--primary);
}

.toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    margin-bottom: 18px;
    padding: 14px;
    border-radius: 18px;
    background: var(--surface-soft);
    border: 1px solid var(--border-soft);
}

.toolbar form {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.toolbar label {
    margin: 0;
    color: var(--primary);
    font-size: 13px;
    font-weight: 700;
}

.summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}

.summary-item {
    background: linear-gradient(180deg, #f7fbff 0%, #eef4ff 100%);
    color: #163b65;
    padding: 16px 18px;
    border-radius: 18px;
    font-weight: bold;
    border: 1px solid rgba(22, 59, 101, 0.08);
    box-shadow: inset 0 0 0 1px rgba(255,255,255,0.5);
}

.search-box,
select,
input[type="date"],
input[type="text"],
textarea {
    padding: 10px 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font: inherit;
}

button,
.btn-link {
    padding: 10px 16px;
    border: none;
    border-radius: 12px;
    background: #334155;
    color: white;
    cursor: pointer;
    text-decoration: none;
    font: inherit;
    font-weight: 700;
}

button:hover,
.btn-link:hover {
    opacity: 0.92;
}

.btn-secondary {
    background: #64748b;
}

.btn-danger {
    background: #c0392b;
}

.btn-small {
    padding: 5px 8px;
    font-size: 13px;
    border-radius: 6px;
}

.table-box {
    overflow: auto;
    max-height: 72vh;
    border: 1px solid #e5e7eb;
    border-radius: 18px;
    background: #fff;
    box-shadow: inset 0 0 0 1px rgba(255,255,255,0.45);
}

table {
    border-collapse: collapse;
    min-width: 1400px;
    width: 100%;
    background: white;
}

th,
td {
    border: 1px solid #e9eef5;
    padding: 10px 8px;
    text-align: center;
    white-space: nowrap;
}

tbody tr:nth-child(even) td {
    background: rgba(248, 251, 255, 0.72);
}

th {
    background: #163b65;
    color: white;
    position: sticky;
    top: 0;
    z-index: 2;
}

.user-col {
    position: sticky;
    left: 0;
    background: #fff;
    min-width: 220px;
    z-index: 1;
}

.due-col {
    position: sticky;
    left: 220px;
    background: #fff;
    min-width: 85px;
    z-index: 1;
}

th.user-col,
th.due-col {
    z-index: 3;
    background: #163b65;
}

.current-month {
    background: #fbbf24 !important;
    color: #111827;
}

td.paid {
    background: linear-gradient(135deg, #1fa463, #198754) !important;
    color: white !important;
    font-weight: bold;
    box-shadow: inset 0 0 0 1px rgba(255,255,255,0.08);
}

td.unpaid {
    background: linear-gradient(135deg, #ef5350, #dc3545) !important;
    color: white !important;
    box-shadow: inset 0 0 0 1px rgba(255,255,255,0.08);
}

.paid-meta {
    display: block;
    font-size: 12px;
    margin-bottom: 6px;
}

.user-name {
    font-weight: bold;
}

.user-meta {
    display: block;
    font-size: 12px;
    opacity: 0.85;
    margin-top: 4px;
}

.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    z-index: 200;
    padding: 20px;
    overflow-y: auto;
}

.modal-content {
    background: white;
    width: min(420px, 100%);
    padding: 22px;
    margin: 60px auto;
    border-radius: 20px;
    box-shadow: 0 12px 36px rgba(15, 23, 42, 0.25);
    box-sizing: border-box;
    max-height: calc(100vh - 40px);
    overflow-y: auto;
    border: 1px solid rgba(22, 59, 101, 0.08);
}

.modal-title {
    margin-top: 0;
    margin-bottom: 14px;
    color: var(--primary);
}

.form-group {
    margin-bottom: 14px;
}

.form-group label {
    display: block;
    margin-bottom: 6px;
    font-weight: bold;
}

.modal-content .form-group input,
.modal-content .form-group select,
.modal-content .form-group textarea {
    width: 100%;
    box-sizing: border-box;
}

.form-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    align-items: center;
    flex-wrap: wrap;
    margin-top: 18px;
    position: sticky;
    bottom: -22px;
    background: white;
    padding-top: 12px;
    border-top: 1px solid rgba(22, 59, 101, 0.08);
}

.modal-content .form-actions button {
    min-width: 112px;
}

@media (max-width: 768px) {
    .hero-grid {
        grid-template-columns: 1fr;
    }

    .navbar {
        padding: 12px 14px;
    }

    .title {
        font-size: 17px;
    }

    .profile-chip {
        display: none;
    }

    .page-card {
        padding: 16px;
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
        <div class="title">Monthly Payment</div>
    </div>
    <div class="nav-right">
        <div class="profile-chip">Admin | <?= h($adminName) ?><?= $adminCategoryLabel !== '' ? ' | ' . h($adminCategoryLabel) : '' ?></div>
        <form action="admin_logout.php" method="POST" class="m-0">
            <button type="submit" class="btn-danger btn-small">Logout</button>
        </form>
    </div>
</div>

<div class="page">
    <div class="hero-grid">
        <div class="hero-card">
            <span class="eyebrow">Payment Overview</span>
            <h1>Track yearly collections and overdue months in one grid.</h1>
            <p>Review each user's monthly status, edit collected amounts quickly, and keep yearly payment progress visible from one polished control panel.</p>
            <div class="hero-meta">
                <div class="hero-pill">
                    <span>Selected Year</span>
                    <strong><?= h((string) $selectedYear) ?></strong>
                </div>
                <div class="hero-pill">
                    <span>Total Collection</span>
                    <strong><?= number_format($totalCollection, 2) ?> TK</strong>
                </div>
                <div class="hero-pill">
                    <span>Recorded Months</span>
                    <strong><?= number_format($monthPaymentCount) ?></strong>
                </div>
            </div>
        </div>

        <div class="stats-card">
            <p class="stats-label">Total Users</p>
            <p class="stats-value"><?= number_format($totalUsers) ?></p>
            <div class="stats-note">All registered users included in the monthly matrix.</div>
        </div>

        <div class="stats-card">
            <p class="stats-label">Fully Paid Users</p>
            <p class="stats-value"><?= number_format($fullyPaidUsers) ?></p>
            <div class="stats-note">Users with all 12 months marked as paid for this year.</div>
        </div>

        <div class="stats-card">
            <p class="stats-label">Total Due Months</p>
            <p class="stats-value"><?= number_format($totalDueMonths) ?></p>
            <div class="stats-note">Outstanding unpaid month slots across all users.</div>
        </div>
    </div>

    <div class="page-card">
        <div class="page-header">
            <div>
                <h1 class="page-title">Monthly Payment List</h1>
                <div style="color:#64748b; line-height:1.6;">Yearly overview of user payments, due months, and quick add or edit actions from a single matrix.</div>
            </div>
            <a class="btn-link" href="admin_dashboard.php">Back To Dashboard</a>
        </div>

        <div class="summary">
            <div class="summary-item">Year: <?= h((string) $selectedYear) ?></div>
            <div class="summary-item">Total Collection: <?= number_format($totalCollection, 2) ?> TK</div>
        </div>

        <div class="toolbar">
            <input type="text" id="searchInput" placeholder="Search user by name or username" class="search-box" onkeyup="searchUser()">

            <form method="GET" class="toolbar">
                <label for="year">Select Year</label>
                <select name="year" id="year">
                    <?php for ($y = $currentYear - 5; $y <= $currentYear + 2; $y++): ?>
                        <option value="<?= $y ?>" <?= $y === $selectedYear ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
                <button type="submit">View</button>
            </form>
        </div>

        <div class="table-box">
            <table id="paymentTable">
                <tr>
                    <th class="user-col">User</th>
                    <th class="due-col">Due</th>
                    <?php foreach ($months as $month): ?>
                        <th class="<?= $month === $currentMonth ? 'current-month' : '' ?>"><?= h($month) ?></th>
                    <?php endforeach; ?>
                </tr>

                <?php while ($user = $users->fetch_assoc()): ?>
                    <?php
                    $dueCount = 0;
                    foreach ($months as $month) {
                        if (!isset($payments[$user['userid']][$month])) {
                            $dueCount++;
                        }
                    }
                    ?>
                    <tr>
                        <td class="user-col">
                            <span class="user-name"><?= h($user['fullname']) ?></span>
                            <span class="user-meta"><?= h($user['username']) ?></span>
                        </td>
                        <td class="due-col"><?= $dueCount ?></td>

                        <?php foreach ($months as $month): ?>
                            <?php $isPaid = isset($payments[$user['userid']][$month]); ?>
                            <td class="<?= $isPaid ? 'paid' : 'unpaid' ?>">
                                <?php if ($isPaid): ?>
                                    <?php $payment = $payments[$user['userid']][$month]; ?>
                                    <span class="paid-meta"><?= h((string) $payment['amount']) ?> TK</span>
                                    <button type="button" class="btn-small" onclick="openModal('<?= h((string) $user['userid']) ?>','<?= h($month) ?>','<?= h((string) $user['package_price']) ?>')">Edit</button>
                                    <button type="button" class="btn-small btn-danger" onclick="deletePayment('<?= h((string) $payment['payment_id']) ?>')">Del</button>
                                <?php else: ?>
                                    <button type="button" class="btn-small" onclick="openModal('<?= h((string) $user['userid']) ?>','<?= h($month) ?>','<?= h((string) $user['package_price']) ?>')">Add</button>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endwhile; ?>
            </table>
        </div>
    </div>
</div>

<div id="paymentModal" class="modal">
    <div class="modal-content">
        <h3 class="modal-title">Add Monthly Payment</h3>
        <div id="monthTitle" style="font-weight:bold;margin-bottom:12px;color:#64748b;"></div>

        <form action="save_payment.php" method="POST">
            <input type="hidden" name="user_id" id="user_id">
            <input type="hidden" name="month" id="month">
            <input type="hidden" name="year" value="<?= h((string) $selectedYear) ?>">

            <div class="form-group">
                <label for="payment_date">Payment Date</label>
                <input type="date" id="payment_date" name="payment_date" value="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="form-group">
                <label for="amount">Amount</label>
                <input type="text" name="amount" id="amount" required>
            </div>

            <div class="form-group">
                <label for="method">Payment Method</label>
                <select name="method" id="method">
                    <option>Cash</option>
                    <option>Bkash</option>
                    <option>Nagad</option>
                    <option>Rocket</option>
                    <option>Hand Cash</option>
                </select>
            </div>

            <div class="form-group">
                <label for="trx">Transaction ID (Optional)</label>
                <input type="text" name="trx" id="trx">
            </div>

            <div class="form-group">
                <label for="note">Note (Optional)</label>
                <textarea name="note" id="note" rows="3" style="width:100%"></textarea>
            </div>

            <div class="form-actions">
                <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
                <button type="submit">Save</button>
            </div>
        </form>
    </div>
</div>

<form id="deletePaymentForm" method="POST" style="display:none;">
    <input type="hidden" name="delete_payment_id" id="delete_payment_id">
    <input type="hidden" name="year" value="<?= h((string) $selectedYear) ?>">
</form>

<script>
function openModal(uid, month, price) {
    document.getElementById('paymentModal').style.display = 'block';
    document.getElementById('user_id').value = uid;
    document.getElementById('month').value = month;
    document.getElementById('amount').value = price;
    document.getElementById('monthTitle').innerHTML = 'Month: ' + month;
}

function closeModal() {
    document.getElementById('paymentModal').style.display = 'none';
}

function deletePayment(id) {
    if (confirm('Delete this payment?')) {
        document.getElementById('delete_payment_id').value = id;
        document.getElementById('deletePaymentForm').submit();
    }
}

function searchUser() {
    var input = document.getElementById('searchInput').value.toLowerCase();
    var rows = document.querySelectorAll('#paymentTable tr');

    rows.forEach(function(row, index) {
        if (index === 0) return;
        var text = row.children[0].innerText.toLowerCase();
        row.style.display = text.includes(input) ? '' : 'none';
    });
}

window.onclick = function(event) {
    var modal = document.getElementById('paymentModal');
    if (event.target === modal) {
        closeModal();
    }

    if (!event.target.closest('#appDrawer') && !event.target.closest('.drawer-btn')) {
        closeDrawer();
    }
};

function openDrawer() {
    document.getElementById('appDrawer').style.width = '250px';
}

function closeDrawer() {
    document.getElementById('appDrawer').style.width = '0';
}
</script>
</body>
</html>
