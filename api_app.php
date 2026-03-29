<?php
require_once __DIR__ . '/db_connect.php';

header('Content-Type: application/json; charset=utf-8');

$conn = getDbConnection();

function ensureApiTokenTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS app_api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_name VARCHAR(120) NOT NULL DEFAULT 'Android App',
            api_token VARCHAR(128) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_by INT NOT NULL,
            last_used_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function ensureAdminChatTable(mysqli $conn): void
{
    $conn->query("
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
    ");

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

function buildConversationPayload(mysqli $conn, int $userId): array
{
    $messages = [];
    if ($userId <= 0) {
        return $messages;
    }

    $stmt = $conn->prepare("
        SELECT id, admin_id, admin_name, user_id, user_name, message, admin_seen, user_seen, created_at
        FROM admin_chat_messages
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 100
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $messages[] = [
                'id' => (int) $row['id'],
                'admin_id' => (int) $row['admin_id'],
                'admin_name' => (string) ($row['admin_name'] ?? ''),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'user_name' => (string) ($row['user_name'] ?? ''),
                'message' => (string) ($row['message'] ?? ''),
                'admin_seen' => (int) ($row['admin_seen'] ?? 0),
                'user_seen' => (int) ($row['user_seen'] ?? 0),
                'created_at' => date('Y-m-d h:i A', strtotime((string) $row['created_at'])),
            ];
        }
    }
    $stmt->close();

    return array_reverse($messages);
}

function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

function getRequestToken(): string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }

    return trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
}

ensureApiTokenTable($conn);
ensureAdminChatTable($conn);

$token = getRequestToken();
if ($token === '') {
    jsonResponse([
        'success' => false,
        'message' => 'Missing API token.',
    ], 401);
}

$tokenStmt = $conn->prepare("
    SELECT id, created_by
    FROM app_api_tokens
    WHERE api_token = ? AND status = 'active'
    ORDER BY id DESC
    LIMIT 1
");
$tokenStmt->bind_param("s", $token);
$tokenStmt->execute();
$tokenResult = $tokenStmt->get_result();
$activeToken = $tokenResult ? $tokenResult->fetch_assoc() : null;
$tokenStmt->close();

if (!$activeToken) {
    jsonResponse([
        'success' => false,
        'message' => 'Invalid or inactive API token.',
    ], 401);
}

$updateStmt = $conn->prepare("UPDATE app_api_tokens SET last_used_at = NOW() WHERE id = ?");
$tokenId = (int) $activeToken['id'];
$updateStmt->bind_param("i", $tokenId);
$updateStmt->execute();
$updateStmt->close();

$endpoint = trim((string) ($_GET['endpoint'] ?? $_POST['endpoint'] ?? 'dashboard_summary'));

if ($endpoint === 'users') {
    $result = $conn->query("
        SELECT userid, username, fullname, phone_number, location, connection_date, package_id
        FROM users
        ORDER BY fullname ASC, username ASC
    ");

    $users = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'users',
        'count' => count($users),
        'data' => $users,
    ]);
}

if ($endpoint === 'employees') {
    $result = $conn->query("
        SELECT admin_id, admin_name, admin_username, email, phone, address, admin_category, created_at
        FROM admins
        ORDER BY admin_name ASC, admin_id ASC
    ");

    $employees = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'employees',
        'count' => count($employees),
        'data' => $employees,
    ]);
}

if ($endpoint === 'user') {
    $userId = (int) ($_GET['user_id'] ?? 0);
    if ($userId <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Valid user_id is required.',
        ], 422);
    }

    $stmt = $conn->prepare("
        SELECT userid, username, fullname, phone_number, location, connection_date, billing_date, package_id
        FROM users
        WHERE userid = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$user) {
        jsonResponse([
            'success' => false,
            'message' => 'User not found.',
        ], 404);
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'user',
        'data' => $user,
    ]);
}

if ($endpoint === 'employee') {
    $employeeId = (int) ($_GET['employee_id'] ?? 0);
    if ($employeeId <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Valid employee_id is required.',
        ], 422);
    }

    $stmt = $conn->prepare("
        SELECT admin_id, admin_name, admin_username, email, phone, address, admin_category, created_at
        FROM admins
        WHERE admin_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $employeeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$employee) {
        jsonResponse([
            'success' => false,
            'message' => 'Employee not found.',
        ], 404);
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'employee',
        'data' => $employee,
    ]);
}

