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

$stmt = $conn->prepare("SELECT * FROM users WHERE userid = ?");
$stmt->bind_param("i", $userid);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "User not found.";
    exit();
}

$user = $result->fetch_assoc();
$stmt->close();

function ensureAdminChatTable(mysqli $conn): void
{
    $sql = "
        CREATE TABLE IF NOT EXISTS admin_chat_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            admin_name VARCHAR(255) NOT NULL,
            user_id INT NULL,
            user_name VARCHAR(255) DEFAULT NULL,
            message TEXT NOT NULL,
            admin_seen TINYINT(1) NOT NULL DEFAULT 1,
            user_seen TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ";

    $conn->query($sql);

    $columns = [];
    $columnResult = $conn->query("SHOW COLUMNS FROM admin_chat_messages");
    if ($columnResult) {
        while ($column = $columnResult->fetch_assoc()) {
            $columns[] = $column['Field'] ?? '';
        }
    }

    if (!in_array('user_id', $columns, true)) {
        $conn->query("ALTER TABLE admin_chat_messages ADD COLUMN user_id INT NULL AFTER admin_name");
    }

    if (!in_array('user_name', $columns, true)) {
        $conn->query("ALTER TABLE admin_chat_messages ADD COLUMN user_name VARCHAR(255) DEFAULT NULL AFTER user_id");
    }

    if (!in_array('admin_seen', $columns, true)) {
        $conn->query("ALTER TABLE admin_chat_messages ADD COLUMN admin_seen TINYINT(1) NOT NULL DEFAULT 1 AFTER message");
    }

    if (!in_array('user_seen', $columns, true)) {
        $conn->query("ALTER TABLE admin_chat_messages ADD COLUMN user_seen TINYINT(1) NOT NULL DEFAULT 0 AFTER admin_seen");
    }
}

function ensureCallRequestsTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS call_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            admin_id INT NULL,
            caller_role VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'ringing',
            offer_sdp LONGTEXT NULL,
            offer_by VARCHAR(20) NULL,
            answer_sdp LONGTEXT NULL,
            answer_by VARCHAR(20) NULL,
            caller_ice LONGTEXT NULL,
            callee_ice LONGTEXT NULL,
            started_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_admin_id (admin_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $columns = [];
    $columnResult = $conn->query("SHOW COLUMNS FROM call_requests");
    if ($columnResult) {
        while ($column = $columnResult->fetch_assoc()) {
            $columns[] = $column['Field'] ?? '';
        }
    }

    if (!in_array('admin_id', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN admin_id INT NULL AFTER user_id");
    }
    if (!in_array('offer_sdp', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN offer_sdp LONGTEXT NULL AFTER status");
    }
    if (!in_array('answer_sdp', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN answer_sdp LONGTEXT NULL AFTER offer_sdp");
    }
    if (!in_array('offer_by', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN offer_by VARCHAR(20) NULL AFTER offer_sdp");
    }
    if (!in_array('answer_by', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN answer_by VARCHAR(20) NULL AFTER answer_sdp");
    }
    if (!in_array('caller_ice', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN caller_ice LONGTEXT NULL AFTER answer_sdp");
    }
    if (!in_array('callee_ice', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN callee_ice LONGTEXT NULL AFTER caller_ice");
    }
    if (!in_array('started_at', $columns, true)) {
        $conn->query("ALTER TABLE call_requests ADD COLUMN started_at DATETIME NULL AFTER callee_ice");
    }
}

function ensureAdminOnlineTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS admin_online_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            session_id VARCHAR(255) NOT NULL,
            last_active DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_admin_session (admin_id, session_id),
            INDEX idx_admin_last_active (admin_id, last_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function getOnlineAdminId(mysqli $conn): int
{
    $result = $conn->query("
        SELECT admin_id
        FROM admin_online_sessions
        WHERE last_active > (NOW() - INTERVAL 2 MINUTE)
        ORDER BY last_active DESC
        LIMIT 1
    ");
    $row = $result ? $result->fetch_assoc() : null;

    return (int) ($row['admin_id'] ?? 0);
}

function appendCallIceCandidates(mysqli $conn, int $callId, string $field, array $candidates): bool
{
    if ($callId <= 0 || !in_array($field, ['caller_ice', 'callee_ice'], true)) {
        return false;
    }

    $result = $conn->query("SELECT {$field} FROM call_requests WHERE id = " . (int) $callId . " LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;
    $existing = [];
    if (!empty($row[$field])) {
        $decoded = json_decode((string) $row[$field], true);
        if (is_array($decoded)) {
            $existing = $decoded;
        }
    }

    foreach ($candidates as $candidate) {
        if (is_array($candidate)) {
            $existing[] = $candidate;
        }
    }

    $json = json_encode($existing);
    $stmt = $conn->prepare("UPDATE call_requests SET {$field} = ? WHERE id = ?");
    $stmt->bind_param("si", $json, $callId);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function updateCallSignalPayload(mysqli $conn, int $callId, string $field, ?array $payload, string $role): bool
{
    if ($callId <= 0 || !in_array($field, ['offer_sdp', 'answer_sdp'], true)) {
        return false;
    }

    $json = $payload ? json_encode($payload) : null;
    $roleField = $field === 'offer_sdp' ? 'offer_by' : 'answer_by';

    if ($field === 'offer_sdp') {
        $stmt = $conn->prepare("
            UPDATE call_requests
            SET offer_sdp = ?, offer_by = ?, answer_sdp = NULL, answer_by = NULL
            WHERE id = ?
        ");
        $stmt->bind_param("ssi", $json, $role, $callId);
    } else {
        $stmt = $conn->prepare("UPDATE call_requests SET {$field} = ?, {$roleField} = ? WHERE id = ?");
        $stmt->bind_param("ssi", $json, $role, $callId);
    }
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function buildUserChatPayload(mysqli $conn, int $userid): array
{
    $messages = [];

    $stmt = $conn->prepare("
        SELECT id, admin_id, admin_name, user_id, user_name, message, created_at
        FROM admin_chat_messages
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 50
    ");
    $stmt->bind_param("i", $userid);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $messages[] = [
                'id' => (int) $row['id'],
                'admin_id' => (int) $row['admin_id'],
                'admin_name' => (string) ($row['admin_name'] ?? ''),
                'user_id' => isset($row['user_id']) ? (int) $row['user_id'] : 0,
                'user_name' => (string) ($row['user_name'] ?? ''),
                'message' => (string) ($row['message'] ?? ''),
                'created_at' => date('h:i A', strtotime((string) $row['created_at'])),
            ];
        }
    }

    $stmt->close();
    return array_reverse($messages);
}

function getUserUnreadCount(mysqli $conn, int $userid): int
{
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM admin_chat_messages
        WHERE user_id = ? AND admin_id > 0 AND user_seen = 0
    ");
    $stmt->bind_param("i", $userid);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int) ($result['total'] ?? 0);
}

function markUserConversationSeen(mysqli $conn, int $userid): void
{
    $stmt = $conn->prepare("
        UPDATE admin_chat_messages
        SET user_seen = 1
        WHERE user_id = ? AND admin_id > 0
    ");
    $stmt->bind_param("i", $userid);
    $stmt->execute();
    $stmt->close();
}

function updateUserOnlinePresence(mysqli $conn, int $userid): void
{
    $sessionId = session_id();
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $deviceInfo = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Device'), 0, 255);

    $stmt = $conn->prepare("
        SELECT id
        FROM online_users
        WHERE user_id = ? AND session_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("is", $userid, $sessionId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $stmt = $conn->prepare("
            UPDATE online_users
            SET last_active = NOW(), ip_address = ?, device_info = ?
            WHERE id = ?
        ");
        $onlineId = (int) $existing['id'];
        $stmt->bind_param("ssi", $ipAddress, $deviceInfo, $onlineId);
        $stmt->execute();
        $stmt->close();
        return;
    }

    $stmt = $conn->prepare("
        INSERT INTO online_users (user_id, login_time, last_active, session_id, ip_address, device_info)
        VALUES (?, NOW(), NOW(), ?, ?, ?)
    ");
    $stmt->bind_param("isss", $userid, $sessionId, $ipAddress, $deviceInfo);
    $stmt->execute();
    $stmt->close();
}

ensureAdminChatTable($conn);
ensureCallRequestsTable($conn);
ensureAdminOnlineTable($conn);
updateUserOnlinePresence($conn, $userid);

if (isset($_GET['call_action']) && $_GET['call_action'] === 'poll') {
    $stmt = $conn->prepare("
        SELECT c.id, c.status, c.caller_role, c.created_at, c.admin_id, c.offer_sdp, c.offer_by, c.answer_sdp, c.answer_by, c.caller_ice, c.callee_ice, c.started_at, a.admin_name, a.phone
        FROM call_requests c
        LEFT JOIN admins a ON a.admin_id = c.admin_id
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $userid);
    $stmt->execute();
    $call = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'call' => $call ? [
            'id' => (int) $call['id'],
            'status' => (string) $call['status'],
            'caller_role' => (string) $call['caller_role'],
            'admin_id' => (int) ($call['admin_id'] ?? 0),
            'admin_name' => (string) ($call['admin_name'] ?? 'Admin'),
            'phone' => (string) ($call['phone'] ?? ''),
            'direction' => ($call['caller_role'] ?? '') === 'admin' ? 'incoming' : 'outgoing',
            'offer_sdp' => !empty($call['offer_sdp']) ? json_decode((string) $call['offer_sdp'], true) : null,
            'offer_by' => (string) ($call['offer_by'] ?? ''),
            'answer_sdp' => !empty($call['answer_sdp']) ? json_decode((string) $call['answer_sdp'], true) : null,
            'answer_by' => (string) ($call['answer_by'] ?? ''),
            'caller_ice' => !empty($call['caller_ice']) ? json_decode((string) $call['caller_ice'], true) : [],
            'callee_ice' => !empty($call['callee_ice']) ? json_decode((string) $call['callee_ice'], true) : [],
            'started_at' => !empty($call['started_at']) ? date('c', strtotime((string) $call['started_at'])) : null,
            'created_at' => date('h:i A', strtotime((string) $call['created_at'])),
        ] : null,
    ]);
    $conn->close();
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['call_action'] ?? '') !== '') {
    header('Content-Type: application/json; charset=utf-8');

    $callAction = (string) ($_POST['call_action'] ?? '');
    $callId = (int) ($_POST['call_id'] ?? 0);

    if ($callAction === 'start') {
        $onlineAdminId = getOnlineAdminId($conn);
        if ($onlineAdminId <= 0) {
            echo json_encode([
                'success' => false,
                'error' => 'No admin is online right now.',
            ]);
            $conn->close();
            exit();
        }

        $stmt = $conn->prepare("
            SELECT id
            FROM call_requests
            WHERE user_id = ? AND admin_id = ? AND status IN ('ringing', 'accepted')
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->bind_param("ii", $userid, $onlineAdminId);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        if ($existing) {
            echo json_encode([
                'success' => true,
                'call' => [
                    'id' => (int) $existing['id'],
                    'status' => 'ringing',
                ],
            ]);
            $conn->close();
            exit();
        }

        $stmt = $conn->prepare("
            INSERT INTO call_requests (user_id, admin_id, caller_role, status)
            VALUES (?, ?, 'user', 'ringing')
        ");
        $stmt->bind_param("ii", $userid, $onlineAdminId);
        $ok = $stmt->execute();
        $newId = $stmt->insert_id;
        $stmt->close();

        echo json_encode([
            'success' => $ok,
            'call' => [
                'id' => (int) $newId,
                'status' => 'ringing',
            ],
        ]);
        $conn->close();
        exit();
    }

    if ($callAction === 'accept') {
        $stmt = $conn->prepare("
            UPDATE call_requests
            SET status = 'accepted', started_at = NOW()
            WHERE id = ? AND user_id = ?
        ");
        $stmt->bind_param("ii", $callId, $userid);
        $ok = $stmt->execute();
        $stmt->close();

        echo json_encode([
            'success' => $ok,
        ]);
        $conn->close();
        exit();
    }

    if ($callAction === 'signal') {
        $signalType = (string) ($_POST['signal_type'] ?? '');
        $payloadRaw = (string) ($_POST['payload'] ?? '');
        $payload = $payloadRaw !== '' ? json_decode($payloadRaw, true) : null;
        $ok = false;

        if ($signalType === 'offer') {
            $ok = updateCallSignalPayload($conn, $callId, 'offer_sdp', is_array($payload) ? $payload : null, 'user');
        } elseif ($signalType === 'answer') {
            $ok = updateCallSignalPayload($conn, $callId, 'answer_sdp', is_array($payload) ? $payload : null, 'user');
        } elseif ($signalType === 'ice') {
            $field = (string) ($_POST['ice_role'] ?? '') === 'caller' ? 'caller_ice' : 'callee_ice';
            $ok = appendCallIceCandidates($conn, $callId, $field, is_array($payload) ? [$payload] : []);
        }

        echo json_encode([
            'success' => $ok,
        ]);
        $conn->close();
        exit();
    }

    if (in_array($callAction, ['decline', 'end', 'cancel'], true)) {
        $nextStatus = $callAction === 'decline' ? 'declined' : 'ended';
        $stmt = $conn->prepare("
            UPDATE call_requests
            SET status = ?
            WHERE id = ? AND user_id = ?
        ");
        $stmt->bind_param("sii", $nextStatus, $callId, $userid);
        $ok = $stmt->execute();
        $stmt->close();

        echo json_encode([
            'success' => $ok,
        ]);
        $conn->close();
        exit();
    }
}

if (isset($_GET['chat_action']) && $_GET['chat_action'] === 'fetch') {
    $markRead = (int) ($_GET['mark_read'] ?? 0) === 1;
    if ($markRead) {
        markUserConversationSeen($conn, $userid);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'messages' => buildUserChatPayload($conn, $userid),
        'unread_count' => getUserUnreadCount($conn, $userid),
    ]);
    $conn->close();
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['chat_action'] ?? '') === 'send') {
    header('Content-Type: application/json; charset=utf-8');

    $message = trim($_POST['message'] ?? '');
    if ($message === '') {
        echo json_encode([
            'success' => false,
            'error' => 'Message cannot be empty.',
        ]);
        $conn->close();
        exit();
    }

    $message = mb_substr($message, 0, 1000);
    $displayName = trim((string) ($user['fullname'] ?? ''));
    if ($displayName === '') {
        $displayName = (string) ($user['username'] ?? 'User');
    }

    $stmt = $conn->prepare("
        INSERT INTO admin_chat_messages (admin_id, admin_name, user_id, user_name, message, admin_seen, user_seen)
        VALUES (0, ?, ?, ?, ?, 0, 1)
    ");
    $stmt->bind_param("siss", $displayName, $userid, $displayName, $message);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to send message.',
        ]);
        $conn->close();
        exit();
    }

    echo json_encode([
        'success' => true,
        'messages' => buildUserChatPayload($conn, $userid),
        'unread_count' => getUserUnreadCount($conn, $userid),
    ]);
    $conn->close();
    exit();
}

$theme = in_array($user['theme'] ?? '', ['dark', 'light']) ? $user['theme'] : 'dark';

$package = null;
if (!empty($user['package_id'])) {
    $pkgStmt = $conn->prepare("SELECT * FROM package WHERE package_id = ?");
    $pkgStmt->bind_param("i", $user['package_id']);
    $pkgStmt->execute();
    $pkgResult = $pkgStmt->get_result();
    if ($pkgResult->num_rows > 0) {
        $package = $pkgResult->fetch_assoc();
    }
    $pkgStmt->close();
}

$currentMonthName = date('F');
$currentYear = date('Y');

$paymentStmt = $conn->prepare("SELECT admin_status, amount, payment_date FROM payments WHERE user_id = ? AND payment_month = ? AND payment_year = ? ORDER BY payment_date DESC LIMIT 1");
$paymentStmt->bind_param("iss", $userid, $currentMonthName, $currentYear);
$paymentStmt->execute();
$paymentResult = $paymentStmt->get_result();

$currentBillingStatus = "Unpaid";
$currentBillingAmount = $package['package_price'] ?? $user['package_price'] ?? 0;
$lastPaymentDate = null;
if ($paymentResult->num_rows > 0) {
    $paymentRow = $paymentResult->fetch_assoc();
    $currentBillingAmount = $paymentRow['amount'] ?? $currentBillingAmount;
    $lastPaymentDate = $paymentRow['payment_date'] ?? null;
    if (in_array(strtolower($paymentRow['admin_status']), ['accepted', 'paid'], true)) {
        $currentBillingStatus = "Paid";
    } else {
        $currentBillingStatus = ucfirst($paymentRow['admin_status']);
    }
}
$paymentStmt->close();

$billingDay = !empty($user['billing_date']) ? (int) date('d', strtotime($user['billing_date'])) : 1;
$todayDay = (int) date('d');
$connectionStatus = ($currentBillingStatus === 'Unpaid' && $todayDay > $billingDay) ? 'Disabled' : 'Active';

$selectedYear = isset($_GET['year']) ? (string) $_GET['year'] : date('Y');
$years = [];
for ($year = 2023; $year <= (int) date('Y'); $year++) {
    $years[] = (string) $year;
}

$historyStmt = $conn->prepare("SELECT payment_month, payment_year, amount, payment_date, admin_status FROM payments WHERE user_id = ? AND payment_year = ? ORDER BY FIELD(payment_month, 'January','February','March','April','May','June','July','August','September','October','November','December')");
$historyStmt->bind_param("is", $userid, $selectedYear);
$historyStmt->execute();
$historyResult = $historyStmt->get_result();

$notifStmt = $conn->prepare("SELECT message FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC");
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

$supportPhone = '';
$supportStmt = $conn->prepare("
    SELECT phone
    FROM admins
    WHERE phone IS NOT NULL AND phone <> ''
    ORDER BY admin_id ASC
    LIMIT 1
");
if ($supportStmt) {
    $supportStmt->execute();
    $supportResult = $supportStmt->get_result()->fetch_assoc();
    $supportPhone = (string) ($supportResult['phone'] ?? '');
    $supportStmt->close();
}

$conn->close();

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$statusClassMap = [
    'Paid' => 'status-paid',
    'Accepted' => 'status-paid',
    'Pending' => 'status-pending',
    'Rejected' => 'status-rejected',
    'Unpaid' => 'status-rejected',
    'Active' => 'status-paid',
    'Disabled' => 'status-rejected',
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>User Dashboard</title>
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
      --warning: #f4a629;
      --danger: #df5a64;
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

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", sans-serif;
      background:
        radial-gradient(circle at top left, rgba(45, 121, 207, 0.14), transparent 18%),
        radial-gradient(circle at bottom right, rgba(29, 156, 98, 0.10), transparent 18%),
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
      box-shadow: none;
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

    .brand-block strong {
      font-size: 18px;
      font-weight: 700;
    }

    .brand-block span {
      color: var(--muted);
      font-size: 13px;
    }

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

    .notification-menu .dropdown-item,
    .notification-menu .dropdown-item-text {
      color: var(--text);
      white-space: normal;
      padding: 12px 14px;
    }

    .support-chat-launcher {
      position: fixed;
      right: 24px;
      bottom: 24px;
      z-index: 1080;
      width: 62px;
      height: 62px;
      border: 0;
      border-radius: 50%;
      color: #fff;
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      box-shadow: 0 18px 35px rgba(24, 119, 242, 0.34);
      cursor: pointer;
      font-size: 28px;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .support-chat-badge {
      position: absolute;
      top: -4px;
      right: -2px;
      min-width: 20px;
      height: 20px;
      padding: 0 6px;
      border-radius: 999px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #ff5e6c;
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      box-shadow: 0 8px 16px rgba(255, 94, 108, 0.24);
    }

    .support-chat-launcher:hover {
      transform: translateY(-2px) scale(1.02);
      box-shadow: 0 22px 40px rgba(24, 119, 242, 0.42);
    }

    .support-chat-widget {
      position: fixed;
      right: 24px;
      bottom: 98px;
      z-index: 1081;
      width: min(360px, calc(100vw - 24px));
      height: min(520px, calc(100vh - 120px));
      display: flex;
      flex-direction: column;
      border-radius: 24px;
      overflow: hidden;
      background: var(--panel);
      border: 1px solid var(--border);
      box-shadow: var(--shadow);
      transform: translateY(18px) scale(0.96);
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.2s ease, transform 0.2s ease;
    }

    .support-chat-widget.open {
      opacity: 1;
      transform: translateY(0) scale(1);
      pointer-events: auto;
    }

    .support-chat-header {
      padding: 16px 18px;
      color: #fff;
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
    }

    .support-chat-meta {
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 0;
    }

    .support-chat-avatar {
      width: 42px;
      height: 42px;
      border-radius: 50%;
      display: grid;
      place-items: center;
      background: rgba(255, 255, 255, 0.18);
      font-weight: 700;
      letter-spacing: 0.04em;
      flex: 0 0 auto;
    }

    .support-chat-meta strong,
    .support-chat-meta span {
      display: block;
    }

    .support-chat-meta strong {
      font-size: 16px;
    }

    .support-chat-meta span {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.82);
    }

    .support-chat-close {
      width: 38px;
      height: 38px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.16);
      color: #fff;
      font-size: 22px;
      cursor: pointer;
    }

    .support-chat-body {
      flex: 1;
      padding: 16px;
      overflow-y: auto;
      background:
        radial-gradient(circle at top, rgba(45, 121, 207, 0.08), transparent 34%),
        linear-gradient(180deg, color-mix(in srgb, var(--panel-soft) 92%, #ffffff 8%) 0%, var(--bg) 100%);
    }

    .support-chat-empty {
      height: 100%;
      display: grid;
      place-items: center;
      text-align: center;
      color: var(--muted);
      line-height: 1.7;
      padding: 24px;
    }

    .support-chat-message {
      display: flex;
      margin-bottom: 14px;
    }

    .support-chat-message.self {
      justify-content: flex-end;
    }

    .support-chat-bubble {
      max-width: 82%;
      padding: 12px 14px 10px;
      border-radius: 18px 18px 18px 6px;
      background: color-mix(in srgb, var(--panel-soft) 85%, #ffffff 15%);
      border: 1px solid var(--border);
      box-shadow: 0 12px 24px rgba(17, 37, 63, 0.08);
    }

    .support-chat-message.self .support-chat-bubble {
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      color: #fff;
      border-color: transparent;
      border-radius: 18px 18px 6px 18px;
    }

    .support-chat-info {
      display: flex;
      gap: 8px;
      margin-bottom: 6px;
      font-size: 12px;
      color: var(--muted);
    }

    .support-chat-message.self .support-chat-info {
      color: rgba(255, 255, 255, 0.8);
    }

    .support-chat-author {
      font-weight: 700;
    }

    .support-chat-text {
      margin: 0;
      line-height: 1.6;
      white-space: pre-wrap;
      word-break: break-word;
      font-size: 14px;
    }

    .support-chat-form {
      padding: 14px;
      background: var(--panel);
      border-top: 1px solid var(--border);
    }

    .support-chat-composer {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: 10px;
      align-items: end;
    }

    .support-chat-composer textarea {
      min-height: 48px;
      max-height: 120px;
      resize: vertical;
      border: 1px solid var(--border);
      border-radius: 18px;
      padding: 13px 14px;
      font: inherit;
      color: var(--text);
      background: var(--panel-soft);
      outline: none;
    }

    .support-chat-send {
      min-width: 88px;
      height: 48px;
      border: 0;
      border-radius: 16px;
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      color: #fff;
      font-weight: 700;
      cursor: pointer;
    }

    .support-chat-status {
      min-height: 18px;
      margin-top: 8px;
      font-size: 12px;
      color: var(--muted);
    }

    .call-overlay {
      position: fixed;
      inset: 0;
      z-index: 1200;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      background: rgba(7, 16, 32, 0.42);
      backdrop-filter: blur(16px);
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.2s ease;
    }

    .call-overlay.open {
      opacity: 1;
      pointer-events: auto;
    }

    .call-card {
      width: min(500px, calc(100vw - 32px));
      padding: 30px 24px 24px;
      border-radius: 30px;
      text-align: center;
      color: #fff;
      background:
        radial-gradient(circle at top, rgba(255, 255, 255, 0.10), transparent 32%),
        linear-gradient(160deg, #0f5dc8, #0a356e);
      box-shadow: 0 30px 70px rgba(8, 24, 48, 0.34);
      border: 1px solid rgba(255, 255, 255, 0.10);
    }

    .call-card.video-active {
      width: min(500px, calc(100vw - 32px));
    }

    .call-remote-video {
      display: none;
      width: min(320px, 100%);
      margin-top: 18px;
      border-radius: 20px;
      background: rgba(7, 16, 32, 0.42);
      aspect-ratio: 16 / 9;
      min-height: 180px;
      max-height: 220px;
      object-fit: contain;
      box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.08);
    }

    .call-card.video-active .call-remote-video {
      width: 100%;
      min-height: 320px;
      max-height: 68vh;
    }

    .call-card-avatar {
      width: 92px;
      height: 92px;
      margin: 0 auto 18px;
      border-radius: 50%;
      display: grid;
      place-items: center;
      background: rgba(255, 255, 255, 0.16);
      font-size: 28px;
      font-weight: 700;
      letter-spacing: 0.04em;
      box-shadow: 0 18px 32px rgba(5, 16, 33, 0.22);
    }

    .call-card h3 {
      margin: 0 0 8px;
      font-size: 28px;
    }

    .call-card p {
      margin: 0;
      color: rgba(255, 255, 255, 0.82);
      line-height: 1.65;
    }

    .call-status {
      margin-top: 18px;
      font-size: 13px;
      letter-spacing: 0.16em;
      text-transform: uppercase;
      color: rgba(255, 255, 255, 0.72);
    }

    .call-timer-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-top: 14px;
      padding: 10px 18px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.16);
      color: #fff;
      font-size: 22px;
      font-weight: 700;
      letter-spacing: 0.08em;
      box-shadow: 0 14px 24px rgba(5, 16, 33, 0.16);
    }

    .call-phone {
      margin-top: 16px;
      font-size: 18px;
      font-weight: 700;
    }

    .call-actions {
      display: flex;
      justify-content: center;
      align-items: center;
      flex-wrap: wrap;
      gap: 14px;
      margin-top: 28px;
    }

    .call-action-btn {
      min-width: 126px;
      height: 50px;
      border: 0;
      border-radius: 999px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 0 18px;
      line-height: 1;
      text-align: center;
      white-space: nowrap;
      color: #fff;
      font-weight: 700;
      font-size: 14px;
      cursor: pointer;
    }

    .call-action-btn.secondary {
      background: rgba(255, 255, 255, 0.14);
    }

    .call-action-btn.primary {
      background: #22c55e;
      box-shadow: 0 16px 28px rgba(34, 197, 94, 0.24);
    }

    .call-action-btn.danger {
      background: #ff5e6c;
      box-shadow: 0 16px 28px rgba(255, 94, 108, 0.24);
    }

    @media (max-width: 820px) {
      .call-card {
        width: min(96vw, 100%);
        padding: 24px 18px 20px;
      }

      .call-card.video-active {
        width: min(96vw, 100%);
      }

      .call-remote-video {
        width: 100%;
        min-height: 180px;
        max-height: 48vh;
      }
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
      grid-template-columns: 1.3fr 0.7fr;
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
      padding: 28px;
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
      letter-spacing: 0.3px;
    }

    .hero-card h1 {
      margin: 16px 0 10px;
      font-size: clamp(28px, 4vw, 42px);
      line-height: 1.1;
    }

    .hero-card p {
      margin: 0;
      max-width: 620px;
      color: rgba(255, 255, 255, 0.82);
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
      border: 1px solid rgba(255, 255, 255, 0.16);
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

    .summary-card {
      padding: 22px;
    }

    .summary-label {
      color: var(--muted);
      font-size: 13px;
      margin-bottom: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .summary-value {
      font-size: 28px;
      font-weight: 700;
      line-height: 1.1;
    }

    .summary-note {
      margin-top: 8px;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.6;
    }

    .status-pill {
      display: inline-flex;
      align-items: center;
      padding: 7px 12px;
      border-radius: 999px;
      font-size: 13px;
      font-weight: 700;
    }

    .status-paid {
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

    .dashboard-grid {
      display: grid;
      grid-template-columns: repeat(12, minmax(0, 1fr));
      gap: 20px;
    }

    .span-4 { grid-column: span 4; }
    .span-8 { grid-column: span 8; }
    .span-12 { grid-column: span 12; }

    .panel-card {
      padding: 24px;
    }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-bottom: 18px;
    }

    .panel-head h2 {
      margin: 0;
      font-size: 20px;
    }

    .panel-head p {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 14px;
    }

    .info-list {
      display: grid;
      gap: 14px;
    }

    .info-item {
      display: flex;
      justify-content: space-between;
      gap: 16px;
      padding: 14px 16px;
      border-radius: 18px;
      background: var(--panel-soft);
      border: 1px solid var(--border);
    }

    .info-item span {
      color: var(--muted);
      font-size: 13px;
    }

    .info-item strong {
      font-size: 15px;
      text-align: right;
      word-break: break-word;
    }

    .year-filter {
      min-width: 130px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
      color: var(--text);
      padding: 10px 12px;
    }

    .history-table {
      width: 100%;
      border-collapse: collapse;
      overflow: hidden;
    }

    .history-table thead th {
      font-size: 13px;
      font-weight: 700;
      color: var(--muted);
      padding: 0 0 14px;
      border-bottom: 1px solid var(--border);
    }

    .history-table tbody td {
      padding: 16px 0;
      border-bottom: 1px solid var(--border);
      vertical-align: middle;
    }

    .history-table tbody tr:last-child td {
      border-bottom: 0;
    }

    .amount {
      font-weight: 700;
    }

    .empty-row {
      text-align: center;
      color: var(--muted);
      padding: 28px 0;
    }

    @media (max-width: 992px) {
      .hero {
        grid-template-columns: 1fr;
      }

      .span-4,
      .span-8 {
        grid-column: span 12;
      }

      .topbar-inner {
        min-height: 72px;
      }

      .welcome-chip {
        display: none;
      }
    }

    @media (max-width: 640px) {
      body {
        padding-top: 78px;
      }

      .topbar-inner,
      .page-shell {
        width: min(100% - 16px, 1220px);
      }

      .topbar-actions {
        gap: 8px;
      }

      .logout-btn span,
      .menu-trigger span {
        display: none;
      }

      .panel-head {
        flex-direction: column;
        align-items: flex-start;
      }

      .info-item {
        flex-direction: column;
      }

      .history-table {
        min-width: 680px;
      }

      .support-chat-widget {
        right: 12px;
        bottom: 84px;
        width: calc(100vw - 24px);
        height: min(520px, calc(100vh - 110px));
      }

      .support-chat-launcher {
        right: 12px;
        bottom: 14px;
      }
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
        <strong>User Dashboard</strong>
        <span>Account overview, billing insights and service status</span>
      </div>
      <div class="topbar-actions">
        <div class="welcome-chip">Welcome, <?= h($user['fullname']) ?></div>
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

  <?php include 'app_drawer_user.php'; ?>

  <main class="page-shell">
    <section class="hero">
      <div class="hero-card">
        <span class="hero-kicker">Subscriber Portal</span>
        <h1><?= h($user['fullname']) ?></h1>
        <p>Track your current bill, review payment history, open account settings, and access support-related pages from one polished dashboard.</p>
        <div class="hero-actions">
          <a href="submit_payment.php" class="hero-btn primary"><i class="bi bi-credit-card me-2"></i>Submit Payment</a>
          <a href="user_profile.php" class="hero-btn"><i class="bi bi-person-circle me-2"></i>View Profile</a>
          <a href="print_user_bill.php?id=<?= (int) $user['userid'] ?>&month=<?= urlencode($currentMonthName) ?>&year=<?= urlencode($currentYear) ?>&print=1" target="_blank" class="hero-btn"><i class="bi bi-printer me-2"></i>Print Bill</a>
        </div>
      </div>
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-label">Current Bill Status</div>
          <div class="summary-value"><?= h($currentBillingStatus) ?></div>
          <div class="summary-note">
            <span class="status-pill <?= h($statusClassMap[$currentBillingStatus] ?? 'status-pending') ?>"><?= h($currentBillingStatus) ?></span>
          </div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Connection Status</div>
          <div class="summary-value"><?= h($connectionStatus) ?></div>
          <div class="summary-note">Billing date: <?= !empty($user['billing_date']) ? h(date('d M', strtotime($user['billing_date']))) : 'N/A' ?></div>
        </div>
        <div class="summary-card">
          <div class="summary-label">Current Package</div>
          <div class="summary-value"><?= h($package['package_name'] ?? $user['package_name'] ?? 'Not assigned') ?></div>
          <div class="summary-note">Monthly charge: BDT <?= number_format((float) $currentBillingAmount, 2) ?></div>
        </div>
      </div>
    </section>

    <section class="dashboard-grid">
      <div class="panel-card span-4">
        <div class="panel-head">
          <div>
            <h2>Account Snapshot</h2>
            <p>Essential user information and service details.</p>
          </div>
        </div>
        <div class="info-list">
          <div class="info-item">
            <span>Username</span>
            <strong><?= h($user['username']) ?></strong>
          </div>
          <div class="info-item">
            <span>Phone Number</span>
            <strong><?= h($user['phone_number']) ?></strong>
          </div>
          <div class="info-item">
            <span>Location</span>
            <strong><?= h($user['location']) ?></strong>
          </div>
          <div class="info-item">
            <span>Connection Date</span>
            <strong><?= !empty($user['connection_date']) ? h(date('d M Y', strtotime($user['connection_date']))) : 'N/A' ?></strong>
          </div>
          <div class="info-item">
            <span>Billing Date</span>
            <strong><?= !empty($user['billing_date']) ? h(date('d M Y', strtotime($user['billing_date']))) : 'N/A' ?></strong>
          </div>
        </div>
      </div>

      <div class="panel-card span-8">
        <div class="panel-head">
          <div>
            <h2>Billing Overview</h2>
            <p>Current month account status with quick payment context.</p>
          </div>
        </div>
        <div class="info-list">
          <div class="info-item">
            <span>Current Month</span>
            <strong><?= h($currentMonthName) ?> <?= h($currentYear) ?></strong>
          </div>
          <div class="info-item">
            <span>Billing Status</span>
            <strong><span class="status-pill <?= h($statusClassMap[$currentBillingStatus] ?? 'status-pending') ?>"><?= h($currentBillingStatus) ?></span></strong>
          </div>
          <div class="info-item">
            <span>Current Charge</span>
            <strong>BDT <?= number_format((float) $currentBillingAmount, 2) ?></strong>
          </div>
          <div class="info-item">
            <span>Last Payment Date</span>
            <strong><?= $lastPaymentDate ? h($lastPaymentDate) : 'No payment found for this month' ?></strong>
          </div>
        </div>
      </div>

      <div class="panel-card span-12">
        <div class="panel-head">
          <div>
            <h2>Payment History</h2>
            <p>Review payment activity by year and track approval status month by month.</p>
          </div>
          <form method="GET">
            <select name="year" class="year-filter" onchange="this.form.submit()">
              <?php foreach ($years as $year): ?>
                <option value="<?= h($year) ?>" <?= $selectedYear === $year ? 'selected' : '' ?>><?= h($year) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>
        <div class="table-responsive">
          <table class="history-table">
            <thead>
              <tr>
                <th>Month</th>
                <th>Year</th>
                <th>Amount</th>
                <th>Payment Date</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($historyResult->num_rows > 0): ?>
                <?php while ($row = $historyResult->fetch_assoc()): ?>
                  <?php
                  $historyStatus = ucfirst(strtolower((string) $row['admin_status']));
                  $historyClass = $statusClassMap[$historyStatus] ?? 'status-pending';
                  ?>
                  <tr>
                    <td><?= h($row['payment_month']) ?></td>
                    <td><?= h($row['payment_year']) ?></td>
                    <td class="amount">BDT <?= number_format((float) $row['amount'], 2) ?></td>
                    <td><?= h($row['payment_date']) ?></td>
                    <td><span class="status-pill <?= h($historyClass) ?>"><?= h($row['admin_status']) ?></span></td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="empty-row">No payment history found for <?= h($selectedYear) ?>.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </main>

  <aside class="support-chat-widget" id="supportChatWidget" aria-hidden="true">
    <div class="support-chat-header">
      <div class="support-chat-meta">
        <div class="support-chat-avatar">CS</div>
        <div>
          <strong>Support Chat</strong>
          <span>Chat with admin support</span>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <button
          type="button"
          class="support-chat-close"
          id="supportChatCall"
          aria-label="Audio call"
          title="Audio call"
        >&#128222;</button>
        <button type="button" class="support-chat-close" id="supportChatClose" aria-label="Close chat">&times;</button>
      </div>
    </div>

    <div class="support-chat-body" id="supportChatMessages">
      <div class="support-chat-empty">Loading messages...</div>
    </div>

    <form class="support-chat-form" id="supportChatForm">
      <div class="support-chat-composer">
        <textarea id="supportChatInput" name="message" placeholder="Type a message..." maxlength="1000" required></textarea>
        <button type="submit" class="support-chat-send">Send</button>
      </div>
      <div class="support-chat-status" id="supportChatStatus"></div>
    </form>
  </aside>

  <div class="call-overlay" id="supportCallOverlay" aria-hidden="true">
    <div class="call-card" id="supportCallCard">
      <div class="call-card-avatar" id="supportCallAvatar">CS</div>
      <div class="call-status">Calling</div>
      <div class="call-timer-badge" id="supportCallTimer">00:00</div>
      <h3 id="supportCallName">Support Team</h3>
      <p id="supportCallMeta">Connecting voice call</p>
      <div class="call-phone" id="supportCallPhone">No support number</div>
      <video id="supportRemoteVideo" class="call-remote-video" autoplay playsinline></video>
      <div class="call-actions">
        <button type="button" class="call-action-btn primary" id="supportCallAcceptBtn" style="display:none;">Accept</button>
        <button type="button" class="call-action-btn secondary" id="supportCallShareBtn" style="display:none;">Share Screen</button>
        <button type="button" class="call-action-btn secondary" id="supportCallFullscreenBtn" style="display:none;">Fullscreen</button>
        <button type="button" class="call-action-btn secondary" id="supportCallMuteBtn">Mute</button>
        <button type="button" class="call-action-btn danger" id="supportCallEndBtn">End Call</button>
      </div>
    </div>
  </div>
  <audio id="supportRemoteAudio" autoplay playsinline></audio>

  <button type="button" class="support-chat-launcher" id="supportChatLauncher" aria-label="Open support chat">
    <i class="bi bi-chat-dots-fill"></i>
    <span class="support-chat-badge" id="supportChatBadge" style="display:none;">0</span>
  </button>

  <script>
    const notifIcon = document.getElementById('notificationDropdown');
    const notifCountBadge = document.getElementById('notifCount');
    const supportChatWidget = document.getElementById('supportChatWidget');
    const supportChatLauncher = document.getElementById('supportChatLauncher');
    const supportChatCall = document.getElementById('supportChatCall');
    const supportChatClose = document.getElementById('supportChatClose');
    const supportChatMessages = document.getElementById('supportChatMessages');
    const supportChatForm = document.getElementById('supportChatForm');
    const supportChatInput = document.getElementById('supportChatInput');
    const supportChatStatus = document.getElementById('supportChatStatus');
    const supportChatBadge = document.getElementById('supportChatBadge');
    const supportCallOverlay = document.getElementById('supportCallOverlay');
    const supportCallCard = document.getElementById('supportCallCard');
    const supportCallAvatar = document.getElementById('supportCallAvatar');
    const supportCallName = document.getElementById('supportCallName');
    const supportCallMeta = document.getElementById('supportCallMeta');
    const supportCallPhone = document.getElementById('supportCallPhone');
    const supportCallTimer = document.getElementById('supportCallTimer');
    const supportCallAcceptBtn = document.getElementById('supportCallAcceptBtn');
    const supportCallShareBtn = document.getElementById('supportCallShareBtn');
    const supportCallFullscreenBtn = document.getElementById('supportCallFullscreenBtn');
    const supportCallMuteBtn = document.getElementById('supportCallMuteBtn');
    const supportCallEndBtn = document.getElementById('supportCallEndBtn');
    const supportRemoteAudio = document.getElementById('supportRemoteAudio');
    const supportRemoteVideo = document.getElementById('supportRemoteVideo');
    const supportPhone = <?= json_encode($supportPhone) ?>;
    let supportCallMuted = false;
    let activeSupportCallId = 0;
    let supportPeerConnection = null;
    let supportLocalStream = null;
    let supportVideoSender = null;
    let supportLocalScreenStream = null;
    let supportRemoteMediaStream = null;
    let processedSupportCallerIce = 0;
    let processedSupportCalleeIce = 0;
    let supportTimerInterval = null;
    let supportElapsedSeconds = 0;
    let supportVideoExpanded = false;
    let supportRingAudioContext = null;
    let supportRingInterval = null;
    let supportAudioPrimed = false;
    const supportRtcConfig = { iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] };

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

    function escapeSupportHtml(value) {
      const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
      };

      return String(value).replace(/[&<>"']/g, function (match) {
        return map[match];
      });
    }

    function toggleSupportChat(forceOpen) {
      const shouldOpen = typeof forceOpen === 'boolean'
        ? forceOpen
        : !supportChatWidget.classList.contains('open');

      supportChatWidget.classList.toggle('open', shouldOpen);
      supportChatWidget.setAttribute('aria-hidden', shouldOpen ? 'false' : 'true');

      if (shouldOpen) {
        fetchSupportMessages(true, true);
        window.setTimeout(function () {
          supportChatInput.focus();
        }, 120);
      }
    }

    function resetSupportCallTimer() {
      if (supportTimerInterval) {
        window.clearInterval(supportTimerInterval);
        supportTimerInterval = null;
      }
      supportElapsedSeconds = 0;
      supportCallTimer.textContent = '00:00';
    }

    function renderSupportCallTimer() {
      const minutes = String(Math.floor(supportElapsedSeconds / 60)).padStart(2, '0');
      const seconds = String(supportElapsedSeconds % 60).padStart(2, '0');
      supportCallTimer.textContent = minutes + ':' + seconds;
    }

    function startSupportCallTimer(startedAtIso) {
      if (supportTimerInterval) {
        return;
      }
      if (startedAtIso) {
        const parsedDate = new Date(startedAtIso);
        supportElapsedSeconds = Number.isNaN(parsedDate.getTime())
          ? 0
          : Math.max(0, Math.floor((Date.now() - parsedDate.getTime()) / 1000));
      } else {
        supportElapsedSeconds = 0;
      }

      renderSupportCallTimer();
      supportTimerInterval = window.setInterval(function () {
        supportElapsedSeconds += 1;
        renderSupportCallTimer();
      }, 1000);
    }

    function setSupportVideoExpanded(expanded) {
      supportVideoExpanded = !!expanded;
      if (supportCallCard) {
        supportCallCard.classList.toggle('video-active', supportVideoExpanded);
      }
      if (supportCallFullscreenBtn) {
        supportCallFullscreenBtn.textContent = supportVideoExpanded ? 'Minimize' : 'Fullscreen';
      }
    }

    async function sendSupportCallSignal(callId, signalType, payload, iceRole) {
      const formData = new FormData();
      formData.append('call_action', 'signal');
      formData.append('call_id', String(callId));
      formData.append('signal_type', signalType);
      formData.append('payload', JSON.stringify(payload || null));
      if (iceRole) {
        formData.append('ice_role', iceRole);
      }

      await fetch('dashboard.php', {
        method: 'POST',
        body: formData,
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        }
      });
    }

    async function ensureSupportLocalMedia() {
      if (supportLocalStream) {
        return supportLocalStream;
      }

      supportLocalStream = await navigator.mediaDevices.getUserMedia({ audio: true, video: false });
      return supportLocalStream;
    }

    function cleanupSupportPeerConnection() {
      if (supportPeerConnection) {
        supportPeerConnection.ontrack = null;
        supportPeerConnection.onicecandidate = null;
        supportPeerConnection.close();
        supportPeerConnection = null;
      }
      if (supportLocalStream) {
        supportLocalStream.getTracks().forEach(function (track) {
          track.stop();
        });
        supportLocalStream = null;
      }
      if (supportRemoteAudio) {
        supportRemoteAudio.srcObject = null;
      }
      if (supportRemoteVideo) {
        supportRemoteVideo.pause();
        supportRemoteVideo.srcObject = null;
        supportRemoteVideo.style.display = 'none';
      }
      setSupportVideoExpanded(false);
      if (supportCallCard) {
        supportCallCard.classList.remove('video-active');
      }
      supportRemoteMediaStream = null;
      if (supportLocalScreenStream) {
        supportLocalScreenStream.getTracks().forEach(function (track) {
          track.stop();
        });
        supportLocalScreenStream = null;
      }
      supportVideoSender = null;
      if (supportCallShareBtn) {
        supportCallShareBtn.textContent = 'Share Screen';
        supportCallShareBtn.style.display = 'none';
      }
      if (supportCallFullscreenBtn) {
        supportCallFullscreenBtn.style.display = 'none';
      }
      processedSupportCallerIce = 0;
      processedSupportCalleeIce = 0;
    }

    function primeSupportAudio() {
      if (supportAudioPrimed) {
        return;
      }

      try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) {
          return;
        }

        if (!supportRingAudioContext) {
          supportRingAudioContext = new AudioContextClass();
        }

        if (supportRingAudioContext.state === 'suspended') {
          supportRingAudioContext.resume().catch(function () {});
        }

        const oscillator = supportRingAudioContext.createOscillator();
        const gain = supportRingAudioContext.createGain();
        gain.gain.value = 0.0001;
        oscillator.connect(gain);
        gain.connect(supportRingAudioContext.destination);
        oscillator.start();
        oscillator.stop(supportRingAudioContext.currentTime + 0.02);

        supportAudioPrimed = true;
      } catch (error) {
      }
    }

    function playSupportRingTone() {
      stopSupportRingTone();

      try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) {
          return;
        }

        if (!supportRingAudioContext) {
          supportRingAudioContext = new AudioContextClass();
        }

        if (supportRingAudioContext.state === 'suspended') {
          supportRingAudioContext.resume().catch(function () {});
        }

        supportRingInterval = window.setInterval(function () {
          if (!supportRingAudioContext) {
            return;
          }

          const firstOscillator = supportRingAudioContext.createOscillator();
          const secondOscillator = supportRingAudioContext.createOscillator();
          const gain = supportRingAudioContext.createGain();
          firstOscillator.type = 'sine';
          secondOscillator.type = 'sine';
          firstOscillator.frequency.value = 880;
          secondOscillator.frequency.value = 1046;
          gain.gain.value = 0.035;

          firstOscillator.connect(gain);
          secondOscillator.connect(gain);
          gain.connect(supportRingAudioContext.destination);

          firstOscillator.start();
          window.setTimeout(function () {
            secondOscillator.start();
          }, 160);

          window.setTimeout(function () {
            firstOscillator.stop();
            secondOscillator.stop();
          }, 620);
        }, 1400);
      } catch (error) {
      }
    }

    function stopSupportRingTone() {
      if (supportRingInterval) {
        window.clearInterval(supportRingInterval);
        supportRingInterval = null;
      }
    }

    async function ensureSupportPeerConnection(call, isCaller) {
      if (supportPeerConnection) {
        return supportPeerConnection;
      }

      const stream = await ensureSupportLocalMedia();
      supportPeerConnection = new RTCPeerConnection(supportRtcConfig);
      supportRemoteMediaStream = new MediaStream();
      stream.getTracks().forEach(function (track) {
        supportPeerConnection.addTrack(track, stream);
      });
      supportVideoSender = supportPeerConnection.addTransceiver('video', { direction: 'sendrecv' }).sender;
      supportPeerConnection.ontrack = function (event) {
        const incomingStream = event.streams && event.streams[0] ? event.streams[0] : supportRemoteMediaStream;
        if (incomingStream && supportRemoteMediaStream !== incomingStream) {
          supportRemoteMediaStream = incomingStream;
        }

        if (event.track.kind === 'video' && supportRemoteVideo) {
          if (supportRemoteMediaStream && !supportRemoteMediaStream.getVideoTracks().includes(event.track)) {
            supportRemoteMediaStream.addTrack(event.track);
          }
          supportRemoteVideo.srcObject = supportRemoteMediaStream;
          supportRemoteVideo.style.display = 'block';
          if (supportCallFullscreenBtn) {
            supportCallFullscreenBtn.style.display = 'inline-flex';
          }
          setSupportVideoExpanded(false);
          supportRemoteVideo.play().catch(function () {});
          event.track.onended = function () {
            supportRemoteVideo.pause();
            supportRemoteVideo.srcObject = null;
            supportRemoteVideo.style.display = 'none';
            if (supportCallFullscreenBtn) {
              supportCallFullscreenBtn.style.display = 'none';
            }
            setSupportVideoExpanded(false);
          };
          return;
        }

        if (supportRemoteMediaStream && !supportRemoteMediaStream.getAudioTracks().includes(event.track)) {
          supportRemoteMediaStream.addTrack(event.track);
        }
        supportRemoteAudio.srcObject = supportRemoteMediaStream;
        supportRemoteAudio.play().catch(function () {});
      };
      supportPeerConnection.onicecandidate = function (event) {
        if (event.candidate) {
          sendSupportCallSignal(call.id, 'ice', event.candidate.toJSON(), isCaller ? 'caller' : 'callee').catch(function () {});
        }
      };

      return supportPeerConnection;
    }

    async function ensureSupportVideoSender() {
      if (!supportPeerConnection) {
        return null;
      }

      if (supportVideoSender && supportPeerConnection.getSenders().includes(supportVideoSender)) {
        return supportVideoSender;
      }

      const transceiver = supportPeerConnection.addTransceiver('video', { direction: 'sendrecv' });
      supportVideoSender = transceiver.sender;
      return supportVideoSender;
    }

    async function renegotiateSupportCall(callId) {
      if (!supportPeerConnection || !callId) {
        return;
      }

      const offer = await supportPeerConnection.createOffer();
      await supportPeerConnection.setLocalDescription(offer);
      await sendSupportCallSignal(callId, 'offer', offer.toJSON ? offer.toJSON() : offer, null);
    }

    async function toggleSupportScreenShare() {
      if (!supportPeerConnection) {
        return;
      }

      await ensureSupportVideoSender();
      if (!supportVideoSender) {
        return;
      }

      if (supportLocalScreenStream) {
        await supportVideoSender.replaceTrack(null);
        supportLocalScreenStream.getTracks().forEach(function (track) {
          track.stop();
        });
        supportLocalScreenStream = null;
        supportCallShareBtn.textContent = 'Share Screen';
        await renegotiateSupportCall(activeSupportCallId);
        return;
      }

      try {
        supportLocalScreenStream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
        const videoTrack = supportLocalScreenStream.getVideoTracks()[0];
        if (!videoTrack) {
          return;
        }
        await supportVideoSender.replaceTrack(videoTrack);
        supportCallShareBtn.textContent = 'Stop Share';
        await renegotiateSupportCall(activeSupportCallId);
        videoTrack.onended = function () {
          if (supportVideoSender) {
            supportVideoSender.replaceTrack(null).catch(function () {});
          }
          if (supportLocalScreenStream) {
            supportLocalScreenStream.getTracks().forEach(function (track) {
              track.stop();
            });
            supportLocalScreenStream = null;
          }
          supportCallShareBtn.textContent = 'Share Screen';
          renegotiateSupportCall(activeSupportCallId).catch(function () {});
        };
      } catch (error) {
      }
    }

    async function applySupportRemoteIce(call, isCaller) {
      if (!supportPeerConnection) {
        return;
      }

      const list = isCaller ? (call.callee_ice || []) : (call.caller_ice || []);
      const processed = isCaller ? processedSupportCalleeIce : processedSupportCallerIce;
      for (let index = processed; index < list.length; index += 1) {
        try {
          await supportPeerConnection.addIceCandidate(list[index]);
        } catch (error) {
        }
      }

      if (isCaller) {
        processedSupportCalleeIce = list.length;
      } else {
        processedSupportCallerIce = list.length;
      }
    }

    async function startSupportAudioCall() {
      const phone = String(supportPhone || '').trim();
      if (!phone) {
        supportChatStatus.textContent = 'No support phone number is available right now.';
        return;
      }

      try {
        const formData = new FormData();
        formData.append('call_action', 'start');

        const response = await fetch('dashboard.php', {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const data = await response.json();

        if (!data.success) {
          throw new Error('Unable to start call.');
        }

        activeSupportCallId = Number((data.call && data.call.id) || 0);
        supportCallMuted = false;
        supportCallAvatar.textContent = 'CS';
        supportCallName.textContent = 'Support Team';
        supportCallMeta.textContent = 'Calling admin...';
        supportCallPhone.textContent = phone;
        resetSupportCallTimer();
        supportCallAcceptBtn.style.display = 'none';
        supportCallShareBtn.style.display = 'inline-flex';
        supportCallMuteBtn.textContent = 'Mute';
        supportCallMuteBtn.style.display = 'inline-flex';
        supportCallEndBtn.textContent = 'End Call';
        supportCallOverlay.classList.add('open');
        supportCallOverlay.setAttribute('aria-hidden', 'false');

        const pollResponse = await fetch('dashboard.php?call_action=poll', {
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const pollData = await pollResponse.json();
        const call = pollData.call || null;
        if (!call) {
          throw new Error('Call could not be initialized.');
        }

        const pc = await ensureSupportPeerConnection(call, true);
        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);
        await sendSupportCallSignal(call.id, 'offer', offer.toJSON ? offer.toJSON() : offer, null);
      } catch (error) {
        supportChatStatus.textContent = error.message || 'Failed to start call.';
      }
    }

    function closeSupportAudioCall() {
      supportCallOverlay.classList.remove('open');
      supportCallOverlay.setAttribute('aria-hidden', 'true');
      activeSupportCallId = 0;
      resetSupportCallTimer();
      cleanupSupportPeerConnection();
    }

    async function endSupportAudioCall() {
      if (!activeSupportCallId) {
        closeSupportAudioCall();
        return;
      }

      const formData = new FormData();
      const isIncomingRinging = supportCallAcceptBtn.style.display !== 'none';
      formData.append('call_action', isIncomingRinging ? 'decline' : 'end');
      formData.append('call_id', String(activeSupportCallId));

      try {
        await fetch('dashboard.php', {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
      } catch (error) {
      }

      closeSupportAudioCall();
    }

    async function pollSupportCallState() {
      try {
        const response = await fetch('dashboard.php?call_action=poll', {
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const data = await response.json();
        const call = data.call || null;

        if (!call || !activeSupportCallId || Number(call.id) !== Number(activeSupportCallId)) {
          if (!activeSupportCallId && call && call.direction === 'incoming' && call.status === 'ringing') {
            activeSupportCallId = Number(call.id);
            supportCallMuted = false;
            supportCallAvatar.textContent = 'AD';
            supportCallName.textContent = call.admin_name || 'Admin';
            supportCallMeta.textContent = 'Incoming call';
            supportCallPhone.textContent = call.phone || 'No phone number';
            supportCallAcceptBtn.style.display = 'inline-flex';
            supportCallShareBtn.style.display = 'none';
            supportCallMuteBtn.style.display = 'none';
            supportCallEndBtn.textContent = 'Decline';
            supportCallOverlay.classList.add('open');
            supportCallOverlay.setAttribute('aria-hidden', 'false');
          }
          return;
        }

        if (call.status === 'accepted') {
          supportCallAcceptBtn.style.display = 'none';
          supportCallShareBtn.style.display = 'inline-flex';
          supportCallMuteBtn.style.display = 'inline-flex';
          supportCallEndBtn.textContent = 'End Call';
          supportCallMeta.textContent = supportCallMuted ? 'Call muted' : 'Call connected';
          if (call.started_at) {
            startSupportCallTimer(call.started_at);
          } else if (!supportTimerInterval) {
            startSupportCallTimer();
          }
          const isCaller = call.direction === 'outgoing';
          const pc = await ensureSupportPeerConnection(call, isCaller);
          if (call.answer_sdp && call.answer_by === 'admin' && (!pc.currentRemoteDescription || pc.currentRemoteDescription.sdp !== call.answer_sdp.sdp)) {
            await pc.setRemoteDescription(new RTCSessionDescription(call.answer_sdp));
          }
          if (call.offer_sdp && call.offer_by === 'admin' && (!pc.currentRemoteDescription || pc.currentRemoteDescription.sdp !== call.offer_sdp.sdp)) {
            await pc.setRemoteDescription(new RTCSessionDescription(call.offer_sdp));
            const answer = await pc.createAnswer();
            await pc.setLocalDescription(answer);
            await sendSupportCallSignal(call.id, 'answer', answer.toJSON ? answer.toJSON() : answer, null);
          }
          await applySupportRemoteIce(call, isCaller);
          return;
        }

        if (call.status === 'declined') {
          supportCallMeta.textContent = 'Admin declined the call';
          window.setTimeout(function () {
            closeSupportAudioCall();
          }, 1200);
          return;
        }

        if (call.status === 'ended') {
          supportCallMeta.textContent = 'Call ended';
          window.setTimeout(function () {
            closeSupportAudioCall();
          }, 1200);
        }
      } catch (error) {
      }
    }

    function updateSupportUnreadBadge(unreadCount) {
      const count = Number(unreadCount || 0);
      if (!supportChatBadge) {
        return;
      }

      if (count > 0) {
        supportChatBadge.style.display = 'inline-flex';
        supportChatBadge.textContent = count > 9 ? '9+' : String(count);
      } else {
        supportChatBadge.style.display = 'none';
      }
    }

    function renderSupportMessages(messages) {
      if (!Array.isArray(messages) || messages.length === 0) {
        supportChatMessages.innerHTML = '<div class="support-chat-empty">No messages yet. Start the conversation with support from here.</div>';
        return;
      }

      supportChatMessages.innerHTML = messages.map(function (message) {
        const isSelf = Number(message.admin_id) === 0;

        return `
          <div class="support-chat-message ${isSelf ? 'self' : ''}">
            <div class="support-chat-bubble">
              <div class="support-chat-info">
                <span class="support-chat-author">${escapeSupportHtml(message.admin_name)}</span>
                <span>${escapeSupportHtml(message.created_at)}</span>
              </div>
              <p class="support-chat-text">${escapeSupportHtml(message.message)}</p>
            </div>
          </div>
        `;
      }).join('');

      supportChatMessages.scrollTop = supportChatMessages.scrollHeight;
    }

    async function fetchSupportMessages(quiet, markRead) {
      try {
        const response = await fetch('dashboard.php?chat_action=fetch&mark_read=' + (markRead ? '1' : '0'), {
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const data = await response.json();

        if (!data.success) {
          throw new Error('Unable to load messages.');
        }

        renderSupportMessages(data.messages || []);
        updateSupportUnreadBadge(data.unread_count || 0);

        if (!quiet) {
          supportChatStatus.textContent = 'Messages updated.';
          window.setTimeout(function () {
            supportChatStatus.textContent = '';
          }, 1500);
        }
      } catch (error) {
        if (!quiet) {
          supportChatStatus.textContent = 'Failed to load messages.';
        }
      }
    }

    supportChatLauncher.addEventListener('click', function () {
      primeSupportAudio();
      toggleSupportChat();
    });

    supportChatClose.addEventListener('click', function () {
      toggleSupportChat(false);
    });

    if (supportChatCall) {
      supportChatCall.addEventListener('click', function () {
        startSupportAudioCall();
      });
    }

    supportCallMuteBtn.addEventListener('click', function () {
      supportCallMuted = !supportCallMuted;
      if (supportLocalStream) {
        supportLocalStream.getAudioTracks().forEach(function (track) {
          track.enabled = !supportCallMuted;
        });
      }
      supportCallMuteBtn.textContent = supportCallMuted ? 'Unmute' : 'Mute';
      supportCallMeta.textContent = supportCallMuted ? 'Call muted' : 'Call connected';
    });

    supportCallShareBtn.addEventListener('click', function () {
      toggleSupportScreenShare();
    });

    supportCallFullscreenBtn.addEventListener('click', function () {
      if (!supportRemoteVideo || supportRemoteVideo.style.display === 'none') {
        return;
      }
      setSupportVideoExpanded(!supportVideoExpanded);
    });

    supportCallAcceptBtn.addEventListener('click', async function () {
      if (!activeSupportCallId) {
        return;
      }

      const formData = new FormData();
      formData.append('call_action', 'accept');
      formData.append('call_id', String(activeSupportCallId));

      try {
        await fetch('dashboard.php', {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const pollResponse = await fetch('dashboard.php?call_action=poll', {
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const pollData = await pollResponse.json();
        const call = pollData.call || null;
        if (call) {
          startSupportCallTimer();
        }
        supportCallAcceptBtn.style.display = 'none';
        supportCallShareBtn.style.display = 'inline-flex';
        supportCallMuteBtn.style.display = 'inline-flex';
        supportCallEndBtn.textContent = 'End Call';
        supportCallMeta.textContent = 'Call connected';
      } catch (error) {
      }
    });

    supportCallEndBtn.addEventListener('click', function () {
      endSupportAudioCall();
    });

    supportChatForm.addEventListener('submit', async function (event) {
      event.preventDefault();

      const message = supportChatInput.value.trim();
      if (!message) {
        supportChatStatus.textContent = 'Write a message first.';
        return;
      }

      supportChatStatus.textContent = 'Sending...';

      try {
        const formData = new FormData();
        formData.append('chat_action', 'send');
        formData.append('message', message);

        const response = await fetch('dashboard.php', {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        const data = await response.json();

        if (!data.success) {
          throw new Error(data.error || 'Failed to send message.');
        }

        supportChatInput.value = '';
        renderSupportMessages(data.messages || []);
        updateSupportUnreadBadge(data.unread_count || 0);
        supportChatStatus.textContent = 'Message sent.';
        window.setTimeout(function () {
          supportChatStatus.textContent = '';
        }, 1500);
      } catch (error) {
        supportChatStatus.textContent = error.message || 'Failed to send message.';
      }
    });

    supportChatInput.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        supportChatForm.requestSubmit();
      }
    });

    fetchSupportMessages(true, false);
    window.setInterval(function () {
      fetchSupportMessages(true, supportChatWidget.classList.contains('open'));
      pollSupportCallState();
    }, 1000);

    window.addEventListener('click', primeSupportAudio);
    window.addEventListener('keydown', primeSupportAudio, { once: true });
  </script>
</body>
</html>
