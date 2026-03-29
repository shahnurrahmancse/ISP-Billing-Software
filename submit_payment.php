<?php
session_start();

if (!isset($_SESSION['userid'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/user_notification_helper.php';

$conn = getDbConnection();
$userid = (int) $_SESSION['userid'];
$errors = [];
$success_msg = '';

$stmt = $conn->prepare("SELECT * FROM users WHERE userid = ?");
$stmt->bind_param("i", $userid);
$stmt->execute();
$user_result = $stmt->get_result();
if ($user_result->num_rows === 0) {
    die("User not found");
}
$user = $user_result->fetch_assoc();
$stmt->close();

$fullname = $user['fullname'] ?? 'User';
$theme = in_array($user['theme'] ?? '', ['dark', 'light']) ? $user['theme'] : 'dark';

$package = null;
if (!empty($user['package_id'])) {
    $pkg_stmt = $conn->prepare("SELECT * FROM package WHERE package_id = ?");
    $pkg_stmt->bind_param("i", $user['package_id']);
    $pkg_stmt->execute();
    $pkg_result = $pkg_stmt->get_result();
    if ($pkg_result->num_rows > 0) {
        $package = $pkg_result->fetch_assoc();
    }
    $pkg_stmt->close();
}

$notifStmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC");
$notifStmt->bind_param("i", $userid);
$notifStmt->execute();
$notifResult = $notifStmt->get_result();
$notifications = [];
while ($notif = $notifResult->fetch_assoc()) {
    $notif['message'] = formatUserNotificationMessage($conn, $userid, (string) ($notif['message'] ?? ''));
    $notifications[] = $notif;
}
$notifStmt->close();
$unreadCount = count($notifications);

$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
$methods = ['Bkash', 'Nagadh', 'Rocket', 'Bank Card', 'Hand Cash', 'No Recharge'];
$currentMonth = date('F');
$currentYear = (int) date('Y');
$selectedMonth = $_POST['payment_month'] ?? $currentMonth;
$selectedYear = $_POST['payment_year'] ?? (string) $currentYear;
$selectedMethod = $_POST['payment_method'] ?? '';
$transactionId = $_POST['transaction_id'] ?? '';
$paymentNote = $_POST['payment_note'] ?? '';
$amountValue = $_POST['amount'] ?? (string) ($package['package_price'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_month = trim((string) ($_POST['payment_month'] ?? ''));
    $payment_year = trim((string) ($_POST['payment_year'] ?? ''));
    $payment_method = trim((string) ($_POST['payment_method'] ?? ''));
    $transaction_id = trim((string) ($_POST['transaction_id'] ?? ''));
    $payment_note = trim((string) ($_POST['payment_note'] ?? ''));
    $amount = trim((string) ($_POST['amount'] ?? ''));

    if ($payment_month === '' || $payment_year === '' || $payment_method === '' || $amount === '') {
        $errors[] = "All fields except note and transaction ID are required.";
    }

    if ($amount !== '' && !is_numeric($amount)) {
        $errors[] = "Amount must be a valid number.";
    }

    if (!in_array($payment_month, $months, true)) {
        $errors[] = "Invalid payment month.";
    }

    if (!preg_match('/^\d{4}$/', $payment_year)) {
        $errors[] = "Invalid payment year.";
    }

    if (empty($errors)) {
        $insert_stmt = $conn->prepare("INSERT INTO payments (user_id, payment_date, payment_method, payment_month, transaction_id, payment_note, admin_status, payment_year, amount) VALUES (?, NOW(), ?, ?, ?, ?, 'pending', ?, ?)");
        $insert_stmt->bind_param("isssssi", $userid, $payment_method, $payment_month, $transaction_id, $payment_note, $payment_year, $amount);
        if ($insert_stmt->execute()) {
            $success_msg = "Payment request submitted successfully. Waiting for admin approval.";
            $selectedMethod = '';
            $transactionId = '';
            $paymentNote = '';
        } else {
            $errors[] = "Failed to submit payment. Please try again.";
        }
        $insert_stmt->close();
    }
}

$conn->close();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function displayValue($value): string
{
    $value = trim((string) $value);
    return $value !== '' ? h($value) : 'N/A';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Submit Payment</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <style>
    :root {
      --bg: #f3f7ff;
      --panel: rgba(255, 255, 255, 0.96);
      --panel-soft: #f8fbff;
      --text: #162033;
      --muted: #66758c;
      --border: rgba(19, 57, 99, 0.10);
      --primary: #153b68;
      --primary-soft: #2d79cf;
      --success: #1d9c62;
      --danger: #df5a64;
      --warning: #f4a629;
      --shadow: 0 22px 60px rgba(15, 36, 64, 0.12);
    }

    html[data-theme='dark'] {
      --bg: #0f1724;
      --panel: rgba(19, 28, 42, 0.94);
      --panel-soft: #162132;
      --text: #e8edf7;
      --muted: #98a6bc;
      --border: rgba(152, 166, 188, 0.12);
      --primary: #6aa8ff;
      --primary-soft: #89bcff;
      --shadow: 0 22px 60px rgba(0, 0, 0, 0.28);
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", sans-serif;
      background:
        radial-gradient(circle at top left, rgba(45, 121, 207, 0.14), transparent 18%),
        radial-gradient(circle at bottom right, rgba(21, 59, 104, 0.12), transparent 18%),
        linear-gradient(180deg, var(--bg) 0%, color-mix(in srgb, var(--bg) 90%, #ffffff 10%) 100%);
      color: var(--text);
      padding-top: 86px;
    }

    .topbar {
      position: fixed;
      inset: 0 0 auto 0;
      z-index: 1040;
      backdrop-filter: blur(16px);
      background: color-mix(in srgb, var(--panel) 84%, transparent);
      border-bottom: 1px solid var(--border);
    }

    .topbar-inner {
      width: min(1220px, calc(100% - 24px));
      margin: 0 auto;
      min-height: 78px;
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .menu-trigger,
    .icon-btn,
    .logout-btn {
      border: 1px solid var(--border);
      background: var(--panel-soft);
      color: var(--text);
      border-radius: 14px;
      min-height: 44px;
      padding: 0 16px;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
    }

    .menu-trigger:hover,
    .icon-btn:hover,
    .logout-btn:hover {
      background: color-mix(in srgb, var(--panel-soft) 80%, var(--primary) 20%);
      color: var(--text);
    }

    .brand-block {
      display: flex;
      flex-direction: column;
      line-height: 1.2;
    }

    .brand-block strong { font-size: 18px; font-weight: 700; }
    .brand-block span { color: var(--muted); font-size: 13px; }

    .topbar-actions {
      margin-left: auto;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .welcome-chip {
      padding: 10px 14px;
      border-radius: 999px;
      background: color-mix(in srgb, var(--panel-soft) 80%, var(--primary) 20%);
      border: 1px solid var(--border);
      color: var(--muted);
      font-size: 13px;
      white-space: nowrap;
    }

    .notification-menu {
      min-width: 320px;
      max-height: 320px;
      overflow-y: auto;
      border: 1px solid var(--border);
      background: var(--panel);
      box-shadow: var(--shadow);
    }

    .notification-menu .dropdown-item-text {
      color: var(--text);
      white-space: normal;
      padding: 12px 14px;
    }

    .offcanvas {
      background: var(--panel);
      color: var(--text);
      border-right: 1px solid var(--border);
    }

    .offcanvas-header {
      border-color: var(--border) !important;
    }

    .page-shell {
      width: min(1220px, calc(100% - 24px));
      margin: 0 auto 32px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.1fr 0.9fr;
      gap: 20px;
      margin-bottom: 24px;
    }

    .hero-card,
    .summary-card,
    .panel-card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 26px;
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 30px;
      background:
        linear-gradient(135deg, color-mix(in srgb, var(--primary) 92%, #0b1b31 8%), color-mix(in srgb, var(--primary-soft) 68%, var(--primary) 32%));
      color: #fff;
      position: relative;
      overflow: hidden;
    }

    .hero-card::after {
      content: "";
      position: absolute;
      inset: auto -70px -85px auto;
      width: 220px;
      height: 220px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .hero-kicker {
      display: inline-flex;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
    }

    .hero-card h1 {
      margin: 16px 0 10px;
      font-size: clamp(28px, 4vw, 40px);
      line-height: 1.1;
    }

    .hero-card p {
      margin: 0;
      max-width: 620px;
      color: rgba(255, 255, 255, 0.84);
      line-height: 1.7;
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 24px;
    }

    .hero-btn {
      text-decoration: none;
      padding: 12px 16px;
      border-radius: 14px;
      font-weight: 600;
      border: 1px solid rgba(255, 255, 255, 0.18);
      color: #fff;
      background: rgba(255, 255, 255, 0.12);
    }

    .hero-btn.primary {
      background: #fff;
      color: #153b68;
      border-color: #fff;
    }

    .summary-grid {
      display: grid;
      gap: 16px;
    }

    .summary-card { padding: 22px; }
    .summary-label {
      color: var(--muted);
      font-size: 13px;
      margin-bottom: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .summary-value { font-size: 24px; font-weight: 700; line-height: 1.15; }
    .summary-note { margin-top: 8px; color: var(--muted); font-size: 13px; line-height: 1.6; }

    .content-grid {
      display: grid;
      grid-template-columns: 0.92fr 1.08fr;
      gap: 20px;
    }

    .panel-card { padding: 24px; }

    .panel-head {
      margin-bottom: 18px;
    }

    .panel-head h2 { margin: 0; font-size: 22px; }
    .panel-head p { margin: 8px 0 0; color: var(--muted); line-height: 1.7; }

    .info-list {
      display: grid;
      gap: 14px;
    }

    .info-card {
      padding: 16px;
      border-radius: 18px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .info-card span {
      display: block;
      color: var(--muted);
      font-size: 12px;
      margin-bottom: 6px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }

    .info-card strong {
      font-size: 15px;
      line-height: 1.5;
      word-break: break-word;
    }

    .feedback {
      margin-bottom: 16px;
      padding: 12px 14px;
      border-radius: 14px;
      font-size: 14px;
      font-weight: 600;
      border: 1px solid transparent;
    }

    .feedback.success {
      background: rgba(29, 156, 98, 0.12);
      color: var(--success);
      border-color: rgba(29, 156, 98, 0.18);
    }

    .feedback.error {
      background: rgba(223, 90, 100, 0.12);
      color: var(--danger);
      border-color: rgba(223, 90, 100, 0.18);
    }

    .field-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    .field {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .field.full {
      grid-column: span 2;
    }

    .field label {
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
    }

    .field input,
    .field select,
    .field textarea {
      width: 100%;
      padding: 13px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: #fff;
      color: #162033;
      font: inherit;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
      resize: vertical;
    }

    html[data-theme='dark'] .field input,
    html[data-theme='dark'] .field select,
    html[data-theme='dark'] .field textarea {
      background: #111b2a;
      color: #e8edf7;
    }

    .field input:focus,
    .field select:focus,
    .field textarea:focus {
      outline: none;
      border-color: color-mix(in srgb, var(--primary) 70%, white 30%);
      box-shadow: 0 0 0 4px rgba(45, 121, 207, 0.12);
    }

    .field small {
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .method-note {
      margin-top: 6px;
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .action-row {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 16px;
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

    @media (max-width: 992px) {
      .hero,
      .content-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 700px) {
      body { padding-top: 78px; }
      .topbar-inner, .page-shell { width: min(100% - 16px, 1220px); }
      .welcome-chip { display: none; }
      .field-grid { grid-template-columns: 1fr; }
      .field.full { grid-column: span 1; }
      .hero-actions,
      .action-row {
        flex-direction: column;
      }
      .hero-btn,
      .btn-primary,
      .btn-secondary {
        width: 100%;
        justify-content: center;
      }
      .logout-btn span, .menu-trigger span { display: none; }
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <button class="menu-trigger" type="button" data-bs-toggle="offcanvas" data-bs-target="#userAppDrawer" aria-controls="userAppDrawer">
        <i class="bi bi-list fs-5"></i>
        <span>Menu</span>
      </button>
      <div class="brand-block">
        <strong>Submit Payment</strong>
        <span>Send your monthly payment request with a cleaner, guided form</span>
      </div>
      <div class="topbar-actions">
        <div class="welcome-chip">Welcome, <?= h($fullname) ?></div>
        <div class="dropdown">
          <button class="icon-btn position-relative" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadCount > 0): ?>
              <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notifCount"><?= $unreadCount ?></span>
            <?php endif; ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end notification-menu" aria-labelledby="notificationDropdown">
            <?php if (!empty($notifications)): ?>
              <?php foreach ($notifications as $notif): ?>
                <li><span class="dropdown-item-text"><?= h($notif['message']) ?></span></li>
              <?php endforeach; ?>
            <?php else: ?>
              <li><span class="dropdown-item-text">No new notifications</span></li>
            <?php endif; ?>
          </ul>
        </div>
        <a href="logout.php" class="logout-btn">
          <i class="bi bi-box-arrow-right"></i>
          <span>Logout</span>
        </a>
      </div>
    </div>
  </header>

  <?php include __DIR__ . '/app_drawer_user.php'; ?>

  <main class="page-shell">
    <section class="hero">
      <div class="hero-card">
        <span class="hero-kicker">Payment Desk</span>
        <h1>Submit your payment request in one polished step.</h1>
        <p>Select the month, billing year and payment method, then submit the amount for admin review. Your request will stay in pending status until it is approved.</p>
        <div class="hero-actions">
          <a href="payment_request.php" class="hero-btn primary"><i class="bi bi-clock-history me-2"></i>Payment Status</a>
          <a href="dashboard.php" class="hero-btn"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a>
          <a href="print_user_bill.php?month=<?= urlencode($currentMonth) ?>&year=<?= urlencode((string) $currentYear) ?>" class="hero-btn"><i class="bi bi-printer me-2"></i>View Current Bill</a>
        </div>
      </div>
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-label">Suggested Month</div>
          <div class="summary-value"><?= h($currentMonth) ?></div>
          <div class="summary-note">The current month is selected by default to speed up submission.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Suggested Amount</div>
          <div class="summary-value"><?= displayValue($package['package_price'] ?? '') !== 'N/A' ? 'Tk ' . h($package['package_price']) : 'N/A' ?></div>
          <div class="summary-note">Loaded from your package price when available.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Package</div>
          <div class="summary-value"><?= displayValue($package['package_name'] ?? ($user['package_name'] ?? '')) ?></div>
          <div class="summary-note">Your current package linked with this account.</div>
        </div>
      </div>
    </section>

    <section class="content-grid">
      <div class="panel-card">
        <div class="panel-head">
          <h2>Payment Summary</h2>
          <p>Review your account context before sending a payment request.</p>
        </div>
        <div class="info-list">
          <div class="info-card">
            <span>Subscriber Name</span>
            <strong><?= displayValue($fullname) ?></strong>
          </div>
          <div class="info-card">
            <span>Username</span>
            <strong><?= displayValue($user['username'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Location</span>
            <strong><?= displayValue($user['location'] ?? '') ?></strong>
          </div>
          <div class="info-card">
            <span>Package Name</span>
            <strong><?= displayValue($package['package_name'] ?? ($user['package_name'] ?? '')) ?></strong>
          </div>
          <div class="info-card">
            <span>Recommended Amount</span>
            <strong><?= displayValue($package['package_price'] ?? '') !== 'N/A' ? 'Tk ' . h($package['package_price']) : 'Not available' ?></strong>
          </div>
        </div>
      </div>

      <div class="panel-card">
        <div class="panel-head">
          <h2>Submit Payment Form</h2>
          <p>Fill in the transaction details carefully so admin can approve the request faster.</p>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="feedback error">
            <?= h(implode(' ', $errors)) ?>
          </div>
        <?php endif; ?>

        <?php if ($success_msg !== ''): ?>
          <div class="feedback success"><?= h($success_msg) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
          <div class="field-grid">
            <div class="field">
              <label for="payment_month">Payment Month</label>
              <select id="payment_month" name="payment_month" required>
                <option value="">Select Month</option>
                <?php foreach ($months as $month): ?>
                  <option value="<?= h($month) ?>" <?= $selectedMonth === $month ? 'selected' : '' ?>><?= h($month) ?></option>
                <?php endforeach; ?>
              </select>
              <small>Choose the month you are paying for.</small>
            </div>

            <div class="field">
              <label for="payment_year">Payment Year</label>
              <select id="payment_year" name="payment_year" required>
                <?php for ($y = 2023; $y <= $currentYear; $y++): ?>
                  <option value="<?= h((string) $y) ?>" <?= (string) $selectedYear === (string) $y ? 'selected' : '' ?>><?= h((string) $y) ?></option>
                <?php endfor; ?>
              </select>
              <small>Select the billing year for this request.</small>
            </div>

            <div class="field">
              <label for="payment_method">Payment Method</label>
              <select id="payment_method" name="payment_method" required>
                <option value="">Select Payment Method</option>
                <?php foreach ($methods as $method): ?>
                  <option value="<?= h($method) ?>" <?= $selectedMethod === $method ? 'selected' : '' ?>><?= h($method) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="method-note">Choose the same method you used for the transaction.</div>
            </div>

            <div class="field">
              <label for="amount">Amount (Tk)</label>
              <input type="number" step="0.01" id="amount" name="amount" value="<?= h($amountValue) ?>" required>
              <small>Package price is suggested automatically when available.</small>
            </div>

            <div class="field">
              <label for="transaction_id">Transaction ID</label>
              <input type="text" id="transaction_id" name="transaction_id" value="<?= h($transactionId) ?>">
              <small>Required for mobile banking or card payments.</small>
            </div>

            <div class="field full">
              <label for="payment_note">Payment Note</label>
              <textarea id="payment_note" name="payment_note" rows="4"><?= h($paymentNote) ?></textarea>
              <small>Add any note that helps admin verify the payment quickly.</small>
            </div>
          </div>

          <div class="action-row">
            <button type="submit" class="btn-primary">Submit Payment Request</button>
            <a href="payment_request.php" class="btn-secondary">View Submitted Requests</a>
          </div>
        </form>
      </div>
    </section>
  </main>

  <script>
    const notifIcon = document.getElementById('notificationDropdown');
    const notifCountBadge = document.getElementById('notifCount');
    const paymentMethodSelect = document.getElementById('payment_method');
    const transactionIdField = document.getElementById('transaction_id');

    if (notifIcon) {
      notifIcon.addEventListener('click', function () {
        fetch('mark_notifications_read.php', {
          method: 'POST',
          credentials: 'same-origin'
        })
        .then(function (res) {
          return res.json();
        })
        .then(function (data) {
          if (data.success && notifCountBadge) {
            notifCountBadge.style.display = 'none';
          }
        })
        .catch(console.error);
      });
    }

    function updateTransactionRequirement() {
      if (!paymentMethodSelect || !transactionIdField) {
        return;
      }

      const method = paymentMethodSelect.value;
      const needsTransactionId = method !== '' && method !== 'Hand Cash' && method !== 'No Recharge';
      transactionIdField.required = needsTransactionId;
      transactionIdField.placeholder = needsTransactionId ? 'Enter transaction ID' : 'Optional for this method';
    }

    if (paymentMethodSelect) {
      paymentMethodSelect.addEventListener('change', updateTransactionRequirement);
      updateTransactionRequirement();
    }
  </script>
</body>
</html>
