<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

mysqli_report(MYSQLI_REPORT_OFF);

$conn = @new mysqli("localhost", "root", "", "testdb");
$dbError = '';

if ($conn->connect_error) {
    $dbError = "Database connection is currently unavailable. Mikrotik actions will be limited until MySQL starts again.";
    $conn = null;
} else {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS mikrotik_action_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            admin_name VARCHAR(255) NOT NULL,
            action_type VARCHAR(80) NOT NULL,
            target_name VARCHAR(255) DEFAULT NULL,
            status VARCHAR(30) NOT NULL,
            details TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function slugifyRouterId(string $name): string
{
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    return $slug !== '' ? $slug : 'router-' . substr(md5((string) microtime(true)), 0, 8);
}

function normalizeRouterConfig(array $router): array
{
    $defaults = [
        'id' => '',
        'name' => '',
        'host' => '',
        'user' => '',
        'pass' => '',
        'port' => 8728,
        'ssl' => false,
    ];

    $router = array_merge($defaults, $router);

    if ($router['name'] === '') {
        $router['name'] = $router['host'] !== '' ? $router['host'] : 'Unnamed Router';
    }

    if ($router['id'] === '') {
        $router['id'] = slugifyRouterId((string) $router['name']);
    }

    $router['port'] = (int) ($router['port'] ?: 8728);
    $router['ssl'] = !empty($router['ssl']);

    return $router;
}

function loadMikrotikConfig(string $path): array
{
    $defaults = [
        'routers' => [],
        'default_router' => '',
    ];

    if (!is_file($path)) {
        return $defaults;
    }

    $config = include $path;
    if (!is_array($config)) {
        return $defaults;
    }

    if (isset($config['routers']) && is_array($config['routers'])) {
        $routers = [];
        foreach ($config['routers'] as $router) {
            if (is_array($router)) {
                $normalized = normalizeRouterConfig($router);
                $routers[$normalized['id']] = $normalized;
            }
        }

        return [
            'routers' => array_values($routers),
            'default_router' => (string) ($config['default_router'] ?? (array_key_first($routers) ?: '')),
        ];
    }

    $legacyRouter = normalizeRouterConfig($config);
    return [
        'routers' => [$legacyRouter],
        'default_router' => $legacyRouter['id'],
    ];
}

function saveMikrotikConfig(string $path, array $config): bool
{
    $export = "<?php\nreturn " . var_export($config, true) . ";\n";
    return (bool) file_put_contents($path, $export, LOCK_EX);
}

function findRouterConfig(array $configBundle, string $routerId): ?array
{
    foreach (($configBundle['routers'] ?? []) as $router) {
        if (($router['id'] ?? '') === $routerId) {
            return $router;
        }
    }

    return null;
}

function upsertRouterConfig(array $configBundle, array $routerConfig): array
{
    $routers = [];
    $updated = false;

    foreach (($configBundle['routers'] ?? []) as $router) {
        if (($router['id'] ?? '') === $routerConfig['id']) {
            $routers[] = $routerConfig;
            $updated = true;
        } else {
            $routers[] = normalizeRouterConfig($router);
        }
    }

    if (!$updated) {
        $routers[] = $routerConfig;
    }

    $configBundle['routers'] = $routers;
    if (($configBundle['default_router'] ?? '') === '' || !$updated) {
        $configBundle['default_router'] = $routerConfig['id'];
    }

    return $configBundle;
}

function logMikrotikAction(?mysqli $conn, int $adminId, string $adminName, string $actionType, string $target, string $status, string $details): void
{
    if (!$conn) {
        return;
    }

    $stmt = $conn->prepare(
        "INSERT INTO mikrotik_action_logs (admin_id, admin_name, action_type, target_name, status, details)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    if ($stmt) {
        $stmt->bind_param("isssss", $adminId, $adminName, $actionType, $target, $status, $details);
        $stmt->execute();
        $stmt->close();
    }
}

function normalizeApiList($rows): array
{
    return is_array($rows) ? array_values(array_filter($rows, static fn($row) => is_array($row) && !isset($row['message']))) : [];
}

function connectRouter(array $config, string $routerApiPath, ?string &$connectError = null): ?RouterosAPI
{
    $connectError = null;

    if (!is_file($routerApiPath)) {
        $connectError = "RouterOS API library file is missing.";
        return null;
    }

    require_once $routerApiPath;

    if (!class_exists('RouterosAPI')) {
        $connectError = "RouterOS API class could not be loaded.";
        return null;
    }

    $api = new RouterosAPI();
    $api->port = (int) ($config['port'] ?? 8728);
    $api->ssl = !empty($config['ssl']);
    $api->timeout = 2;
    $api->attempts = 1;
    $api->delay = 0;

    $host = trim((string) ($config['host'] ?? ''));
    $user = trim((string) ($config['user'] ?? ''));
    $pass = (string) ($config['pass'] ?? '');

    if ($host === '' || $user === '' || $pass === '') {
        $connectError = "Router credentials are not configured yet.";
        return null;
    }

    if (!@$api->connect($host, $user, $pass)) {
        $connectError = "Could not connect to the Mikrotik router. Please verify host, username, password, port and API access.";
        return null;
    }

    return $api;
}

$adminId = (int) $_SESSION['admin_id'];
$admin = [
    'admin_name' => 'Administrator',
];

$adminStmt = $conn ? $conn->prepare("SELECT admin_name FROM admins WHERE admin_id = ?") : false;
if ($adminStmt) {
    $adminStmt->bind_param("i", $adminId);
    $adminStmt->execute();
    $adminResult = $adminStmt->get_result();
    if ($adminResult && $adminResult->num_rows > 0) {
        $admin = $adminResult->fetch_assoc();
    }
    $adminStmt->close();
}

$routerApiPath = __DIR__ . DIRECTORY_SEPARATOR . 'routeros_api.class.php';
$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'mikrotik_config.php';
$apiAvailable = is_file($routerApiPath);
$successMsg = '';
$errorMsg = '';
$infoMsg = '';

if ($dbError !== '') {
    $errorMsg = $dbError;
}

$savedConfig = loadMikrotikConfig($configPath);
$envConfig = [
    'id' => 'environment-router',
    'name' => 'Environment Router',
    'host' => getenv('MIKROTIK_HOST') ?: '',
    'user' => getenv('MIKROTIK_USER') ?: '',
    'pass' => getenv('MIKROTIK_PASS') ?: '',
    'port' => (int) (getenv('MIKROTIK_PORT') ?: 8728),
    'ssl' => in_array(strtolower((string) getenv('MIKROTIK_SSL')), ['1', 'true', 'yes', 'on'], true),
];

$configBundle = $savedConfig;
if (empty($configBundle['routers']) && $envConfig['host'] !== '') {
    $configBundle = [
        'routers' => [normalizeRouterConfig($envConfig)],
        'default_router' => 'environment-router',
    ];
}

$selectedRouterId = trim((string) ($_POST['router_id'] ?? ($_GET['router'] ?? ($configBundle['default_router'] ?? ''))));
$routerConfig = $selectedRouterId !== '' ? findRouterConfig($configBundle, $selectedRouterId) : null;

if (!$routerConfig && !empty($configBundle['routers'])) {
    $routerConfig = $configBundle['routers'][0];
    $selectedRouterId = (string) ($routerConfig['id'] ?? '');
}

if (!$routerConfig) {
    $routerConfig = normalizeRouterConfig(['id' => 'new-router', 'name' => '', 'host' => '', 'user' => '', 'pass' => '', 'port' => 8728, 'ssl' => false]);
    $selectedRouterId = 'new-router';
}

$routerDisplayName = trim((string) ($routerConfig['name'] ?? '')) !== '' ? (string) $routerConfig['name'] : 'New Router';
$routerConfigured = trim((string) $routerConfig['host']) !== '' && trim((string) $routerConfig['user']) !== '' && (string) $routerConfig['pass'] !== '';

$packageProfiles = [];
$packageResult = $conn ? $conn->query("SELECT package_name FROM package ORDER BY package_name ASC") : false;
while ($packageResult && $row = $packageResult->fetch_assoc()) {
    $packageProfiles[] = $row['package_name'];
}
$packageProfiles = array_values(array_unique(array_filter($packageProfiles)));

$routerProfiles = [];
$routerStats = [
    'identity' => 'Not connected',
    'version' => 'Unknown',
    'uptime' => 'Unknown',
    'profile_count' => 0,
    'ppp_secret_count' => 0,
    'active_ppp_count' => 0,
    'queue_count' => 0,
];
$recentSecrets = [];
$recentQueues = [];
$recentLogs = [];

if (!$apiAvailable) {
    $errorMsg = "RouterOS API library file not found. The library is required for Mikrotik actions.";
} elseif (!$routerConfigured) {
    $infoMsg = "Router credentials are not configured yet. Save them below to enable live actions.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionType = $_POST['action_type'] ?? '';

    if ($actionType === 'save_settings') {
        $postedRouterId = trim((string) ($_POST['router_id'] ?? ''));
        $postedRouterName = trim((string) ($_POST['router_name'] ?? ''));
        $postedHost = trim($_POST['router_host'] ?? '');
        $postedUser = trim($_POST['router_user'] ?? '');
        $postedPort = (int) ($_POST['router_port'] ?? 8728);
        $postedSsl = isset($_POST['router_ssl']);
        $postedPassword = (string) ($_POST['router_pass'] ?? '');
        $existingPassword = (string) ($routerConfig['pass'] ?? '');

        $routerConfig = [
            'id' => $postedRouterId !== '' && $postedRouterId !== 'new-router' ? $postedRouterId : slugifyRouterId($postedRouterName !== '' ? $postedRouterName : $postedHost),
            'name' => $postedRouterName,
            'host' => $postedHost,
            'user' => $postedUser,
            'pass' => $postedPassword !== '' ? $postedPassword : $existingPassword,
            'port' => $postedPort > 0 ? $postedPort : 8728,
            'ssl' => $postedSsl,
        ];
        $routerConfig = normalizeRouterConfig($routerConfig);

        if ($routerConfig['name'] === '' || $routerConfig['host'] === '' || $routerConfig['user'] === '' || $routerConfig['pass'] === '') {
            $errorMsg = "Router name, host, username and password are required before saving Mikrotik settings.";
        } else {
            $configBundle = upsertRouterConfig($configBundle, $routerConfig);
            $configBundle['default_router'] = $routerConfig['id'];
            $selectedRouterId = $routerConfig['id'];
        }

        if ($errorMsg === '' && !saveMikrotikConfig($configPath, $configBundle)) {
            $errorMsg = "Settings could not be saved. Please check file permissions.";
        } elseif ($errorMsg === '') {
            $routerConfigured = true;
            $routerDisplayName = $routerConfig['name'];
            $successMsg = "Router settings saved successfully for '" . h($routerConfig['name']) . "'.";
            logMikrotikAction($conn, $adminId, $admin['admin_name'], 'save_settings', $routerConfig['name'], 'success', 'Router settings updated from panel.');
        }
    } elseif ($actionType === 'test_connection') {
        $connectError = null;
        $api = connectRouter($routerConfig, $routerApiPath, $connectError);
        if ($api) {
            $identityRows = normalizeApiList($api->comm('/system/identity/print'));
            $identity = $identityRows[0]['name'] ?? (string) $routerConfig['host'];
            $successMsg = "Connection successful. Router identity: " . $identity;
            logMikrotikAction($conn, $adminId, $admin['admin_name'], 'test_connection', $identity, 'success', 'Connection test completed successfully.');
            $api->disconnect();
        } else {
            $errorMsg = $connectError ?? "Connection test failed.";
            logMikrotikAction($conn, $adminId, $admin['admin_name'], 'test_connection', (string) ($routerConfig['host'] ?? ''), 'failed', $errorMsg);
        }
    } else {
        $connectError = null;
        $api = connectRouter($routerConfig, $routerApiPath, $connectError);

        if (!$api) {
            $errorMsg = $connectError ?? "Router connection failed.";
        } else {
            switch ($actionType) {
                case 'add_user':
                    $pppUsername = trim($_POST['username'] ?? '');
                    $pppPassword = trim($_POST['password'] ?? '');
                    $profile = trim($_POST['profile'] ?? '');

                    if ($pppUsername === '' || $pppPassword === '' || $profile === '') {
                        $errorMsg = "Username, password and profile are required.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'add_user', $pppUsername, 'failed', $errorMsg);
                        break;
                    }

                    $existingUsers = normalizeApiList($api->comm('/ppp/secret/print', ['?name' => $pppUsername]));
                    if (!empty($existingUsers)) {
                        $errorMsg = "User '" . h($pppUsername) . "' already exists on the router.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'add_user', $pppUsername, 'failed', 'User already exists on router.');
                        break;
                    }

                    $profileList = normalizeApiList($api->comm('/ppp/profile/print', ['?name' => $profile]));
                    if (empty($profileList)) {
                        $errorMsg = "Profile '" . h($profile) . "' was not found on the router.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'add_user', $pppUsername, 'failed', 'Router profile not found.');
                        break;
                    }

                    $api->comm('/ppp/secret/add', [
                        'name' => $pppUsername,
                        'password' => $pppPassword,
                        'profile' => $profile,
                    ]);

                    $successMsg = "PPPOE user '" . h($pppUsername) . "' added successfully.";
                    logMikrotikAction($conn, $adminId, $admin['admin_name'], 'add_user', $pppUsername, 'success', "PPPOE user created with profile '{$profile}'.");
                    break;

                case 'delete_user':
                    $delUser = trim($_POST['del_username'] ?? '');
                    if ($delUser === '') {
                        $errorMsg = "Username is required to delete a user.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'delete_user', '', 'failed', $errorMsg);
                        break;
                    }

                    $userList = normalizeApiList($api->comm('/ppp/secret/print', ['?name' => $delUser]));
                    if (empty($userList) || empty($userList[0]['.id'])) {
                        $errorMsg = "User '" . h($delUser) . "' was not found.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'delete_user', $delUser, 'failed', 'PPPOE user not found.');
                        break;
                    }

                    $api->comm('/ppp/secret/remove', ['.id' => $userList[0]['.id']]);
                    $successMsg = "User '" . h($delUser) . "' deleted successfully.";
                    logMikrotikAction($conn, $adminId, $admin['admin_name'], 'delete_user', $delUser, 'success', 'PPPOE user removed from router.');
                    break;

                case 'create_queue':
                    $queueName = trim($_POST['queue_name'] ?? '');
                    $target = trim($_POST['target'] ?? '');
                    $limit = trim($_POST['limit'] ?? '');

                    if ($queueName === '' || $target === '' || $limit === '') {
                        $errorMsg = "Queue name, target and limit are required.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'create_queue', $queueName, 'failed', $errorMsg);
                        break;
                    }

                    $existingQueue = normalizeApiList($api->comm('/queue/simple/print', ['?name' => $queueName]));
                    if (!empty($existingQueue)) {
                        $errorMsg = "Queue '" . h($queueName) . "' already exists.";
                        logMikrotikAction($conn, $adminId, $admin['admin_name'], 'create_queue', $queueName, 'failed', 'Queue already exists on router.');
                        break;
                    }

                    $api->comm('/queue/simple/add', [
                        'name' => $queueName,
                        'target' => $target,
                        'max-limit' => $limit,
                    ]);

                    $successMsg = "Queue '" . h($queueName) . "' created successfully.";
                    logMikrotikAction($conn, $adminId, $admin['admin_name'], 'create_queue', $queueName, 'success', "Simple queue created for {$target}.");
                    break;

                case 'reboot_router':
                    $api->comm('/system/reboot');
                    $successMsg = "Router reboot command was sent successfully.";
                    logMikrotikAction($conn, $adminId, $admin['admin_name'], 'reboot_router', (string) ($routerConfig['host'] ?? ''), 'success', 'Reboot command sent from panel.');
                    break;

                default:
                    $errorMsg = "Unknown action requested.";
                    break;
            }

            $api->disconnect();
        }
    }
}

if ($apiAvailable && $routerConfigured) {
    $connectError = null;
    $api = connectRouter($routerConfig, $routerApiPath, $connectError);

    if ($api) {
        $identityRows = normalizeApiList($api->comm('/system/identity/print'));
        $resourceRows = normalizeApiList($api->comm('/system/resource/print'));
        $profileRows = normalizeApiList($api->comm('/ppp/profile/print'));
        $secretRows = normalizeApiList($api->comm('/ppp/secret/print'));
        $activeRows = normalizeApiList($api->comm('/ppp/active/print'));
        $queueRows = normalizeApiList($api->comm('/queue/simple/print'));

        foreach ($profileRows as $profileRow) {
            if (!empty($profileRow['name'])) {
                $routerProfiles[] = $profileRow['name'];
            }
        }

        $routerStats = [
            'identity' => $identityRows[0]['name'] ?? (string) $routerConfig['host'],
            'version' => $resourceRows[0]['version'] ?? 'Unknown',
            'uptime' => $resourceRows[0]['uptime'] ?? 'Unknown',
            'profile_count' => count($routerProfiles),
            'ppp_secret_count' => count($secretRows),
            'active_ppp_count' => count($activeRows),
            'queue_count' => count($queueRows),
        ];

        $recentSecrets = array_slice(array_reverse($secretRows), 0, 5);
        $recentQueues = array_slice(array_reverse($queueRows), 0, 5);

        $api->disconnect();
    } elseif ($errorMsg === '') {
        $errorMsg = $connectError ?? "Router connection failed.";
    }
}

$profileOptions = array_values(array_unique(array_merge($routerProfiles, $packageProfiles, ['default'])));
sort($profileOptions, SORT_NATURAL | SORT_FLAG_CASE);

$logsResult = $conn ? $conn->query(
    "SELECT action_type, target_name, status, details, created_at
     FROM mikrotik_action_logs
     ORDER BY id DESC
     LIMIT 8"
) : false;
while ($logsResult && $row = $logsResult->fetch_assoc()) {
    $recentLogs[] = $row;
}

if ($conn) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <title>Router Manage Panel</title>
  <style>
    :root {
      --bg: #edf4ff;
      --surface: #ffffff;
      --surface-soft: #f6f9ff;
      --primary: #163b65;
      --primary-strong: #0d2844;
      --accent: #1f8f55;
      --accent-soft: #eaf8ef;
      --warning: #c97a06;
      --warning-soft: #fff2de;
      --danger: #c24141;
      --danger-soft: #fdecec;
      --text: #172033;
      --muted: #64748b;
      --border: rgba(22, 59, 101, 0.10);
      --shadow: 0 24px 60px rgba(15, 34, 58, 0.12);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 12px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(31, 143, 85, 0.12), transparent 24%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 30;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      padding: 16px 24px;
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
      box-shadow: 0 18px 40px rgba(13, 40, 68, 0.24);
    }

    .nav-left,
    .nav-right {
      display: flex;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
    }

    .drawer-btn,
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

    .nav-title { font-size: 1.15rem; font-weight: 700; letter-spacing: 0.02em; }
    .nav-right { justify-content: flex-end; }

    .nav-pill,
    .nav-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 40px;
      padding: 0 14px;
      border-radius: 999px;
      color: #fff;
      text-decoration: none;
      background: rgba(255, 255, 255, 0.12);
      border: 1px solid rgba(255, 255, 255, 0.16);
    }

    .nav-link:hover { background: rgba(255, 255, 255, 0.2); }
    .page { max-width: 1240px; margin: 0 auto; padding: 28px 20px 40px; }

    .hero,
    .panel,
    .card {
      background: linear-gradient(145deg, #ffffff, #f4f8ff);
      border: 1px solid var(--border);
      box-shadow: var(--shadow);
    }

    .hero { display: grid; gap: 16px; padding: 28px; margin-bottom: 22px; border-radius: var(--radius-lg); }
    .hero h1, .panel h2, .card h3 { margin: 0; }
    .hero p, .panel p, .card p { margin: 0; color: var(--muted); line-height: 1.6; }

    .status-strip,
    .stats-grid,
    .hero-actions,
    .grid-actions,
    .two-column { display: grid; gap: 16px; }

    .status-strip { grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
    .stats-grid { grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); margin-top: 18px; }
    .hero-actions { grid-template-columns: repeat(auto-fit, minmax(220px, max-content)); margin-top: 18px; }
    .two-column { grid-template-columns: 1.15fr 0.85fr; margin-bottom: 20px; }
    .grid-actions { grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); margin-bottom: 20px; }

    .chip,
    .stat,
    .list-card,
    .card,
    .panel { border-radius: var(--radius-md); }

    .chip { padding: 14px 16px; font-weight: 700; background: var(--surface-soft); border: 1px solid var(--border); }
    .chip.ok { background: var(--accent-soft); color: var(--accent); }
    .chip.warn { background: var(--warning-soft); color: var(--warning); }
    .chip.bad { background: var(--danger-soft); color: var(--danger); }

    .hero-action {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 48px;
      padding: 0 18px;
      border-radius: 14px;
      text-decoration: none;
      font-weight: 700;
      color: #fff;
      background: linear-gradient(135deg, var(--primary), #1e5a96);
      box-shadow: 0 14px 28px rgba(13, 40, 68, 0.18);
    }

    .hero-action.secondary {
      background: linear-gradient(135deg, #2f7a4d, var(--accent));
    }

    .hero-action:hover {
      filter: brightness(1.03);
    }

    .message {
      margin-bottom: 18px;
      padding: 14px 16px;
      border-radius: var(--radius-sm);
      font-weight: 600;
      border: 1px solid transparent;
    }

    .message.success { color: #17643b; background: var(--accent-soft); border-color: rgba(31, 143, 85, 0.18); }
    .message.error { color: #8f2424; background: var(--danger-soft); border-color: rgba(194, 65, 65, 0.18); }
    .message.info { color: #8a5908; background: var(--warning-soft); border-color: rgba(201, 122, 6, 0.18); }

    .panel,
    .card,
    .list-card { padding: 22px; }

    .panel { margin-bottom: 20px; }

    .settings-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
      margin-top: 18px;
    }

    .router-switcher {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 14px;
      margin-top: 18px;
      margin-bottom: 12px;
    }

    .stat { padding: 16px; background: #fff; border: 1px solid var(--border); }
    .stat-label { font-size: 0.88rem; color: var(--muted); margin-bottom: 8px; }
    .stat-value { font-size: 1.45rem; font-weight: 800; color: var(--primary-strong); }

    label { display: block; margin-bottom: 6px; font-weight: 600; }

    input,
    select,
    button { width: 100%; border-radius: 12px; font: inherit; }

    input,
    select {
      margin-bottom: 14px;
      padding: 11px 13px;
      border: 1px solid #cdd8e6;
      background: #fff;
      color: var(--text);
    }

    input:focus,
    select:focus {
      outline: none;
      border-color: #4a83c9;
      box-shadow: 0 0 0 4px rgba(74, 131, 201, 0.14);
    }

    .inline-check { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; color: var(--muted); }
    .inline-check input { width: auto; margin: 0; }
    .button-row { display: flex; gap: 12px; flex-wrap: wrap; }
    .button-row button { flex: 1 1 180px; width: auto; }

    button {
      border: 0;
      padding: 12px 14px;
      cursor: pointer;
      font-weight: 700;
      color: #fff;
      background: linear-gradient(135deg, var(--primary), #1e5a96);
    }

    button:hover { filter: brightness(1.03); }
    button.secondary { background: linear-gradient(135deg, #2f7a4d, var(--accent)); }
    button.danger { background: linear-gradient(135deg, #b83333, var(--danger)); }
    button.warning { background: linear-gradient(135deg, #b06a05, var(--warning)); }
    button:disabled, input:disabled, select:disabled { cursor: not-allowed; opacity: 0.6; filter: none; }

    .table-wrap { overflow-x: auto; }

    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 14px;
      background: #fff;
      border-radius: 14px;
      overflow: hidden;
    }

    th,
    td {
      padding: 12px 14px;
      border-bottom: 1px solid #e8edf4;
      text-align: left;
      vertical-align: top;
    }

    th { background: #f4f8ff; color: var(--primary-strong); font-size: 0.92rem; }
    tr:last-child td { border-bottom: 0; }

    .badge {
      display: inline-flex;
      align-items: center;
      padding: 5px 10px;
      border-radius: 999px;
      font-size: 0.84rem;
      font-weight: 700;
    }

    .badge.success { background: var(--accent-soft); color: var(--accent); }
    .badge.failed { background: var(--danger-soft); color: var(--danger); }

    .helper {
      margin-top: 18px;
      padding: 18px;
      border-radius: var(--radius-md);
      background: rgba(255, 255, 255, 0.72);
      border: 1px dashed rgba(22, 59, 101, 0.18);
      color: var(--muted);
      line-height: 1.7;
    }

    .helper code {
      padding: 2px 6px;
      border-radius: 6px;
      background: #eef4ff;
      color: var(--primary-strong);
    }

    @media (max-width: 960px) {
      .two-column { grid-template-columns: 1fr; }
    }

    @media (max-width: 720px) {
      .navbar, .nav-left, .nav-right { align-items: stretch; }
      .navbar { flex-direction: column; }
      .nav-left,
      .nav-right { width: 100%; justify-content: stretch; }
      .nav-pill, .nav-link { flex: 1 1 100%; }
      .hero, .panel, .card, .list-card { padding: 20px; }
      .button-row { flex-direction: column; }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>
  <div class="navbar">
    <div class="nav-left">
      <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
      <div class="nav-title">Router Manage Panel</div>
    </div>
    <div class="nav-right">
      <span class="nav-pill">Admin: <?= h($admin['admin_name']) ?></span>
      <a class="nav-link" href="mikrotik_manage.php">Back to Mikrotik</a>
      <a class="nav-link" href="admin_dashboard.php">Back to Dashboard</a>
      <a class="nav-link" href="admin_logout.php">Logout</a>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <h1>Mikrotik Router Management</h1>
      <p>Manage router <strong><?= h($routerDisplayName) ?></strong> from this panel. You can switch routers, update config, test the connection, and run all live router actions here.</p>
      <div class="status-strip">
        <div class="chip <?= $apiAvailable ? 'ok' : 'bad' ?>">API library: <?= $apiAvailable ? 'Available' : 'Missing' ?></div>
        <div class="chip <?= $routerConfigured ? 'ok' : 'warn' ?>">Router config: <?= $routerConfigured ? h($routerDisplayName) . ' configured' : 'Not configured' ?></div>
        <div class="chip <?= ($routerConfigured && $apiAvailable && $routerStats['identity'] !== 'Not connected') ? 'ok' : 'warn' ?>">Connection: <?= $routerStats['identity'] !== 'Not connected' ? 'Connected' : 'Offline / Untested' ?></div>
      </div>
      <div class="hero-actions">
        <a class="hero-action" href="#routerSettings" onclick="editRouterConfig(event)">Edit Router Config</a>
        <a class="hero-action secondary" href="#quickTools" onclick="jumpToConnectionTest(event)">Test Connection Again</a>
      </div>
      <div class="stats-grid">
        <div class="stat"><div class="stat-label">Router Identity</div><div class="stat-value"><?= h($routerStats['identity']) ?></div></div>
        <div class="stat"><div class="stat-label">RouterOS Version</div><div class="stat-value"><?= h($routerStats['version']) ?></div></div>
        <div class="stat"><div class="stat-label">PPPOE Users</div><div class="stat-value"><?= (int) $routerStats['ppp_secret_count'] ?></div></div>
        <div class="stat"><div class="stat-label">Active PPPOE</div><div class="stat-value"><?= (int) $routerStats['active_ppp_count'] ?></div></div>
        <div class="stat"><div class="stat-label">Profiles</div><div class="stat-value"><?= (int) $routerStats['profile_count'] ?></div></div>
        <div class="stat"><div class="stat-label">Simple Queues</div><div class="stat-value"><?= (int) $routerStats['queue_count'] ?></div></div>
      </div>
    </section>

    <?php if ($successMsg !== ''): ?>
      <div class="message success"><?= $successMsg ?></div>
    <?php endif; ?>
    <?php if ($errorMsg !== ''): ?>
      <div class="message error"><?= h($errorMsg) ?></div>
    <?php endif; ?>
    <?php if ($infoMsg !== ''): ?>
      <div class="message info"><?= h($infoMsg) ?></div>
    <?php endif; ?>

    <section class="two-column">
      <div class="panel" id="routerSettings">
        <h2>Router Settings</h2>
        <p>Save named Mikrotik routers here. If password is left blank during an update, the previously saved password will be kept.</p>
        <div class="router-switcher">
          <div>
            <label for="router_picker">Select Saved Router</label>
            <select id="router_picker" onchange="switchRouter(this.value)">
              <option value="new-router"<?= $selectedRouterId === 'new-router' ? ' selected' : '' ?>>Add New Router</option>
              <?php foreach (($configBundle['routers'] ?? []) as $savedRouter): ?>
                <option value="<?= h((string) $savedRouter['id']) ?>"<?= $selectedRouterId === (string) $savedRouter['id'] ? ' selected' : '' ?>><?= h((string) $savedRouter['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <form method="POST">
          <input type="hidden" name="action_type" value="save_settings">
          <input type="hidden" name="router_id" value="<?= h((string) $selectedRouterId) ?>">
          <div class="settings-grid">
            <div>
              <label for="router_name">Router Name</label>
              <input id="router_name" type="text" name="router_name" value="<?= h((string) ($routerConfig['name'] ?? '')) ?>" placeholder="e.g. PON-01 Router" required>
            </div>
            <div>
              <label for="router_host">Router Host / IP</label>
              <input id="router_host" type="text" name="router_host" value="<?= h((string) ($routerConfig['host'] ?? '')) ?>" placeholder="e.g. 192.168.88.1" required>
            </div>
            <div>
              <label for="router_user">Router Username</label>
              <input id="router_user" type="text" name="router_user" value="<?= h((string) ($routerConfig['user'] ?? '')) ?>" placeholder="e.g. admin" required>
            </div>
            <div>
              <label for="router_pass">Router Password</label>
              <input id="router_pass" type="password" name="router_pass" value="" placeholder="<?= ($routerConfig['pass'] ?? '') !== '' ? 'Leave blank to keep current password' : 'Enter router password' ?>">
            </div>
            <div>
              <label for="router_port">API Port</label>
              <input id="router_port" type="number" name="router_port" min="1" max="65535" value="<?= (int) ($routerConfig['port'] ?? 8728) ?>" required>
            </div>
          </div>
          <label class="inline-check">
            <input type="checkbox" name="router_ssl" <?= !empty($routerConfig['ssl']) ? 'checked' : '' ?>>
            Use SSL API connection
          </label>
          <div class="button-row">
            <button type="submit">Save Settings</button>
          </div>
        </form>
      </div>

      <div class="panel" id="quickTools">
        <h2>Quick Tools</h2>
        <p>Use this to verify the connection without making changes on the router.</p>
        <form method="POST">
          <input type="hidden" name="action_type" value="test_connection">
          <input type="hidden" name="router_id" value="<?= h((string) $selectedRouterId) ?>">
          <div class="button-row">
            <button class="secondary" type="submit" <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>Test Connection</button>
          </div>
        </form>
        <div class="helper">
          Settings are stored in <code><?= h($configPath) ?></code>. If this file does not exist yet, it will be created the first time you save the router settings from this page.
        </div>
      </div>
    </section>

    <section class="grid-actions">
      <div class="card">
        <h3>Add PPPOE User</h3>
        <p>Create a new PPPOE user on the Mikrotik router using an existing router profile.</p>
        <form method="POST">
          <input type="hidden" name="action_type" value="add_user">
          <input type="hidden" name="router_id" value="<?= h((string) $selectedRouterId) ?>">
          <label for="username">Username</label>
          <input id="username" type="text" name="username" placeholder="Enter PPPOE username" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
          <label for="password">Password</label>
          <input id="password" type="password" name="password" placeholder="Enter PPPOE password" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
          <label for="profile">Profile</label>
          <select id="profile" name="profile" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
            <?php foreach ($profileOptions as $profileOption): ?>
              <option value="<?= h($profileOption) ?>"><?= h($profileOption) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>Add User</button>
        </form>
      </div>

      <div class="card">
        <h3>Delete PPPOE User</h3>
        <p>Remove a PPPOE user from the router by entering the exact username.</p>
        <form method="POST">
          <input type="hidden" name="action_type" value="delete_user">
          <input type="hidden" name="router_id" value="<?= h((string) $selectedRouterId) ?>">
          <label for="del_username">Username</label>
          <input id="del_username" type="text" name="del_username" placeholder="Enter username to delete" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
          <button class="danger" type="submit" <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>Delete User</button>
        </form>
      </div>

      <div class="card">
        <h3>Create Simple Queue</h3>
        <p>Create bandwidth control by target IP, subnet or address-list supported value.</p>
        <form method="POST">
          <input type="hidden" name="action_type" value="create_queue">
          <input type="hidden" name="router_id" value="<?= h((string) $selectedRouterId) ?>">
          <label for="queue_name">Queue Name</label>
          <input id="queue_name" type="text" name="queue_name" placeholder="e.g. User-Queue-101" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
          <label for="target">Target IP / CIDR</label>
          <input id="target" type="text" name="target" placeholder="e.g. 192.168.10.10/32" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
          <label for="limit">Max Limit</label>
          <input id="limit" type="text" name="limit" placeholder="e.g. 5M/5M" required <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>
          <button type="submit" <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>Create Queue</button>
        </form>
      </div>

      <div class="card">
        <h3>Reboot Router</h3>
        <p>Send a reboot command to the Mikrotik device. Use only during planned maintenance.</p>
        <form method="POST" onsubmit="return confirm('Are you sure you want to reboot the router now?');">
          <input type="hidden" name="action_type" value="reboot_router">
          <input type="hidden" name="router_id" value="<?= h((string) $selectedRouterId) ?>">
          <button class="warning" type="submit" <?= (!$apiAvailable || !$routerConfigured) ? 'disabled' : '' ?>>Reboot Router</button>
        </form>
      </div>
    </section>

    <section class="two-column">
      <div class="panel list-card">
        <h2>Recent Router Data</h2>
        <p>Latest PPPOE users and queues fetched live from the router.</p>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>PPPOE User</th>
                <th>Profile</th>
                <th>Service</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($recentSecrets)): ?>
                <?php foreach ($recentSecrets as $secret): ?>
                  <tr>
                    <td><?= h((string) ($secret['name'] ?? '')) ?></td>
                    <td><?= h((string) ($secret['profile'] ?? '')) ?></td>
                    <td><?= h((string) ($secret['service'] ?? 'ppp')) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="3">No live PPPOE user data available.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Queue Name</th>
                <th>Target</th>
                <th>Max Limit</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($recentQueues)): ?>
                <?php foreach ($recentQueues as $queue): ?>
                  <tr>
                    <td><?= h((string) ($queue['name'] ?? '')) ?></td>
                    <td><?= h((string) ($queue['target'] ?? '')) ?></td>
                    <td><?= h((string) ($queue['max-limit'] ?? '')) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="3">No live queue data available.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel list-card">
        <h2>Recent Action Log</h2>
        <p>Last router-related actions performed from this panel.</p>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Action</th>
                <th>Target</th>
                <th>Status</th>
                <th>Time</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($recentLogs)): ?>
                <?php foreach ($recentLogs as $log): ?>
                  <tr>
                    <td><?= h((string) $log['action_type']) ?></td>
                    <td><?= h((string) ($log['target_name'] ?? '')) ?></td>
                    <td><span class="badge <?= $log['status'] === 'success' ? 'success' : 'failed' ?>"><?= h((string) $log['status']) ?></span></td>
                    <td><?= h((string) $log['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="4">No action log available yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </main>
  <script>
    function openDrawer() {
      document.getElementById('appDrawer').style.width = '280px';
    }

    function closeDrawer() {
      document.getElementById('appDrawer').style.width = '0';
    }

    function editRouterConfig(event) {
      if (event) {
        event.preventDefault();
      }

      const panel = document.getElementById('routerSettings');
      const hostInput = document.getElementById('router_host');
      if (panel) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      if (hostInput) {
        window.setTimeout(function () {
          hostInput.focus();
          hostInput.select();
        }, 220);
      }
    }

    function jumpToConnectionTest(event) {
      if (event) {
        event.preventDefault();
      }

      const panel = document.getElementById('quickTools');
      if (panel) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }
  </script>
</body>
</html>
