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
$selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');

$userStmt = $conn->prepare("SELECT fullname, theme FROM users WHERE userid = ?");
$userStmt->bind_param("i", $userid);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();
$userStmt->close();

$theme = in_array($user['theme'] ?? '', ['dark', 'light']) ? $user['theme'] : 'dark';

$paymentStmt = $conn->prepare("SELECT payment_month, payment_year, payment_date, payment_method, transaction_id, payment_note, amount, admin_status FROM payments WHERE user_id = ? AND payment_year = ? ORDER BY FIELD(payment_month, 'January','February','March','April','May','June','July','August','September','October','November','December') DESC, payment_date DESC");
$paymentStmt->bind_param("ii", $userid, $selectedYear);
$paymentStmt->execute();
$paymentResult = $paymentStmt->get_result();

$payments = [];
$totalAmount = 0;
$statusCounts = [
    'accepted' => 0,
    'pending' => 0,
    'rejected' => 0,
];

while ($row = $paymentResult->fetch_assoc()) {
    $payments[] = $row;
    $totalAmount += (float) ($row['amount'] ?? 0);
    $statusKey = strtolower((string) ($row['admin_status'] ?? 'pending'));
    if (isset($statusCounts[$statusKey])) {
        $statusCounts[$statusKey]++;
    }
}
$paymentStmt->close();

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

$conn->close();

