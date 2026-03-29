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

function updateAdminOnlinePresence(mysqli $conn, int $adminId): void
{
    $sessionId = session_id();
    $stmt = $conn->prepare("
        SELECT id
        FROM admin_online_sessions
        WHERE admin_id = ? AND session_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("is", $adminId, $sessionId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    if ($existing) {
        $stmt = $conn->prepare("
            UPDATE admin_online_sessions
            SET last_active = NOW()
            WHERE id = ?
        ");
        $id = (int) $existing['id'];
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        return;
    }

    $stmt = $conn->prepare("
        INSERT INTO admin_online_sessions (admin_id, session_id, last_active)
        VALUES (?, ?, NOW())
    ");
    $stmt->bind_param("is", $adminId, $sessionId);
    $stmt->execute();
    $stmt->close();
}

function getAdminRelevantCall(mysqli $conn, int $adminId): ?array
{
    $stmt = $conn->prepare("
        SELECT
            c.id,
            c.user_id,
            c.admin_id,
            c.caller_role,
            c.status,
            c.offer_sdp,
            c.offer_by,
            c.answer_sdp,
            c.answer_by,
            c.caller_ice,
            c.callee_ice,
            c.started_at,
            c.created_at,
            u.fullname,
            u.username,
            u.phone_number
        FROM call_requests c
        JOIN users u ON u.userid = c.user_id
        WHERE (
            (c.caller_role = 'user' AND c.admin_id = ?)
            OR
            (c.caller_role = 'admin' AND c.admin_id = ?)
        )
          AND c.status IN ('ringing', 'accepted')
        ORDER BY
            CASE
                WHEN c.caller_role = 'user' AND c.status = 'ringing' THEN 0
                WHEN c.caller_role = 'admin' AND c.status = 'ringing' THEN 1
                ELSE 2
            END,
            c.id DESC
        LIMIT 1
    ");
    $stmt->bind_param("ii", $adminId, $adminId);
    $stmt->execute();
    $call = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    if (!$call) {
        return null;
    }

    return [
        'id' => (int) $call['id'],
        'user_id' => (int) $call['user_id'],
        'admin_id' => isset($call['admin_id']) ? (int) $call['admin_id'] : 0,
        'caller_role' => (string) $call['caller_role'],
        'status' => (string) $call['status'],
        'direction' => $call['caller_role'] === 'user' ? 'incoming' : 'outgoing',
        'offer_sdp' => $call['offer_sdp'] ? json_decode((string) $call['offer_sdp'], true) : null,
        'offer_by' => (string) ($call['offer_by'] ?? ''),
        'answer_sdp' => $call['answer_sdp'] ? json_decode((string) $call['answer_sdp'], true) : null,
        'answer_by' => (string) ($call['answer_by'] ?? ''),
        'caller_ice' => $call['caller_ice'] ? json_decode((string) $call['caller_ice'], true) : [],
        'callee_ice' => $call['callee_ice'] ? json_decode((string) $call['callee_ice'], true) : [],
        'started_at' => $call['started_at'] ? date('c', strtotime((string) $call['started_at'])) : null,
        'fullname' => (string) ($call['fullname'] ?? ''),
        'username' => (string) ($call['username'] ?? ''),
        'phone_number' => (string) ($call['phone_number'] ?? ''),
        'created_at' => date('h:i A', strtotime((string) $call['created_at'])),
    ];
}

function updateCallRequestStatus(mysqli $conn, int $callId, string $status): bool
{
    if ($callId <= 0) {
        return false;
    }

    if ($status === 'accepted') {
        $stmt = $conn->prepare("
            UPDATE call_requests
            SET status = ?, started_at = NOW()
            WHERE id = ?
        ");
        $stmt->bind_param("si", $status, $callId);
    } else {
        $stmt = $conn->prepare("
            UPDATE call_requests
            SET status = ?
            WHERE id = ?
        ");
        $stmt->bind_param("si", $status, $callId);
    }
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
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

function isUserOnline(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare("
        SELECT 1
        FROM online_users
        WHERE user_id = ?
          AND last_active > (NOW() - INTERVAL 2 MINUTE)
        LIMIT 1
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $online = $stmt->get_result()->fetch_assoc() !== null;
    $stmt->close();

    return $online;
}

function buildUserChatList(mysqli $conn): array
{
    $users = [];
    $result = $conn->query("
        SELECT
            u.userid,
            u.username,
            u.fullname,
            u.phone_number,
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM online_users ou
                    WHERE ou.user_id = u.userid
                      AND ou.last_active > (NOW() - INTERVAL 5 MINUTE)
                ) THEN 1
                ELSE 0
            END AS is_online,
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM admin_chat_messages cm
                    WHERE cm.user_id = u.userid
                ) THEN 1
                ELSE 0
            END AS has_messages,
            COALESCE((
                SELECT COUNT(*)
                FROM admin_chat_messages m
                WHERE m.user_id = u.userid
                  AND m.admin_id = 0
                  AND m.admin_seen = 0
            ), 0) AS unread_count
        FROM users u
        ORDER BY fullname ASC, username ASC
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $displayName = trim((string) ($row['fullname'] ?? ''));
            if ($displayName === '') {
                $displayName = (string) ($row['username'] ?? 'User');
            }

            $users[] = [
                'userid' => (int) $row['userid'],
                'username' => (string) ($row['username'] ?? ''),
                'fullname' => $displayName,
                'phone_number' => (string) ($row['phone_number'] ?? ''),
                'is_online' => (int) ($row['is_online'] ?? 0) === 1,
                'has_messages' => (int) ($row['has_messages'] ?? 0) === 1,
                'unread_count' => (int) ($row['unread_count'] ?? 0),
            ];
        }
    }

    return $users;
}

function buildChatPayload(mysqli $conn, int $selectedUserId = 0): array
{
    $messages = [];

    if ($selectedUserId <= 0) {
        return $messages;
    }

    $chatStmt = $conn->prepare("
        SELECT id, admin_id, admin_name, user_id, user_name, message, created_at
        FROM admin_chat_messages
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 50
    ");
    $chatStmt->bind_param("i", $selectedUserId);
    $chatStmt->execute();
    $result = $chatStmt->get_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $messages[] = [
                'id' => (int) $row['id'],
                'admin_id' => (int) $row['admin_id'],
                'admin_name' => $row['admin_name'],
                'user_id' => isset($row['user_id']) ? (int) $row['user_id'] : 0,
                'user_name' => $row['user_name'] ?? '',
                'message' => $row['message'],
                'created_at' => date('h:i A', strtotime((string) $row['created_at'])),
            ];
        }
    }

    $chatStmt->close();

    return array_reverse($messages);
}

function markAdminConversationSeen(mysqli $conn, int $selectedUserId): void
{
    if ($selectedUserId <= 0) {
        return;
    }

    $stmt = $conn->prepare("
        UPDATE admin_chat_messages
        SET admin_seen = 1
        WHERE user_id = ? AND admin_id = 0
    ");
    $stmt->bind_param("i", $selectedUserId);
    $stmt->execute();
    $stmt->close();
}

function findChatUser(mysqli $conn, int $selectedUserId): ?array
{
    if ($selectedUserId <= 0) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT userid, username, fullname
        FROM users
        WHERE userid = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $selectedUserId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $user;
}

ensureAdminChatTable($conn);
ensureCallRequestsTable($conn);
ensureAdminOnlineTable($conn);
updateAdminOnlinePresence($conn, $adminId);

if (isset($_GET['call_action']) && $_GET['call_action'] === 'poll') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'call' => getAdminRelevantCall($conn, $adminId),
    ]);
    $conn->close();
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['call_action'] ?? '') !== '') {
    header('Content-Type: application/json; charset=utf-8');

    $callAction = (string) ($_POST['call_action'] ?? '');
    $callId = (int) ($_POST['call_id'] ?? 0);
    $targetUserId = (int) ($_POST['user_id'] ?? 0);

    if ($callAction === 'start') {
        if ($targetUserId <= 0 || !isUserOnline($conn, $targetUserId)) {
            echo json_encode([
                'success' => false,
                'error' => 'User is offline, so the call cannot ring.',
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
        $stmt->bind_param("ii", $targetUserId, $adminId);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        if ($existing) {
            echo json_encode([
                'success' => true,
                'call' => getAdminRelevantCall($conn, $adminId),
            ]);
            $conn->close();
            exit();
        }

        $stmt = $conn->prepare("
            INSERT INTO call_requests (user_id, admin_id, caller_role, status)
            VALUES (?, ?, 'admin', 'ringing')
        ");
        $stmt->bind_param("ii", $targetUserId, $adminId);
        $ok = $stmt->execute();
        $stmt->close();

        echo json_encode([
            'success' => $ok,
            'call' => $ok ? getAdminRelevantCall($conn, $adminId) : null,
        ]);
        $conn->close();
        exit();
    }

    if ($callAction === 'accept') {
        $ok = updateCallRequestStatus($conn, $callId, 'accepted');
        echo json_encode([
            'success' => $ok,
            'call' => getAdminRelevantCall($conn, $adminId),
        ]);
        $conn->close();
        exit();
    }

    if ($callAction === 'decline') {
        $ok = updateCallRequestStatus($conn, $callId, 'declined');
        echo json_encode([
            'success' => $ok,
        ]);
        $conn->close();
        exit();
    }

    if ($callAction === 'end') {
        $ok = updateCallRequestStatus($conn, $callId, 'ended');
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
            $ok = updateCallSignalPayload($conn, $callId, 'offer_sdp', is_array($payload) ? $payload : null, 'admin');
        } elseif ($signalType === 'answer') {
            $ok = updateCallSignalPayload($conn, $callId, 'answer_sdp', is_array($payload) ? $payload : null, 'admin');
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
}

if (isset($_GET['chat_action']) && $_GET['chat_action'] === 'fetch') {
    $selectedUserId = (int) ($_GET['user_id'] ?? 0);
    $markRead = (int) ($_GET['mark_read'] ?? 0) === 1;
    if ($markRead) {
        markAdminConversationSeen($conn, $selectedUserId);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'users' => buildUserChatList($conn),
        'messages' => buildChatPayload($conn, $selectedUserId),
        'selected_user_id' => $selectedUserId,
    ]);
    $conn->close();
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['chat_action'] ?? '') === 'send') {
    header('Content-Type: application/json; charset=utf-8');

    $message = trim($_POST['message'] ?? '');
    $selectedUserId = (int) ($_POST['user_id'] ?? 0);

    if ($message === '') {
        echo json_encode([
            'success' => false,
            'error' => 'Message cannot be empty.',
        ]);
        $conn->close();
        exit();
    }

    $chatUser = findChatUser($conn, $selectedUserId);
    if (!$chatUser) {
        echo json_encode([
            'success' => false,
            'error' => 'Select a user before sending a message.',
        ]);
        $conn->close();
        exit();
    }

    $message = mb_substr($message, 0, 1000);
    $chatInsert = $conn->prepare("
        INSERT INTO admin_chat_messages (admin_id, admin_name, user_id, user_name, message, admin_seen, user_seen)
        VALUES (?, ?, ?, ?, ?, 1, 0)
    ");
    $adminNameForChat = (string) ($_SESSION['admin_name'] ?? 'Admin');
    $chatUserName = trim((string) ($chatUser['fullname'] ?? ''));
    if ($chatUserName === '') {
        $chatUserName = (string) ($chatUser['username'] ?? 'User');
    }
    $chatInsert->bind_param("isiss", $adminId, $adminNameForChat, $selectedUserId, $chatUserName, $message);
    $ok = $chatInsert->execute();
    $chatInsert->close();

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
        'users' => buildUserChatList($conn),
        'messages' => buildChatPayload($conn, $selectedUserId),
        'selected_user_id' => $selectedUserId,
    ]);
    $conn->close();
    exit();
}

function getCount(mysqli $conn, string $sql): int
{
    $result = $conn->query($sql);
    if (!$result) {
        return 0;
    }

    $row = $result->fetch_assoc();
    return (int) ($row['total'] ?? 0);
}

$activeUsers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM online_users WHERE last_active > (NOW() - INTERVAL 5 MINUTE)"
);

$totalUsers = getCount($conn, "SELECT COUNT(*) AS total FROM users");
$totalEmployees = getCount($conn, "SELECT COUNT(*) AS total FROM admins");

$sql = "SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc() ?: [
    'admin_name' => 'Admin',
    'email' => '',
    'admin_category' => 'Not Set',
];
$stmt->close();

$notif_sql = "
    SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
    FROM payments p
    JOIN users u ON p.user_id = u.userid
    WHERE p.admin_status = 'Pending'
    ORDER BY p.payment_date DESC
";
$notif_result = $conn->query($notif_sql);
$pending_count = $notif_result ? $notif_result->num_rows : 0;

$currentMonth = date("F");
$currentYear = date("Y");

$earning_sql = "
    SELECT SUM(amount) AS total_income
    FROM payments
    WHERE payment_month = ? AND payment_year = ?
";
$earning_stmt = $conn->prepare($earning_sql);
$earning_stmt->bind_param("si", $currentMonth, $currentYear);
$earning_stmt->execute();
$earning_result = $earning_stmt->get_result()->fetch_assoc();
$monthly_income = (float) ($earning_result['total_income'] ?? 0);
$earning_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <title>Admin Dashboard</title>
  <style>
    :root {
      --bg: #eef4ff;
      --surface: #ffffff;
      --surface-soft: #f7faff;
      --primary: #163b65;
      --primary-strong: #0e2b4a;
      --accent: #28a745;
      --accent-soft: #eaf8ef;
      --warning: #ff8a00;
      --warning-soft: #fff1df;
      --danger: #dc3545;
      --danger-soft: #ffe8eb;
      --text: #152033;
      --muted: #64748b;
      --border: rgba(22, 59, 101, 0.10);
      --shadow: 0 20px 50px rgba(17, 37, 63, 0.10);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 12px;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.18), transparent 28%),
        linear-gradient(180deg, #f6f9ff 0%, var(--bg) 100%);
      color: var(--text);
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 50;
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 16px 28px;
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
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

    .title-group {
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .title-group span {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.76);
      letter-spacing: 0.03em;
    }

    .drawer-btn,
    .notification-toggle {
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

    .drawer-btn:hover,
    .notification-toggle:hover {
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

    .drawer-label {
      flex: 1;
    }

    .app-drawer a:hover {
      background: rgba(255, 255, 255, 0.10);
      padding-left: 30px;
    }

    .drawer-close {
      position: absolute;
      top: 18px;
      right: 18px;
      width: 40px;
      height: 40px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.14);
      color: #fff;
      font-size: 24px;
      cursor: pointer;
    }

    .page {
      max-width: 1280px;
      margin: 0 auto;
      padding: 28px 20px 40px;
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 1.7fr) minmax(280px, 1fr);
      gap: 22px;
      margin-bottom: 22px;
    }

    .hero-card,
    .panel,
    .stat-card {
      background: rgba(255, 255, 255, 0.96);
      border: 1px solid var(--border);
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 28px;
      background:
        linear-gradient(135deg, rgba(22, 59, 101, 0.98), rgba(30, 88, 144, 0.92)),
        #163b65;
      color: #fff;
      position: relative;
      overflow: hidden;
    }

    .hero-card::after {
      content: "";
      position: absolute;
      width: 240px;
      height: 240px;
      right: -70px;
      top: -85px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .eyebrow {
      display: inline-block;
      margin-bottom: 12px;
      padding: 7px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
      letter-spacing: 0.4px;
    }

    .hero-card h1 {
      margin: 0 0 10px;
      font-size: 32px;
      line-height: 1.2;
    }

    .hero-card p {
      margin: 0;
      max-width: 640px;
      color: rgba(255, 255, 255, 0.86);
      font-size: 15px;
      line-height: 1.7;
    }

    .hero-meta {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 22px;
    }

    .meta-chip {
      padding: 12px 14px;
      border-radius: 16px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.12);
      min-width: 150px;
    }

    .meta-chip span {
      display: block;
      font-size: 12px;
      color: rgba(255, 255, 255, 0.72);
      margin-bottom: 4px;
    }

    .meta-chip strong {
      font-size: 15px;
      font-weight: 700;
    }

    .income-panel {
      padding: 26px;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100%;
      background:
        radial-gradient(circle at top, rgba(40, 167, 69, 0.18), transparent 45%),
        var(--surface);
    }

    .income-circle {
      width: 210px;
      height: 210px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-direction: column;
      background: radial-gradient(circle at 30% 30%, #59d37a 0%, #28a745 45%, #167231 100%);
      color: #fff;
      text-align: center;
      box-shadow: 0 22px 40px rgba(40, 167, 69, 0.26);
    }

    .income-circle .label {
      font-size: 13px;
      letter-spacing: 0.3px;
      opacity: 0.90;
    }

    .income-circle .amount {
      margin: 10px 0 6px;
      font-size: 29px;
      font-weight: 800;
    }

    .income-circle small {
      font-size: 13px;
      opacity: 0.88;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 22px;
    }

    .stat-card {
      padding: 22px;
    }

    .stat-head {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      align-items: flex-start;
    }

    .stat-title {
      margin: 0 0 10px;
      color: var(--muted);
      font-size: 13px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.7px;
    }

    .stat-value {
      margin: 0;
      font-size: 34px;
      font-weight: 800;
      color: var(--text);
    }

    .stat-note {
      margin-top: 10px;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.5;
    }

    .stat-icon {
      width: 48px;
      height: 48px;
      border-radius: 16px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 22px;
      font-weight: 700;
    }

    .stat-card.primary .stat-icon { background: #e8f0fb; color: #1f5ea8; }
    .stat-card.success .stat-icon { background: var(--accent-soft); color: var(--accent); }
    .stat-card.warning .stat-icon { background: var(--warning-soft); color: var(--warning); }
    .stat-card.danger .stat-icon { background: var(--danger-soft); color: var(--danger); }

    .content-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.6fr) minmax(300px, 1fr);
      gap: 22px;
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
    }

    .panel-chip {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: #eef4ff;
      color: var(--primary);
      font-size: 12px;
      font-weight: 700;
      white-space: nowrap;
    }

    .panel h2 {
      margin: 0;
      font-size: 22px;
      color: var(--text);
    }

    .panel-subtitle {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 14px;
      line-height: 1.6;
    }

    .details-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    .detail-box {
      padding: 18px;
      border-radius: var(--radius-md);
      background: var(--surface-soft);
      border: 1px solid rgba(22, 59, 101, 0.08);
    }

    .detail-box span {
      display: block;
      font-size: 12px;
      color: var(--muted);
      margin-bottom: 6px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
    }

    .detail-box strong {
      display: block;
      font-size: 17px;
      color: var(--text);
      word-break: break-word;
    }

    .grid-actions {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 14px;
    }

    .action-btn {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 16px 18px;
      text-decoration: none;
      border-radius: var(--radius-md);
      color: #fff;
      font-weight: 700;
      background: linear-gradient(135deg, #245f9d, #163b65);
      box-shadow: 0 14px 24px rgba(22, 59, 101, 0.16);
      transition: transform 0.18s ease, box-shadow 0.18s ease;
      position: relative;
      overflow: hidden;
    }

    .action-btn::after {
      content: "";
      position: absolute;
      inset: auto -18px -30px auto;
      width: 86px;
      height: 86px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.10);
    }

    .action-btn:hover {
      transform: translateY(-3px);
      box-shadow: 0 18px 28px rgba(22, 59, 101, 0.22);
    }

    .action-btn span:last-child {
      width: 34px;
      height: 34px;
      border-radius: 12px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      opacity: 0.96;
      background: rgba(255, 255, 255, 0.14);
    }

    .action-btn.green { background: linear-gradient(135deg, #38b26b, #1d7d47); }
    .action-btn.orange { background: linear-gradient(135deg, #ffab3d, #f07a00); }
    .action-btn.purple { background: linear-gradient(135deg, #8165d6, #5641a6); }
    .action-btn.teal { background: linear-gradient(135deg, #1e9bb4, #11697f); }

    .notification {
      position: relative;
    }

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
      width: 340px;
      max-height: 340px;
      overflow-y: auto;
      padding: 8px;
      border-radius: 18px;
      background: #fff;
      border: 1px solid rgba(22, 59, 101, 0.12);
      box-shadow: 0 18px 36px rgba(17, 37, 63, 0.16);
      display: none;
    }

    .dropdown.show {
      display: block;
    }

    .dropdown a {
      display: block;
      padding: 12px 14px;
      border-radius: 12px;
      color: var(--text);
      text-decoration: none;
      font-size: 14px;
      line-height: 1.5;
    }

    .dropdown a:hover {
      background: var(--surface-soft);
    }

    .profile {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 14px;
      font-weight: 600;
    }

    .nav-pill {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 13px;
      font-weight: 700;
      color: #fff;
      white-space: nowrap;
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
      transition: background 0.2s ease, transform 0.2s ease;
    }

    .logout-btn:hover {
      background: #f05241;
      transform: translateY(-1px);
    }

    .chat-launcher {
      position: fixed;
      right: 24px;
      bottom: 24px;
      z-index: 140;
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

    .chat-launcher-badge {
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

    .chat-launcher:hover {
      transform: translateY(-2px) scale(1.02);
      box-shadow: 0 22px 40px rgba(24, 119, 242, 0.42);
    }

    .chat-widget {
      position: fixed;
      right: 0;
      bottom: 98px;
      z-index: 145;
      width: min(380px, 100vw);
      height: min(560px, calc(100vh - 140px));
      display: flex;
      flex-direction: column;
      border-radius: 24px 0 0 24px;
      overflow: hidden;
      background: rgba(255, 255, 255, 0.98);
      border: 1px solid rgba(22, 59, 101, 0.14);
      box-shadow: 0 28px 65px rgba(18, 42, 72, 0.24);
      transform: translateY(18px) scale(0.96);
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.2s ease, transform 0.2s ease;
    }

    .chat-widget.open {
      opacity: 1;
      transform: translateY(0) scale(1);
      pointer-events: auto;
    }

    .chat-header {
      padding: 18px 18px 16px;
      color: #fff;
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
    }

    .chat-header-info {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .chat-avatar {
      width: 42px;
      height: 42px;
      border-radius: 50%;
      display: grid;
      place-items: center;
      background: rgba(255, 255, 255, 0.18);
      font-weight: 700;
      letter-spacing: 0.04em;
    }

    .chat-header h3 {
      margin: 0 0 2px;
      font-size: 17px;
    }

    .chat-header p {
      margin: 0;
      color: rgba(255, 255, 255, 0.84);
      font-size: 13px;
    }

    .chat-close {
      width: 38px;
      height: 38px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.16);
      color: #fff;
      font-size: 22px;
      cursor: pointer;
    }

    .chat-body {
      flex: 1;
      padding: 16px;
      overflow-y: auto;
      background:
        radial-gradient(circle at top, rgba(24, 119, 242, 0.08), transparent 35%),
        linear-gradient(180deg, #f7fbff 0%, #eef5ff 100%);
    }

    .chat-layout {
      display: grid;
      grid-template-columns: 182px minmax(0, 1fr);
      min-height: 0;
      flex: 1;
    }

    .chat-sidebar {
      border-right: 1px solid rgba(22, 59, 101, 0.08);
      background: #fff;
      display: flex;
      flex-direction: column;
      min-height: 0;
    }

    .chat-search {
      padding: 14px 12px 10px;
      border-bottom: 1px solid rgba(22, 59, 101, 0.06);
    }

    .chat-filters {
      display: flex;
      align-items: center;
      gap: 6px;
      margin-bottom: 12px;
      padding: 6px;
      border-radius: 14px;
      background: #f3f7fc;
      border: 1px solid rgba(22, 59, 101, 0.08);
    }

    .chat-filter-btn {
      border: 0;
      flex: 1 1 0;
      min-height: 40px;
      border-radius: 10px;
      padding: 8px 10px;
      background: transparent;
      color: #5f7690;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      min-width: 0;
      text-align: center;
      transition: background 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
    }

    .chat-filter-btn span {
      display: block;
      width: 100%;
      line-height: 1.1;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .chat-filter-btn:hover {
      color: var(--primary);
      background: rgba(255, 255, 255, 0.72);
    }

    .chat-filter-btn.active {
      background: #fff;
      color: var(--primary);
      box-shadow: 0 3px 10px rgba(20, 61, 109, 0.10);
    }

    .chat-filter-btn:focus-visible {
      outline: 2px solid rgba(24, 119, 242, 0.28);
      outline-offset: 2px;
    }

    .chat-search input {
      width: 100%;
      padding: 11px 12px;
      border-radius: 14px;
      border: 1px solid rgba(22, 59, 101, 0.12);
      background: #f8fbff;
      outline: none;
      font: inherit;
    }

    .chat-search input:focus {
      border-color: rgba(24, 119, 242, 0.38);
      box-shadow: 0 0 0 4px rgba(24, 119, 242, 0.08);
    }

    .chat-user-list {
      flex: 1;
      overflow-y: auto;
      padding: 10px;
      display: grid;
      gap: 8px;
      align-content: start;
    }

    .chat-user-item {
      border: 0;
      width: 100%;
      padding: 10px 12px;
      border-radius: 16px;
      background: transparent;
      text-align: left;
      cursor: pointer;
      transition: background 0.18s ease, transform 0.18s ease;
    }

    .chat-user-item:hover {
      background: #f3f8ff;
      transform: translateY(-1px);
    }

    .chat-user-item.active {
      background: linear-gradient(135deg, rgba(24, 119, 242, 0.14), rgba(15, 93, 200, 0.10));
      box-shadow: inset 0 0 0 1px rgba(24, 119, 242, 0.10);
    }

    .chat-user-name {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
      line-height: 1.35;
    }

    .chat-user-username {
      display: block;
      margin-top: 2px;
      font-size: 11px;
      color: var(--muted);
    }

    .chat-main {
      min-width: 0;
      display: flex;
      flex-direction: column;
    }

    .chat-selected-user {
      padding: 12px 16px;
      background: rgba(255, 255, 255, 0.8);
      border-bottom: 1px solid rgba(22, 59, 101, 0.06);
      font-size: 13px;
      color: var(--muted);
    }

    .chat-selected-user strong {
      color: var(--text);
    }

    .chat-empty {
      height: 100%;
      display: grid;
      place-items: center;
      text-align: center;
      color: var(--muted);
      padding: 24px;
      line-height: 1.7;
    }

    .chat-message {
      display: flex;
      margin-bottom: 14px;
    }

    .chat-message.self {
      justify-content: flex-end;
    }

    .chat-bubble {
      max-width: 82%;
      padding: 12px 14px 10px;
      border-radius: 18px 18px 18px 6px;
      background: #fff;
      border: 1px solid rgba(22, 59, 101, 0.08);
      box-shadow: 0 12px 24px rgba(17, 37, 63, 0.08);
    }

    .chat-message.self .chat-bubble {
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      color: #fff;
      border-color: transparent;
      border-radius: 18px 18px 6px 18px;
    }

    .chat-meta {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 6px;
      font-size: 12px;
      color: var(--muted);
    }

    .chat-message.self .chat-meta {
      color: rgba(255, 255, 255, 0.78);
    }

    .chat-author {
      font-weight: 700;
    }

    .chat-text {
      margin: 0;
      line-height: 1.6;
      font-size: 14px;
      white-space: pre-wrap;
      word-break: break-word;
    }

    .chat-form {
      padding: 14px;
      background: #fff;
      border-top: 1px solid rgba(22, 59, 101, 0.08);
    }

    .chat-composer {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: 10px;
      align-items: end;
    }

    .chat-composer textarea {
      min-height: 48px;
      max-height: 120px;
      resize: vertical;
      border: 1px solid rgba(22, 59, 101, 0.14);
      border-radius: 18px;
      padding: 13px 14px;
      font: inherit;
      color: var(--text);
      background: #f8fbff;
      outline: none;
    }

    .chat-composer textarea:focus {
      border-color: rgba(24, 119, 242, 0.42);
      box-shadow: 0 0 0 4px rgba(24, 119, 242, 0.08);
    }

    .chat-send {
      min-width: 92px;
      height: 48px;
      border: 0;
      border-radius: 16px;
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      color: #fff;
      font-weight: 700;
      cursor: pointer;
      box-shadow: 0 14px 28px rgba(24, 119, 242, 0.24);
    }

    .chat-status {
      min-height: 18px;
      margin-top: 8px;
      font-size: 12px;
      color: var(--muted);
    }

    .chat-directory-note {
      padding: 14px 16px 16px;
      border-top: 1px solid rgba(22, 59, 101, 0.06);
      background: #fff;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.6;
    }

    .conversation-windows {
      position: fixed;
      right: 98px;
      bottom: 96px;
      z-index: 142;
      display: flex;
      flex-direction: row-reverse;
      align-items: flex-end;
      gap: 14px;
      max-width: calc(100vw - 120px);
      overflow-x: auto;
      padding: 10px 0 4px 10px;
    }

    .conversation-windows:empty,
    .conversation-dock:empty {
      display: none;
    }

    .chat-window {
      width: 320px;
      height: 420px;
      display: flex;
      flex-direction: column;
      border-radius: 22px 22px 12px 12px;
      overflow: hidden;
      background: rgba(255, 255, 255, 0.98);
      border: 1px solid rgba(22, 59, 101, 0.14);
      box-shadow: 0 24px 52px rgba(18, 42, 72, 0.20);
    }

    .chat-window-header {
      padding: 12px 14px;
      color: #fff;
      background: linear-gradient(135deg, #1877f2, #0f5dc8);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }

    .chat-window-user {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }

    .conversation-avatar {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      display: grid;
      place-items: center;
      background: linear-gradient(135deg, #2d8cff, #86bfff);
      color: #fff;
      font-weight: 700;
      font-size: 14px;
      box-shadow: 0 10px 24px rgba(24, 119, 242, 0.24);
      flex: 0 0 auto;
    }

    .conversation-meta {
      min-width: 0;
    }

    .conversation-meta strong,
    .conversation-meta span {
      display: block;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .conversation-meta strong {
      font-size: 14px;
    }

    .conversation-meta span {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.82);
    }

    .chat-window-actions {
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .chat-window-btn {
      width: 32px;
      height: 32px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.16);
      color: #fff;
      cursor: pointer;
      font-size: 18px;
    }

    .chat-window .chat-body {
      min-height: 0;
    }

    .conversation-dock {
      position: fixed;
      right: 98px;
      bottom: 24px;
      z-index: 141;
      display: flex;
      flex-direction: row-reverse;
      align-items: center;
      gap: 10px;
      max-width: calc(100vw - 120px);
      overflow-x: auto;
      padding-left: 10px;
    }

    .conversation-chip {
      position: relative;
      width: 56px;
      height: 56px;
      border: 0;
      padding: 0;
      border-radius: 50%;
      background: transparent;
      cursor: pointer;
    }

    .conversation-chip .conversation-avatar {
      width: 56px;
      height: 56px;
      font-size: 16px;
      border: 3px solid #fff;
    }

    .conversation-chip.active .conversation-avatar {
      box-shadow: 0 14px 28px rgba(24, 119, 242, 0.32);
      transform: translateY(-2px);
    }

    .conversation-chip-close {
      position: absolute;
      top: -2px;
      right: -2px;
      width: 20px;
      height: 20px;
      border: 0;
      border-radius: 50%;
      background: #102b49;
      color: #fff;
      font-size: 12px;
      cursor: pointer;
      display: grid;
      place-items: center;
      box-shadow: 0 6px 14px rgba(16, 43, 73, 0.24);
    }

    .presence-dot {
      width: 10px;
      height: 10px;
      border-radius: 50%;
      background: #c7d2e4;
      box-shadow: 0 0 0 3px rgba(199, 210, 228, 0.20);
      flex: 0 0 auto;
    }

    .presence-dot.online {
      background: #22c55e;
      box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.18);
    }

    .message-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 19px;
      height: 19px;
      padding: 0 6px;
      border-radius: 999px;
      background: #ff5e6c;
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      margin-left: auto;
      box-shadow: 0 8px 16px rgba(255, 94, 108, 0.22);
    }

    .chat-user-item.has-unread {
      background: rgba(255, 94, 108, 0.06);
      box-shadow: inset 0 0 0 1px rgba(255, 94, 108, 0.10);
    }

    .call-overlay {
      position: fixed;
      inset: 0;
      z-index: 500;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      background: rgba(9, 18, 34, 0.42);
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

      .call-remote-video {
        width: 100%;
        min-height: 180px;
        max-height: 48vh;
      }
    }

    @media (max-width: 1080px) {
      .hero,
      .content-grid {
        grid-template-columns: 1fr;
      }

      .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 720px) {
      .navbar {
        padding: 14px 16px;
        flex-wrap: wrap;
        gap: 12px;
      }

      .nav-right {
        width: 100%;
        justify-content: space-between;
      }

      .title {
        font-size: 20px;
      }

      .page {
        padding: 18px 14px 30px;
      }

      .hero-card,
      .panel,
      .stat-card {
        border-radius: 18px;
      }

      .hero-card h1 {
        font-size: 26px;
      }

      .stats-grid,
      .details-grid,
      .grid-actions {
        grid-template-columns: 1fr;
      }

      .dropdown {
        width: min(320px, calc(100vw - 30px));
        right: -30px;
      }

      .income-circle {
        width: 190px;
        height: 190px;
      }

      .chat-widget {
        right: 0;
        bottom: 84px;
        width: min(360px, calc(100vw - 8px));
        height: min(520px, calc(100vh - 110px));
        border-radius: 22px 0 0 22px;
      }

      .chat-launcher {
        right: 12px;
        bottom: 14px;
      }

      .chat-layout {
        grid-template-columns: 1fr;
      }

      .chat-sidebar {
        max-height: 170px;
        border-right: 0;
        border-bottom: 1px solid rgba(22, 59, 101, 0.08);
      }

      .conversation-windows,
      .conversation-dock {
        right: 12px;
        max-width: calc(100vw - 24px);
      }

      .conversation-windows {
        bottom: 84px;
      }

      .chat-window {
        width: min(320px, calc(100vw - 24px));
      }
    }
  </style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
    <div class="title-group">
      <div class="title">Admin Dashboard</div>
      <span>Control center for users, payments, chat and system tools</span>
    </div>
  </div>

  <div class="nav-right">
    <div class="notification">
      <button type="button" class="notification-toggle" onclick="toggleDropdown()">&#128276;</button>
      <?php if ($pending_count > 0): ?>
        <span class="badge"><?= $pending_count ?></span>
      <?php endif; ?>

      <div class="dropdown" id="notifDropdown">
        <?php if ($pending_count > 0): ?>
          <?php while ($row = $notif_result->fetch_assoc()): ?>
            <a href="payment_action.php">
              Payment pending: <?= htmlspecialchars($row['fullname']) ?>, <?= htmlspecialchars($row['payment_month']) ?> <?= htmlspecialchars($row['payment_year']) ?>
            </a>
          <?php endwhile; ?>
        <?php else: ?>
          <a href="#">No new notifications</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="profile">
      <span>Admin</span>
      <strong><?= htmlspecialchars($admin['admin_name']) ?></strong>
    </div>
    <div class="nav-pill"><?= htmlspecialchars($currentMonth . ' ' . $currentYear) ?></div>

    <form action="admin_logout.php" method="POST">
      <button type="submit" class="logout-btn">Logout</button>
    </form>
  </div>
</div>

<main class="page">
  <section class="hero">
    <div class="hero-card">
      <span class="eyebrow">Control Center</span>
      <h1>Welcome back, <?= htmlspecialchars($admin['admin_name']) ?></h1>
      <p>
        Your admin panel is now organized with a cleaner overview, quick access buttons,
        and live summary cards so you can track users, employees, notifications, and monthly income at a glance.
      </p>

      <div class="hero-meta">
        <div class="meta-chip">
          <span>Role</span>
          <strong><?= htmlspecialchars($admin['admin_category'] ?: 'Not Set') ?></strong>
        </div>
        <div class="meta-chip">
          <span>Email</span>
          <strong><?= htmlspecialchars($admin['email'] ?: 'No email') ?></strong>
        </div>
        <div class="meta-chip">
          <span>Month</span>
          <strong><?= htmlspecialchars($currentMonth . ' ' . $currentYear) ?></strong>
        </div>
      </div>
    </div>

    <div class="hero-card income-panel">
      <div class="income-circle">
        <div class="label">Monthly Income</div>
        <div class="amount">Tk <?= number_format($monthly_income, 2) ?></div>
        <small><?= htmlspecialchars($currentMonth) ?> collection</small>
      </div>
    </div>
  </section>

  <section class="stats-grid">
    <div class="stat-card primary">
      <div class="stat-head">
        <div>
          <p class="stat-title">Total Users</p>
          <p class="stat-value"><?= number_format($totalUsers) ?></p>
        </div>
        <div class="stat-icon">U</div>
      </div>
      <div class="stat-note">Registered users currently stored in the system.</div>
    </div>

    <div class="stat-card success">
      <div class="stat-head">
        <div>
          <p class="stat-title">Total Employee</p>
          <p class="stat-value"><?= number_format($totalEmployees) ?></p>
        </div>
        <div class="stat-icon">E</div>
      </div>
      <div class="stat-note">Employee entries counted from the admin and employee module.</div>
    </div>

    <div class="stat-card warning">
      <div class="stat-head">
        <div>
          <p class="stat-title">Active Users</p>
          <p class="stat-value"><?= number_format($activeUsers) ?></p>
        </div>
        <div class="stat-icon">A</div>
      </div>
      <div class="stat-note">Users active within the last 5 minutes.</div>
    </div>

    <div class="stat-card danger">
      <div class="stat-head">
        <div>
          <p class="stat-title">Pending Requests</p>
          <p class="stat-value"><?= number_format($pending_count) ?></p>
        </div>
        <div class="stat-icon">P</div>
      </div>
      <div class="stat-note">Payment requests waiting for your review.</div>
    </div>
  </section>

  <section class="content-grid">
    <div class="panel">
      <div class="panel-header">
        <div>
          <h2>Quick Actions</h2>
          <p class="panel-subtitle">Frequently used tools are grouped here for faster daily work.</p>
        </div>
        <span class="panel-chip">Most Used</span>
      </div>

      <div class="grid-actions">
        <a href="add_new_user.php" class="action-btn">
          <span>Add New User</span>
          <span>+</span>
        </a>
        <a href="view_user.php" class="action-btn teal">
          <span>View Users</span>
          <span>&#8250;</span>
        </a>
        <a href="add_package.php" class="action-btn orange">
          <span>Add Package</span>
          <span>+</span>
        </a>
        <a href="package_list.php" class="action-btn purple">
          <span>View Packages</span>
          <span>&#8250;</span>
        </a>
        <a href="all_payments.php" class="action-btn green">
          <span>All Payments</span>
          <span>&#8250;</span>
        </a>
        <a href="financial_management.php" class="action-btn orange">
          <span>Financial Management</span>
          <span>&#8250;</span>
        </a>
        <a href="employee_management.php" class="action-btn green">
          <span>Employee Management</span>
          <span>&#8250;</span>
        </a>
        <a href="manage_admin.php" class="action-btn purple">
          <span>Manage Admin</span>
          <span>&#8250;</span>
        </a>
        <a href="mikrotik_manage.php" class="action-btn teal">
          <span>Mikrotik Manage</span>
          <span>&#8250;</span>
        </a>
        <a href="manage_tv.php" class="action-btn purple">
          <span>Manage Live TV</span>
          <span>&#8250;</span>
        </a>
        <a href="database.php" class="action-btn">
          <span>Database</span>
          <span>&#8250;</span>
        </a>
        <a href="admin_settings.php" class="action-btn purple">
          <span>Settings</span>
          <span>&#8250;</span>
        </a>
        <a href="email_server_config.php" class="action-btn orange">
          <span>Email Server</span>
          <span>&#8250;</span>
        </a>
        <a href="api_generate.php" class="action-btn teal">
          <span>API Generate</span>
          <span>&#8250;</span>
        </a>
      </div>
    </div>

    <div class="panel">
      <div class="panel-header">
        <div>
          <h2>Admin Overview</h2>
          <p class="panel-subtitle">Your account information and current dashboard highlights.</p>
        </div>
        <span class="panel-chip">Live Snapshot</span>
      </div>

      <div class="details-grid">
        <div class="detail-box">
          <span>Admin Name</span>
          <strong><?= htmlspecialchars($admin['admin_name']) ?></strong>
        </div>
        <div class="detail-box">
          <span>Email Address</span>
          <strong><?= htmlspecialchars($admin['email'] ?: 'No email available') ?></strong>
        </div>
        <div class="detail-box">
          <span>Category</span>
          <strong><?= htmlspecialchars($admin['admin_category'] ?: 'Not Set') ?></strong>
        </div>
        <div class="detail-box">
          <span>Live Active Users</span>
          <strong><?= number_format($activeUsers) ?></strong>
        </div>
      </div>
    </div>
  </section>
</main>

<aside class="chat-widget" id="adminChatWidget" aria-hidden="true">
  <div class="chat-header">
    <div class="chat-header-info">
      <div class="chat-avatar">A</div>
      <div>
        <h3>Admin Chat</h3>
        <p>Search and select any user</p>
      </div>
    </div>
    <button type="button" class="chat-close" id="chatCloseBtn" aria-label="Close chat">&times;</button>
  </div>

  <div class="chat-layout">
    <aside class="chat-sidebar">
      <div class="chat-search">
        <div class="chat-filters" role="tablist" aria-label="Admin chat filters">
          <button type="button" class="chat-filter-btn active" data-chat-filter="message" role="tab" aria-selected="true">
            <span>Message</span>
          </button>
          <button type="button" class="chat-filter-btn" data-chat-filter="new" role="tab" aria-selected="false">
            <span>New Message</span>
          </button>
          <button type="button" class="chat-filter-btn" data-chat-filter="unread" role="tab" aria-selected="false">
            <span>Unread</span>
          </button>
        </div>
        <input type="text" id="chatUserSearch" placeholder="Search user">
      </div>
      <div class="chat-user-list" id="chatUserList">
        <div class="chat-empty">Loading users...</div>
      </div>
    </aside>
  </div>
  <div class="chat-directory-note">Pick any user to open a separate conversation bubble like Messenger.</div>
</aside>

<div class="conversation-windows" id="conversationWindows"></div>
<div class="conversation-dock" id="conversationDock"></div>
<div class="call-overlay" id="callOverlay" aria-hidden="true">
  <div class="call-card" id="callCard">
    <div class="call-card-avatar" id="callAvatar">U</div>
    <div class="call-status">Calling</div>
    <div class="call-timer-badge" id="callTimer">00:00</div>
    <h3 id="callName">User</h3>
    <p id="callMeta">Audio call interface</p>
    <div class="call-phone" id="callPhone">No phone number</div>
    <video id="remoteVideo" class="call-remote-video" autoplay playsinline></video>
    <div class="call-actions">
      <button type="button" class="call-action-btn primary" id="callAcceptBtn">Accept</button>
      <button type="button" class="call-action-btn secondary" id="callShareBtn" style="display:none;">Share Screen</button>
      <button type="button" class="call-action-btn secondary" id="callFullscreenBtn" style="display:none;">Fullscreen</button>
      <button type="button" class="call-action-btn secondary" id="callMuteBtn" style="display:none;">Mute</button>
      <button type="button" class="call-action-btn danger" id="callEndBtn">Decline</button>
    </div>
  </div>
</div>
<audio id="remoteAudio" autoplay playsinline></audio>
<button type="button" class="chat-launcher" id="chatLauncher" aria-label="Open admin chat">
  &#9993;
  <span class="chat-launcher-badge" id="chatLauncherBadge" style="display:none;">0</span>
</button>

<script>
function openDrawer() {
  document.getElementById("appDrawer").style.width = "290px";
}

function closeDrawer() {
  document.getElementById("appDrawer").style.width = "0";
}

function toggleDropdown() {
  document.getElementById("notifDropdown").classList.toggle("show");
}

const chatWidget = document.getElementById("adminChatWidget");
const chatLauncher = document.getElementById("chatLauncher");
const chatLauncherBadge = document.getElementById("chatLauncherBadge");
const chatCloseBtn = document.getElementById("chatCloseBtn");
const chatUserList = document.getElementById("chatUserList");
const chatUserSearch = document.getElementById("chatUserSearch");
const chatFilterButtons = Array.from(document.querySelectorAll("[data-chat-filter]"));
const conversationDock = document.getElementById("conversationDock");
const conversationWindows = document.getElementById("conversationWindows");
const callOverlay = document.getElementById("callOverlay");
const callCard = document.getElementById("callCard");
const callAvatar = document.getElementById("callAvatar");
const callName = document.getElementById("callName");
const callMeta = document.getElementById("callMeta");
const callPhone = document.getElementById("callPhone");
const callTimer = document.getElementById("callTimer");
const callAcceptBtn = document.getElementById("callAcceptBtn");
const callShareBtn = document.getElementById("callShareBtn");
const callFullscreenBtn = document.getElementById("callFullscreenBtn");
const callMuteBtn = document.getElementById("callMuteBtn");
const callEndBtn = document.getElementById("callEndBtn");
const remoteAudio = document.getElementById("remoteAudio");
const remoteVideo = document.getElementById("remoteVideo");
const currentAdminId = <?= json_encode($adminId) ?>;
let chatWasOpened = false;
let chatUsers = [];
let activeChatFilter = "message";
const openConversations = {};
const conversationOrder = [];
let callMuted = false;
let activeIncomingCall = null;
let ringAudioContext = null;
let ringInterval = null;
let audioPrimed = false;
let localStream = null;
let peerConnection = null;
let videoSender = null;
let localScreenStream = null;
let remoteMediaStream = null;
let processedCallerIce = 0;
let processedCalleeIce = 0;
let callTimerInterval = null;
let callElapsedSeconds = 0;
let callVideoExpanded = false;
const rtcConfig = { iceServers: [{ urls: "stun:stun.l.google.com:19302" }] };

function escapeHtml(value) {
  const map = {
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#039;"
  };

  return String(value).replace(/[&<>"']/g, function(match) {
    return map[match];
  });
}

function getInitials(name) {
  return String(name || "U")
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map(function(part) {
      return part.charAt(0).toUpperCase();
    })
    .join("") || "U";
}

function resetCallTimer() {
  if (callTimerInterval) {
    window.clearInterval(callTimerInterval);
    callTimerInterval = null;
  }
  callElapsedSeconds = 0;
  callTimer.textContent = "00:00";
}

function renderCallTimer() {
  const minutes = String(Math.floor(callElapsedSeconds / 60)).padStart(2, "0");
  const seconds = String(callElapsedSeconds % 60).padStart(2, "0");
  callTimer.textContent = minutes + ":" + seconds;
}

function startCallTimer(startedAtIso) {
  if (callTimerInterval) {
    return;
  }
  if (startedAtIso) {
    const parsedDate = new Date(startedAtIso);
    callElapsedSeconds = Number.isNaN(parsedDate.getTime())
      ? 0
      : Math.max(0, Math.floor((Date.now() - parsedDate.getTime()) / 1000));
  } else {
    callElapsedSeconds = 0;
  }

  renderCallTimer();
  callTimerInterval = window.setInterval(function() {
    callElapsedSeconds += 1;
    renderCallTimer();
  }, 1000);
}

function setCallVideoExpanded(expanded) {
  callVideoExpanded = !!expanded;
  if (callCard) {
    callCard.classList.toggle("video-active", callVideoExpanded);
  }
  if (callFullscreenBtn) {
    callFullscreenBtn.textContent = callVideoExpanded ? "Minimize" : "Fullscreen";
  }
}

async function sendCallSignal(callId, signalType, payload, iceRole) {
  const formData = new FormData();
  formData.append("call_action", "signal");
  formData.append("call_id", String(callId));
  formData.append("signal_type", signalType);
  formData.append("payload", JSON.stringify(payload || null));
  if (iceRole) {
    formData.append("ice_role", iceRole);
  }

  await fetch("admin_dashboard.php", {
    method: "POST",
    body: formData,
    headers: {
      "X-Requested-With": "XMLHttpRequest"
    }
  });
}

async function ensureLocalMedia() {
  if (localStream) {
    return localStream;
  }

  localStream = await navigator.mediaDevices.getUserMedia({ audio: true, video: false });
  return localStream;
}

function cleanupPeerConnection() {
  if (peerConnection) {
    peerConnection.ontrack = null;
    peerConnection.onicecandidate = null;
    peerConnection.close();
    peerConnection = null;
  }
  if (localStream) {
    localStream.getTracks().forEach(function(track) {
      track.stop();
    });
    localStream = null;
  }
  if (remoteAudio) {
    remoteAudio.srcObject = null;
  }
  if (remoteVideo) {
    remoteVideo.pause();
    remoteVideo.srcObject = null;
    remoteVideo.style.display = "none";
  }
  setCallVideoExpanded(false);
  remoteMediaStream = null;
  if (localScreenStream) {
    localScreenStream.getTracks().forEach(function(track) {
      track.stop();
    });
    localScreenStream = null;
  }
  videoSender = null;
  if (callShareBtn) {
    callShareBtn.textContent = "Share Screen";
    callShareBtn.style.display = "none";
  }
  if (callFullscreenBtn) {
    callFullscreenBtn.style.display = "none";
  }
  processedCallerIce = 0;
  processedCalleeIce = 0;
}

async function ensurePeerConnection(call, isCaller) {
  if (peerConnection) {
    return peerConnection;
  }

  const stream = await ensureLocalMedia();
  peerConnection = new RTCPeerConnection(rtcConfig);
  remoteMediaStream = new MediaStream();
  stream.getTracks().forEach(function(track) {
    peerConnection.addTrack(track, stream);
  });
  videoSender = peerConnection.addTransceiver("video", { direction: "sendrecv" }).sender;
  peerConnection.ontrack = function(event) {
    const incomingStream = event.streams && event.streams[0] ? event.streams[0] : remoteMediaStream;
    if (incomingStream && remoteMediaStream !== incomingStream) {
      remoteMediaStream = incomingStream;
    }

    if (event.track.kind === "video" && remoteVideo) {
      if (remoteMediaStream && !remoteMediaStream.getVideoTracks().includes(event.track)) {
        remoteMediaStream.addTrack(event.track);
      }
      remoteVideo.srcObject = remoteMediaStream;
      remoteVideo.style.display = "block";
      if (callFullscreenBtn) {
        callFullscreenBtn.style.display = "inline-flex";
      }
      setCallVideoExpanded(false);
      remoteVideo.play().catch(function() {});
      event.track.onended = function() {
        remoteVideo.pause();
        remoteVideo.srcObject = null;
        remoteVideo.style.display = "none";
        if (callFullscreenBtn) {
          callFullscreenBtn.style.display = "none";
        }
        setCallVideoExpanded(false);
      };
      return;
    }

    if (remoteAudio) {
      if (remoteMediaStream && !remoteMediaStream.getAudioTracks().includes(event.track)) {
        remoteMediaStream.addTrack(event.track);
      }
      remoteAudio.srcObject = remoteMediaStream;
      remoteAudio.play().catch(function() {});
    }
  };
  peerConnection.onicecandidate = function(event) {
    if (event.candidate) {
      sendCallSignal(call.id, "ice", event.candidate.toJSON(), isCaller ? "caller" : "callee").catch(function() {});
    }
  };

  return peerConnection;
}

async function ensureVideoSender() {
  if (!peerConnection) {
    return null;
  }

  if (videoSender && peerConnection.getSenders().includes(videoSender)) {
    return videoSender;
  }

  const transceiver = peerConnection.addTransceiver("video", { direction: "sendrecv" });
  videoSender = transceiver.sender;
  return videoSender;
}

async function renegotiateCall(callId) {
  if (!peerConnection || !callId) {
    return;
  }

  const offer = await peerConnection.createOffer();
  await peerConnection.setLocalDescription(offer);
  await sendCallSignal(callId, "offer", offer.toJSON ? offer.toJSON() : offer, null);
}

async function toggleScreenShare() {
  if (!peerConnection) {
    return;
  }

  await ensureVideoSender();
  if (!videoSender) {
    return;
  }

  if (localScreenStream) {
    await videoSender.replaceTrack(null);
    localScreenStream.getTracks().forEach(function(track) {
      track.stop();
    });
    localScreenStream = null;
    callShareBtn.textContent = "Share Screen";
    await renegotiateCall(activeIncomingCall ? activeIncomingCall.id : 0);
    return;
  }

  try {
    localScreenStream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
    const videoTrack = localScreenStream.getVideoTracks()[0];
    if (!videoTrack) {
      return;
    }
    await videoSender.replaceTrack(videoTrack);
    callShareBtn.textContent = "Stop Share";
    await renegotiateCall(activeIncomingCall ? activeIncomingCall.id : 0);
    videoTrack.onended = function() {
      if (videoSender) {
        videoSender.replaceTrack(null).catch(function() {});
      }
      if (localScreenStream) {
        localScreenStream.getTracks().forEach(function(track) {
          track.stop();
        });
        localScreenStream = null;
      }
      callShareBtn.textContent = "Share Screen";
      renegotiateCall(activeIncomingCall ? activeIncomingCall.id : 0).catch(function() {});
    };
  } catch (error) {
  }
}

async function applyRemoteIceCandidates(call, isCaller) {
  if (!peerConnection) {
    return;
  }

  const list = isCaller ? (call.callee_ice || []) : (call.caller_ice || []);
  const processed = isCaller ? processedCalleeIce : processedCallerIce;
  for (let index = processed; index < list.length; index += 1) {
    try {
      await peerConnection.addIceCandidate(list[index]);
    } catch (error) {
    }
  }

  if (isCaller) {
    processedCalleeIce = list.length;
  } else {
    processedCallerIce = list.length;
  }
}

function getUserById(userId) {
  return chatUsers.find(function(user) {
    return Number(user.userid) === Number(userId);
  }) || null;
}

function primeAudio() {
  if (audioPrimed) {
    return;
  }

  try {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) {
      return;
    }

    if (!ringAudioContext) {
      ringAudioContext = new AudioContextClass();
    }

    if (ringAudioContext.state === "suspended") {
      ringAudioContext.resume().catch(function() {});
    }

    const oscillator = ringAudioContext.createOscillator();
    const gain = ringAudioContext.createGain();
    gain.gain.value = 0.0001;
    oscillator.connect(gain);
    gain.connect(ringAudioContext.destination);
    oscillator.start();
    oscillator.stop(ringAudioContext.currentTime + 0.02);

    audioPrimed = true;
  } catch (error) {
  }
}

function getTotalUnreadCount() {
  return chatUsers.reduce(function(total, user) {
    return total + Number(user.unread_count || 0);
  }, 0);
}

function updateChatLauncherBadge() {
  const unreadCount = getTotalUnreadCount();
  if (!chatLauncherBadge) {
    return;
  }

  if (unreadCount > 0) {
    chatLauncherBadge.style.display = "inline-flex";
    chatLauncherBadge.textContent = unreadCount > 9 ? "9+" : String(unreadCount);
  } else {
    chatLauncherBadge.style.display = "none";
  }
}

async function startAudioCall(userId, phoneNumber, label) {
  const cleanNumber = String(phoneNumber || "").trim();
  if (!cleanNumber) {
    window.alert("No phone number is available for " + (label || "this user") + ".");
    return;
  }

  const formData = new FormData();
  formData.append("call_action", "start");
  formData.append("user_id", String(userId));

  try {
    const response = await fetch("admin_dashboard.php", {
      method: "POST",
      body: formData,
      headers: {
        "X-Requested-With": "XMLHttpRequest"
      }
    });
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Failed to start call.");
    }

    activeIncomingCall = data.call || null;
    callMuted = false;
    resetCallTimer();
    callAvatar.textContent = getInitials(label || "User");
    callName.textContent = label || "User";
    callMeta.textContent = "Calling user...";
    callPhone.textContent = cleanNumber;
    callAcceptBtn.style.display = "none";
    callShareBtn.style.display = "inline-flex";
    callMuteBtn.textContent = "Mute";
    callMuteBtn.style.display = "inline-flex";
    callEndBtn.textContent = "End Call";
    callOverlay.classList.add("open");
    callOverlay.setAttribute("aria-hidden", "false");

    const pc = await ensurePeerConnection(activeIncomingCall, true);
    const offer = await pc.createOffer();
    await pc.setLocalDescription(offer);
    await sendCallSignal(activeIncomingCall.id, "offer", offer.toJSON ? offer.toJSON() : offer, null);
  } catch (error) {
    window.alert(error.message || "Failed to start call.");
  }
}

function closeAudioCall() {
  callOverlay.classList.remove("open");
  callOverlay.setAttribute("aria-hidden", "true");
  stopRingTone();
  resetCallTimer();
  cleanupPeerConnection();
  activeIncomingCall = null;
}

function playRingTone() {
  stopRingTone();

  try {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) {
      return;
    }

    if (!ringAudioContext) {
      ringAudioContext = new AudioContextClass();
    }

    if (ringAudioContext.state === "suspended") {
      ringAudioContext.resume().catch(function() {});
    }

    ringInterval = window.setInterval(function() {
      if (!ringAudioContext) {
        return;
      }

      const firstOscillator = ringAudioContext.createOscillator();
      const secondOscillator = ringAudioContext.createOscillator();
      const gain = ringAudioContext.createGain();
      firstOscillator.type = "sine";
      secondOscillator.type = "sine";
      firstOscillator.frequency.value = 880;
      secondOscillator.frequency.value = 1046;
      gain.gain.value = 0.035;

      firstOscillator.connect(gain);
      secondOscillator.connect(gain);
      gain.connect(ringAudioContext.destination);

      firstOscillator.start();
      window.setTimeout(function() {
        secondOscillator.start();
      }, 160);

      window.setTimeout(function() {
        firstOscillator.stop();
        secondOscillator.stop();
      }, 620);
    }, 1400);
  } catch (error) {
  }
}

function stopRingTone() {
  if (ringInterval) {
    window.clearInterval(ringInterval);
    ringInterval = null;
  }
}

function showIncomingCall(call) {
  activeIncomingCall = call;
  callMuted = false;
  resetCallTimer();
  callAvatar.textContent = getInitials(call.fullname || call.username || "User");
  callName.textContent = call.fullname || call.username || "User";
  callMeta.textContent = "Incoming call";
  callPhone.textContent = call.phone_number || "No phone number";
  callAcceptBtn.style.display = "inline-flex";
  callShareBtn.style.display = "none";
  callMuteBtn.style.display = "none";
  callEndBtn.textContent = "Decline";
  callOverlay.classList.add("open");
  callOverlay.setAttribute("aria-hidden", "false");
  playRingTone();
}

async function pollIncomingCalls() {
  try {
    const response = await fetch("admin_dashboard.php?call_action=poll", {
      headers: {
        "X-Requested-With": "XMLHttpRequest"
      }
    });
    const data = await response.json();
    const call = data.call || null;

    if (!call) {
      if (activeIncomingCall && callOverlay.classList.contains("open")) {
        closeAudioCall();
      }
      return;
    }

    if (call.status === "ringing") {
      if (!activeIncomingCall || Number(activeIncomingCall.id) !== Number(call.id)) {
        showIncomingCall(call);
      }
      return;
    }

    if (call.status === "accepted") {
      activeIncomingCall = call;
      stopRingTone();
      callAvatar.textContent = getInitials(call.fullname || call.username || "User");
      callName.textContent = call.fullname || call.username || "User";
      callMeta.textContent = callMuted ? "Call muted" : "Call connected";
      callPhone.textContent = call.phone_number || "No phone number";
      callAcceptBtn.style.display = "none";
      callShareBtn.style.display = "inline-flex";
      callMuteBtn.style.display = "inline-flex";
      callMuteBtn.textContent = callMuted ? "Unmute" : "Mute";
      callEndBtn.textContent = "End Call";
      callOverlay.classList.add("open");
      callOverlay.setAttribute("aria-hidden", "false");
      if (call.started_at) {
        startCallTimer(call.started_at);
      } else if (!callTimerInterval) {
        startCallTimer();
      }

      const isCaller = call.direction === "outgoing";
      const pc = await ensurePeerConnection(call, isCaller);

      if (call.answer_sdp && call.answer_by === "user" && (!pc.currentRemoteDescription || pc.currentRemoteDescription.sdp !== call.answer_sdp.sdp)) {
        await pc.setRemoteDescription(new RTCSessionDescription(call.answer_sdp));
      }

      if (call.offer_sdp && call.offer_by === "user" && (!pc.currentRemoteDescription || pc.currentRemoteDescription.sdp !== call.offer_sdp.sdp)) {
        await pc.setRemoteDescription(new RTCSessionDescription(call.offer_sdp));
        const answer = await pc.createAnswer();
        await pc.setLocalDescription(answer);
        await sendCallSignal(call.id, "answer", answer.toJSON ? answer.toJSON() : answer, null);
      }

      await applyRemoteIceCandidates(call, isCaller);
      return;
    }

    if (call.status === "declined" || call.status === "ended") {
      callMeta.textContent = call.status === "declined" ? "Call declined" : "Call ended";
      window.setTimeout(function() {
        closeAudioCall();
      }, 1000);
    }
  } catch (error) {
  }
}

async function updateIncomingCall(action) {
  if (!activeIncomingCall) {
    return;
  }

  const formData = new FormData();
  formData.append("call_action", action);
  formData.append("call_id", String(activeIncomingCall.id));

  const response = await fetch("admin_dashboard.php", {
    method: "POST",
    body: formData,
    headers: {
      "X-Requested-With": "XMLHttpRequest"
    }
  });

  const data = await response.json();
  if (!data.success) {
    return;
  }

  if (action === "accept" && data.call) {
    activeIncomingCall = data.call;
    stopRingTone();
    callAcceptBtn.style.display = "none";
    callShareBtn.style.display = "inline-flex";
    callMuteBtn.style.display = "inline-flex";
    callEndBtn.textContent = "End Call";
    callMeta.textContent = "Call connected";
    startCallTimer();
    return;
  }

  closeAudioCall();
}

function toggleChat(forceOpen) {
  const shouldOpen = typeof forceOpen === "boolean"
    ? forceOpen
    : !chatWidget.classList.contains("open");

  chatWidget.classList.toggle("open", shouldOpen);
  chatWidget.setAttribute("aria-hidden", shouldOpen ? "false" : "true");

  if (shouldOpen) {
    chatWasOpened = true;
    window.setTimeout(function() {
      chatUserSearch.focus();
    }, 120);
  }
}

function ensureConversation(userId) {
  const user = getUserById(userId);
  if (!user) {
    return;
  }

  if (!openConversations[userId]) {
    openConversations[userId] = {
      user: user,
      messages: [],
      minimized: false,
      status: ""
    };
    conversationOrder.push(Number(userId));
  } else {
    openConversations[userId].user = user;
    openConversations[userId].minimized = false;
  }

  renderUserList();
  renderConversationDock();
  renderConversationWindows();
  fetchConversation(userId, true);
}

function renderUserList() {
  const keyword = chatUserSearch.value.trim().toLowerCase();
  const filteredUsers = chatUsers.filter(function(user) {
    const haystack = (user.fullname + " " + user.username).toLowerCase();
    if (!haystack.includes(keyword)) {
      return false;
    }

    const unreadCount = Number(user.unread_count || 0);
    const hasOpenConversation = Boolean(openConversations[user.userid]);
    const hasMessageHistory = Boolean(user.has_messages);
    const hasThread = hasOpenConversation || hasMessageHistory;

    if (activeChatFilter === "new") {
      return !hasThread;
    }

    if (activeChatFilter === "unread") {
      return unreadCount > 0;
    }

    if (activeChatFilter === "message") {
      return hasThread;
    }

    return false;
  });

  if (filteredUsers.length === 0) {
    const emptyMessage = activeChatFilter === "message"
      ? "No active conversations yet."
      : activeChatFilter === "new"
        ? "No user found for starting a new conversation."
        : "No unread messages right now.";
    chatUserList.innerHTML = '<div class="chat-empty">' + emptyMessage + '</div>';
    return;
  }

  chatUserList.innerHTML = filteredUsers.map(function(user) {
    const isActive = Boolean(openConversations[user.userid]);
    const unreadCount = Number(user.unread_count || 0);
    return `
      <button type="button" class="chat-user-item ${isActive ? "active" : ""} ${unreadCount > 0 ? "has-unread" : ""}" data-user-id="${user.userid}">
        <span class="chat-user-name">
          <span class="presence-dot ${user.is_online ? "online" : ""}"></span>
          <span>${escapeHtml(user.fullname)}</span>
          ${unreadCount > 0 ? `<span class="message-badge">${unreadCount > 9 ? "9+" : unreadCount}</span>` : ""}
        </span>
        <span class="chat-user-username">@${escapeHtml(user.username || "")}</span>
      </button>
    `;
  }).join("");
}

function updateChatFilterButtons() {
  chatFilterButtons.forEach(function(button) {
    const isActive = button.getAttribute("data-chat-filter") === activeChatFilter;
    button.classList.toggle("active", isActive);
    button.setAttribute("aria-selected", isActive ? "true" : "false");
  });

  if (activeChatFilter === "new") {
    chatUserSearch.placeholder = "Search user to start chat";
    return;
  }

  if (activeChatFilter === "unread") {
    chatUserSearch.placeholder = "Search unread conversations";
    return;
  }

  chatUserSearch.placeholder = "Search active conversations";
}

function renderConversationDock() {
  const ids = conversationOrder.filter(function(userId) {
    return openConversations[userId];
  });

  conversationDock.innerHTML = ids.map(function(userId) {
    const conversation = openConversations[userId];
    const name = conversation.user.fullname || conversation.user.username || "User";
    const unreadCount = Number(conversation.user.unread_count || 0);
    return `
      <button type="button" class="conversation-chip ${conversation.minimized ? "" : "active"}" data-user-id="${userId}" title="${escapeHtml(name)}">
        <span class="conversation-avatar">${escapeHtml(getInitials(name))}</span>
        ${unreadCount > 0 ? `<span class="message-badge">${unreadCount > 9 ? "9+" : unreadCount}</span>` : ""}
        <span class="conversation-chip-close" data-close-id="${userId}">&times;</span>
      </button>
    `;
  }).join("");
}

function renderMessageList(userId) {
  const conversation = openConversations[userId];
  if (!conversation || !Array.isArray(conversation.messages) || conversation.messages.length === 0) {
    return '<div class="chat-empty">No messages yet. Start the conversation from here.</div>';
  }

  return conversation.messages.map(function(message) {
    const isSelf = Number(message.admin_id) === Number(currentAdminId);
    return `
      <div class="chat-message ${isSelf ? "self" : ""}">
        <div class="chat-bubble">
          <div class="chat-meta">
            <span class="chat-author">${escapeHtml(message.admin_name)}</span>
            <span>${escapeHtml(message.created_at)}</span>
          </div>
          <p class="chat-text">${escapeHtml(message.message)}</p>
        </div>
      </div>
    `;
  }).join("");
}

function renderConversationWindows() {
  const visibleIds = conversationOrder.filter(function(userId) {
    return openConversations[userId] && !openConversations[userId].minimized;
  });

  conversationWindows.innerHTML = visibleIds.map(function(userId) {
    const conversation = openConversations[userId];
    const user = conversation.user;
    const displayName = user.fullname || user.username || "User";
    return `
      <section class="chat-window" data-window-id="${userId}">
        <div class="chat-window-header">
          <div class="chat-window-user">
            <div class="conversation-avatar">${escapeHtml(getInitials(displayName))}</div>
            <div class="conversation-meta">
              <strong>${escapeHtml(displayName)}</strong>
              <span>@${escapeHtml(user.username || "")}</span>
            </div>
          </div>
          <div class="chat-window-actions">
            <button
              type="button"
              class="chat-window-btn"
              data-call-user-id="${userId}"
              data-call-phone="${escapeHtml(user.phone_number || "")}"
              data-call-label="${escapeHtml(displayName)}"
              aria-label="Audio call"
              title="Audio call"
            >&#128222;</button>
            <button type="button" class="chat-window-btn" data-minimize-id="${userId}" aria-label="Minimize conversation">&#8211;</button>
            <button type="button" class="chat-window-btn" data-close-id="${userId}" aria-label="Close conversation">&times;</button>
          </div>
        </div>
        <div class="chat-body" id="chatMessages-${userId}">
          ${renderMessageList(userId)}
        </div>
        <form class="chat-form conversation-form" data-form-id="${userId}">
          <div class="chat-composer">
            <textarea name="message" placeholder="Type a message..." maxlength="1000" required></textarea>
            <button type="submit" class="chat-send">Send</button>
          </div>
          <div class="chat-status">${escapeHtml(conversation.status || "")}</div>
        </form>
      </section>
    `;
  }).join("");

  visibleIds.forEach(function(userId) {
    const body = document.getElementById("chatMessages-" + userId);
    if (body) {
      body.scrollTop = body.scrollHeight;
    }
  });
}

async function refreshUsers() {
  try {
    const response = await fetch("admin_dashboard.php?chat_action=fetch&user_id=0", {
      headers: {
        "X-Requested-With": "XMLHttpRequest"
      }
    });
    const data = await response.json();

    if (!data.success) {
      throw new Error("Unable to load messages.");
    }

    chatUsers = Array.isArray(data.users) ? data.users : [];
    Object.keys(openConversations).forEach(function(userId) {
      const matchedUser = getUserById(userId);
      if (matchedUser) {
        openConversations[userId].user = matchedUser;
      }
    });
    updateChatLauncherBadge();
    renderUserList();
    renderConversationDock();
    renderConversationWindows();
  } catch (error) {
  }
}

async function fetchConversation(userId, quiet) {
  const conversation = openConversations[userId];
  if (!conversation) {
    return;
  }

  try {
    const response = await fetch("admin_dashboard.php?chat_action=fetch&user_id=" + encodeURIComponent(userId) + "&mark_read=1", {
      headers: {
        "X-Requested-With": "XMLHttpRequest"
      }
    });
    const data = await response.json();

    if (!data.success) {
      throw new Error("Unable to load conversation.");
    }

    chatUsers = Array.isArray(data.users) ? data.users : chatUsers;
    const matchedUser = getUserById(userId);
    if (matchedUser) {
      conversation.user = matchedUser;
    }
    conversation.messages = Array.isArray(data.messages) ? data.messages : [];
    updateChatLauncherBadge();
    if (!quiet) {
      conversation.status = "Messages updated.";
      window.setTimeout(function() {
        if (openConversations[userId]) {
          openConversations[userId].status = "";
          renderConversationWindows();
        }
      }, 1500);
    }
    renderUserList();
    renderConversationDock();
    renderConversationWindows();
  } catch (error) {
    conversation.status = "Failed to load messages.";
    renderConversationWindows();
  }
}

async function sendConversationMessage(userId, message) {
  const conversation = openConversations[userId];
  if (!conversation) {
    return;
  }

  conversation.status = "Sending...";
  renderConversationWindows();

  try {
    const formData = new FormData();
    formData.append("chat_action", "send");
    formData.append("user_id", String(userId));
    formData.append("message", message);

    const response = await fetch("admin_dashboard.php", {
      method: "POST",
      body: formData,
      headers: {
        "X-Requested-With": "XMLHttpRequest"
      }
    });
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Failed to send message.");
    }

    chatUsers = Array.isArray(data.users) ? data.users : chatUsers;
    conversation.messages = Array.isArray(data.messages) ? data.messages : [];
    conversation.status = "Message sent.";
    updateChatLauncherBadge();
    renderUserList();
    renderConversationDock();
    renderConversationWindows();
    window.setTimeout(function() {
      if (openConversations[userId]) {
        openConversations[userId].status = "";
        renderConversationWindows();
      }
    }, 1500);
  } catch (error) {
    conversation.status = error.message || "Failed to send message.";
    renderConversationWindows();
  }
}

function toggleConversationWindow(userId, forceMinimized) {
  const conversation = openConversations[userId];
  if (!conversation) {
    return;
  }

  conversation.minimized = typeof forceMinimized === "boolean"
    ? forceMinimized
    : !conversation.minimized;
  renderConversationDock();
  renderConversationWindows();
}

function closeConversation(userId) {
  delete openConversations[userId];
  const index = conversationOrder.indexOf(Number(userId));
  if (index >= 0) {
    conversationOrder.splice(index, 1);
  }
  renderUserList();
  renderConversationDock();
  renderConversationWindows();
}

chatLauncher.addEventListener("click", function() {
  toggleChat();
});

chatCloseBtn.addEventListener("click", function() {
  toggleChat(false);
});

chatUserSearch.addEventListener("input", function() {
  renderUserList();
});

chatFilterButtons.forEach(function(button) {
  button.addEventListener("click", function() {
    activeChatFilter = button.getAttribute("data-chat-filter") || "message";
    updateChatFilterButtons();
    renderUserList();
  });
});

chatUserList.addEventListener("click", function(event) {
  const button = event.target.closest(".chat-user-item");
  if (!button) {
    return;
  }

  const userId = Number(button.getAttribute("data-user-id") || 0);
  if (!userId) {
    return;
  }

  ensureConversation(userId);
  toggleChat(false);
});

conversationDock.addEventListener("click", function(event) {
  const closeBtn = event.target.closest("[data-close-id]");
  if (closeBtn) {
    event.stopPropagation();
    closeConversation(Number(closeBtn.getAttribute("data-close-id") || 0));
    return;
  }

  const chip = event.target.closest(".conversation-chip");
  if (!chip) {
    return;
  }

  toggleConversationWindow(Number(chip.getAttribute("data-user-id") || 0));
});

conversationWindows.addEventListener("click", function(event) {
  const callBtn = event.target.closest("[data-call-phone]");
  if (callBtn) {
    startAudioCall(
      Number(callBtn.getAttribute("data-call-user-id") || 0),
      callBtn.getAttribute("data-call-phone") || "",
      callBtn.getAttribute("data-call-label") || "this user"
    );
    return;
  }

  const minimizeBtn = event.target.closest("[data-minimize-id]");
  if (minimizeBtn) {
    toggleConversationWindow(Number(minimizeBtn.getAttribute("data-minimize-id") || 0), true);
    return;
  }

  const closeBtn = event.target.closest("[data-close-id]");
  if (closeBtn) {
    closeConversation(Number(closeBtn.getAttribute("data-close-id") || 0));
  }
});

callMuteBtn.addEventListener("click", function() {
  callMuted = !callMuted;
  if (localStream) {
    localStream.getAudioTracks().forEach(function(track) {
      track.enabled = !callMuted;
    });
  }
  callMuteBtn.textContent = callMuted ? "Unmute" : "Mute";
  callMeta.textContent = callMuted ? "Call muted" : "Call connected";
});

callShareBtn.addEventListener("click", function() {
  toggleScreenShare();
});

callFullscreenBtn.addEventListener("click", function() {
  if (!remoteVideo || remoteVideo.style.display === "none") {
    return;
  }
  setCallVideoExpanded(!callVideoExpanded);
});

callAcceptBtn.addEventListener("click", function() {
  updateIncomingCall("accept");
});

callEndBtn.addEventListener("click", function() {
  if (activeIncomingCall) {
    updateIncomingCall(callAcceptBtn.style.display === "inline-flex" ? "decline" : "end");
    return;
  }

  closeAudioCall();
});

conversationWindows.addEventListener("submit", function(event) {
  const form = event.target.closest(".conversation-form");
  if (!form) {
    return;
  }

  event.preventDefault();
  const userId = Number(form.getAttribute("data-form-id") || 0);
  const input = form.querySelector("textarea[name='message']");
  const message = input ? input.value.trim() : "";

  if (!userId || !message) {
    return;
  }

  input.value = "";
  sendConversationMessage(userId, message);
});

conversationWindows.addEventListener("keydown", function(event) {
  if (event.key === "Enter" && !event.shiftKey) {
    const textarea = event.target.closest("textarea");
    if (!textarea) {
      return;
    }

    event.preventDefault();
    const form = textarea.closest(".conversation-form");
    if (form) {
      form.requestSubmit();
    }
  }
});

refreshUsers();
updateChatFilterButtons();
pollIncomingCalls();
window.setInterval(function() {
  refreshUsers();
  conversationOrder.forEach(function(userId) {
    fetchConversation(userId, true);
  });
  pollIncomingCalls();
}, 1000);

window.addEventListener("click", function(event) {
  primeAudio();

  if (!event.target.closest(".notification")) {
    const dropdown = document.getElementById("notifDropdown");
    if (dropdown && dropdown.classList.contains("show")) {
      dropdown.classList.remove("show");
    }
  }

  if (
    chatWasOpened &&
    !event.target.closest(".chat-widget") &&
    !event.target.closest(".chat-launcher")
  ) {
    toggleChat(false);
  }
});

window.addEventListener("keydown", primeAudio, { once: true });
</script>

</body>
</html>