if ($endpoint === 'dashboard_summary') {
    $summary = [
        'total_users' => 0,
        'active_users' => 0,
        'pending_payments' => 0,
    ];

    $result = $conn->query("SELECT COUNT(*) AS total FROM users");
    if ($result && ($row = $result->fetch_assoc())) {
        $summary['total_users'] = (int) ($row['total'] ?? 0);
    }

    $activeResult = $conn->query("
        SELECT COUNT(*) AS total
        FROM online_users
        WHERE last_seen >= (NOW() - INTERVAL 5 MINUTE)
    ");
    if ($activeResult && ($row = $activeResult->fetch_assoc())) {
        $summary['active_users'] = (int) ($row['total'] ?? 0);
    }

    $pendingResult = $conn->query("SELECT COUNT(*) AS total FROM payment_requests WHERE admin_status = 'pending'");
    if ($pendingResult && ($row = $pendingResult->fetch_assoc())) {
        $summary['pending_payments'] = (int) ($row['total'] ?? 0);
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'dashboard_summary',
        'data' => $summary,
    ]);
}

if ($endpoint === 'chat_users') {
    $result = $conn->query("
        SELECT
            u.userid,
            u.username,
            u.fullname,
            u.phone_number,
            MAX(m.created_at) AS last_message_at,
            (
                SELECT m2.message
                FROM admin_chat_messages m2
                WHERE m2.user_id = u.userid
                ORDER BY m2.id DESC
                LIMIT 1
            ) AS last_message
        FROM users u
        JOIN admin_chat_messages m ON m.user_id = u.userid
        GROUP BY u.userid, u.username, u.fullname, u.phone_number
        ORDER BY last_message_at DESC
    ");

    $conversations = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $conversations[] = $row;
        }
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'chat_users',
        'count' => count($conversations),
        'data' => $conversations,
    ]);
}

if ($endpoint === 'conversation') {
    $userId = (int) ($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
    if ($userId <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Valid user_id is required.',
        ], 422);
    }

    $userStmt = $conn->prepare("SELECT userid, username, fullname, phone_number FROM users WHERE userid = ? LIMIT 1");
    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    $user = $userResult ? $userResult->fetch_assoc() : null;
    $userStmt->close();

    if (!$user) {
        jsonResponse([
            'success' => false,
            'message' => 'User not found.',
        ], 404);
    }

    jsonResponse([
        'success' => true,
        'endpoint' => 'conversation',
        'user' => $user,
        'messages' => buildConversationPayload($conn, $userId),
    ]);
}

if ($endpoint === 'send_message') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonResponse([
            'success' => false,
            'message' => 'send_message must use POST.',
        ], 405);
    }

    $userId = (int) ($_POST['user_id'] ?? 0);
    $message = trim((string) ($_POST['message'] ?? ''));
    if ($userId <= 0 || $message === '') {
        jsonResponse([
            'success' => false,
            'message' => 'user_id and message are required.',
        ], 422);
    }

    $adminId = (int) ($activeToken['created_by'] ?? 0);
    $adminName = 'Admin';
    if ($adminId > 0) {
        $adminStmt = $conn->prepare("SELECT admin_name FROM admins WHERE admin_id = ? LIMIT 1");
        $adminStmt->bind_param("i", $adminId);
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        $adminRow = $adminResult ? $adminResult->fetch_assoc() : null;
        $adminStmt->close();
        if ($adminRow && !empty($adminRow['admin_name'])) {
            $adminName = (string) $adminRow['admin_name'];
        }
    }

    $userStmt = $conn->prepare("SELECT userid, username, fullname FROM users WHERE userid = ? LIMIT 1");
    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    $user = $userResult ? $userResult->fetch_assoc() : null;
    $userStmt->close();

    if (!$user) {
        jsonResponse([
            'success' => false,
            'message' => 'User not found.',
        ], 404);
    }

    $userName = trim((string) ($user['fullname'] ?? ''));
    if ($userName === '') {
        $userName = (string) ($user['username'] ?? 'User');
    }

    $message = mb_substr($message, 0, 1000);

    $insertStmt = $conn->prepare("
        INSERT INTO admin_chat_messages (admin_id, admin_name, user_id, user_name, message, admin_seen, user_seen)
        VALUES (?, ?, ?, ?, ?, 1, 0)
    ");
    $insertStmt->bind_param("isiss", $adminId, $adminName, $userId, $userName, $message);
    $insertStmt->execute();
    $insertStmt->close();

    jsonResponse([
        'success' => true,
        'endpoint' => 'send_message',
        'message' => 'Conversation message sent successfully.',
        'messages' => buildConversationPayload($conn, $userId),
    ]);
}

jsonResponse([
    'success' => false,
    'message' => 'Unknown endpoint.',
], 404);