$years = [];
for ($year = 2023; $year <= (int) date('Y'); $year++) {
    $years[] = $year;
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$statusClassMap = [
    'accepted' => 'status-accepted',
    'paid' => 'status-accepted',
    'pending' => 'status-pending',
    'rejected' => 'status-rejected',
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Payment Status</title>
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

    .status-pill {
      display: inline-flex;
      align-items: center;
      padding: 7px 12px;
      border-radius: 999px;
      font-size: 13px;
      font-weight: 700;
    }

    .status-accepted {
      background: rgba(29, 156, 98, 0.14);
      color: var(--success);
    }

    .status-pending {
      background: rgba(244, 166, 41, 0.14);
      color: var(--warning);
    }

    .status-rejected {
      background: rgba(223, 90, 100, 0.14);
      color: var(--danger);
    }

    .content-grid {
      display: grid;
      grid-template-columns: 0.9fr 1.1fr;
      gap: 20px;
    }

    .panel-card { padding: 24px; }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-bottom: 18px;
      flex-wrap: wrap;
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

    .year-filter {
      height: 44px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
      color: var(--text);
      padding: 0 14px;
      font: inherit;
    }

    .table-wrap {
      border: 1px solid var(--border);
      border-radius: 22px;
      overflow: auto;
    }

    table {
      width: 100%;
      min-width: 900px;
      border-collapse: collapse;
      background: #fff;
    }

    html[data-theme='dark'] table {
      background: #111b2a;
    }

    th, td {
      padding: 14px 15px;
      text-align: left;
      border-bottom: 1px solid var(--border);
      vertical-align: top;
      font-size: 14px;
    }

    th {
      font-size: 12px;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.4px;
      background: var(--panel-soft);
    }

    tbody tr:hover {
      background: color-mix(in srgb, var(--panel-soft) 84%, var(--primary) 16%);
    }

    .amount {
      font-weight: 700;
    }

    .empty-state {
      padding: 28px 18px;
      text-align: center;
      color: var(--muted);
      font-weight: 600;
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
      .hero-actions { flex-direction: column; }
      .hero-btn { width: 100%; justify-content: center; }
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
        <strong>Payment Status</strong>
        <span>Track submitted requests, admin review and monthly approval history</span>
      </div>
      <div class="topbar-actions">
        <div class="welcome-chip">Welcome, <?= h($user['fullname'] ?? 'User') ?></div>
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
        <span class="hero-kicker">Request Tracker</span>
        <h1>Review your submitted payment requests with clear yearly status.</h1>
        <p>Follow each payment submission month by month, check whether admin marked it as pending, accepted or rejected, and keep your billing history easy to scan.</p>
        <div class="hero-actions">
          <a href="submit_payment.php" class="hero-btn primary"><i class="bi bi-credit-card me-2"></i>Submit New Payment</a>
          <a href="dashboard.php" class="hero-btn"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a>
          <a href="setting.php" class="hero-btn"><i class="bi bi-gear me-2"></i>Settings</a>
        </div>
      </div>
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-label">Selected Year</div>
          <div class="summary-value"><?= h((string) $selectedYear) ?></div>
          <div class="summary-note">All status records currently shown for this billing year.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Accepted</div>
          <div class="summary-value"><?= (int) $statusCounts['accepted'] ?></div>
          <div class="summary-note"><span class="status-pill status-accepted">Approved by admin</span></div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Pending / Rejected</div>
          <div class="summary-value"><?= (int) ($statusCounts['pending'] + $statusCounts['rejected']) ?></div>
          <div class="summary-note">Pending: <?= (int) $statusCounts['pending'] ?> | Rejected: <?= (int) $statusCounts['rejected'] ?></div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Submitted Amount</div>
          <div class="summary-value">Tk <?= number_format($totalAmount, 2) ?></div>
          <div class="summary-note">Combined request amount for the selected year.</div>
        </div>
      </div>
    </section>

    <section class="content-grid">
      <div class="panel-card">
        <div class="panel-head">
          <div>
            <h2>Status Overview</h2>
            <p>Quick summary of your yearly payment request activity.</p>
          </div>
        </div>
        <div class="info-list">
          <div class="info-card">
            <span>Subscriber</span>
            <strong><?= h($user['fullname'] ?? 'User') ?></strong>
          </div>
          <div class="info-card">
            <span>Total Requests</span>
            <strong><?= count($payments) ?> submissions</strong>
          </div>
          <div class="info-card">
            <span>Unread Notifications</span>
            <strong><?= (int) $unreadCount ?> items</strong>
          </div>
          <div class="info-card">
            <span>Quick Actions</span>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:10px;">
              <a href="submit_payment.php" class="logout-btn" style="text-decoration:none;"><span>Submit Payment</span></a>
              <a href="print_user_bill.php" class="logout-btn" style="text-decoration:none;"><span>View Bill</span></a>
            </div>
          </div>
        </div>
      </div>

      <div class="panel-card">
        <div class="panel-head">
          <div>
            <h2>Payment Request Table</h2>
            <p>Browse all monthly requests for the selected year and review the admin decision.</p>
          </div>
          <form method="GET">
            <select name="year" class="year-filter" onchange="this.form.submit()">
              <?php foreach ($years as $year): ?>
                <option value="<?= h((string) $year) ?>" <?= $selectedYear === (int) $year ? 'selected' : '' ?>><?= h((string) $year) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>

        <?php if (count($payments) === 0): ?>
          <div class="empty-state">No payment submissions found for year <?= h((string) $selectedYear) ?>.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Month</th>
                  <th>Year</th>
                  <th>Payment Date</th>
                  <th>Method</th>
                  <th>Transaction ID</th>
                  <th>Note</th>
                  <th>Amount</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($payments as $pay): ?>
                  <?php $statusKey = strtolower((string) ($pay['admin_status'] ?? 'pending')); ?>
                  <tr>
                    <td><?= h($pay['payment_month']) ?></td>
                    <td><?= h($pay['payment_year']) ?></td>
                    <td><?= h($pay['payment_date']) ?></td>
                    <td><?= h($pay['payment_method']) ?></td>
                    <td><?= h($pay['transaction_id'] ?: '-') ?></td>
                    <td><?= h($pay['payment_note'] ?: '-') ?></td>
                    <td class="amount">Tk <?= number_format((float) $pay['amount'], 2) ?></td>
                    <td><span class="status-pill <?= h($statusClassMap[$statusKey] ?? 'status-pending') ?>"><?= h($pay['admin_status']) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </main>

  <script>
    const notifIcon = document.getElementById('notificationDropdown');
    const notifCountBadge = document.getElementById('notifCount');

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
  </script>
</body>
</html>
