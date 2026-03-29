<?php
session_start();

if (isset($_SESSION['admin_id'])) {
    header("Location: admin_dashboard.php");
    exit();
}

if (isset($_SESSION['userid'])) {
    header("Location: dashboard.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();

$loginError = '';
$loginId = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $loginId = trim($_POST['login_id'] ?? $_POST['user_input'] ?? $_POST['username'] ?? '');
    $passwordInput = $_POST['password'] ?? $_POST['userpassword'] ?? '';

    if ($loginId === '' || $passwordInput === '') {
        $loginError = "Username or password cannot be empty.";
    } else {
        $adminStmt = $conn->prepare("SELECT admin_id, admin_name, admin_username, admin_password FROM admins WHERE admin_username = ? OR email = ? LIMIT 1");
        $adminStmt->bind_param("ss", $loginId, $loginId);
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        $admin = $adminResult ? $adminResult->fetch_assoc() : null;
        $adminStmt->close();

        if ($admin && password_verify($passwordInput, $admin['admin_password'])) {
            $_SESSION['admin_id'] = $admin['admin_id'];
            $_SESSION['admin_name'] = $admin['admin_name'];
            $_SESSION['admin_username'] = $admin['admin_username'];
            unset($_SESSION['userid'], $_SESSION['username']);
            header("Location: admin_dashboard.php");
            exit();
        }

        $userStmt = $conn->prepare("SELECT userid, username, userpassword FROM users WHERE username = ? LIMIT 1");
        $userStmt->bind_param("s", $loginId);
        $userStmt->execute();
        $userResult = $userStmt->get_result();
        $user = $userResult ? $userResult->fetch_assoc() : null;
        $userStmt->close();

        if ($user && password_verify($passwordInput, $user['userpassword'])) {
            $_SESSION['userid'] = $user['userid'];
            $_SESSION['username'] = $user['username'];
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_username']);
            header("Location: dashboard.php");
            exit();
        }

        $loginError = "Invalid login credentials. Please try again.";
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login</title>
  <style>
    :root {
      --bg: #edf4ff;
      --card: rgba(255, 255, 255, 0.96);
      --primary: #123b69;
      --primary-soft: #2e77c8;
      --text: #162033;
      --muted: #64748b;
      --border: rgba(18, 59, 105, 0.12);
      --danger: #d64545;
      --shadow: 0 24px 60px rgba(18, 42, 72, 0.16);
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      min-height: 100vh;
      font-family: "Segoe UI", sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(46, 119, 200, 0.20), transparent 24%),
        radial-gradient(circle at bottom right, rgba(18, 59, 105, 0.14), transparent 22%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
      display: flex;
      flex-direction: column;
    }

    .page-shell {
      width: min(520px, calc(100% - 32px));
      margin: auto;
      display: flex;
      justify-content: center;
      align-items: stretch;
      padding: 40px 0;
    }

    .brand-panel,
    .login-panel {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 24px;
      box-shadow: var(--shadow);
    }

    .brand-panel {
      display: none;
      padding: 42px;
      flex-direction: column;
      justify-content: space-between;
      background:
        linear-gradient(150deg, rgba(18, 59, 105, 0.96), rgba(46, 119, 200, 0.88)),
        #123b69;
      color: #fff;
      overflow: hidden;
      position: relative;
    }

    .brand-panel::after {
      content: "";
      position: absolute;
      inset: auto -80px -80px auto;
      width: 220px;
      height: 220px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.08);
    }

    .eyebrow {
      display: inline-flex;
      width: fit-content;
      padding: 8px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
      letter-spacing: 0.4px;
    }

    .brand-panel h1 {
      margin-top: 18px;
      font-size: clamp(30px, 4vw, 42px);
      line-height: 1.15;
    }

    .brand-panel p {
      margin-top: 16px;
      max-width: 520px;
      color: rgba(255, 255, 255, 0.82);
      line-height: 1.7;
      font-size: 15px;
    }

    .feature-list {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
      margin-top: 28px;
    }

    .feature-item {
      padding: 16px 18px;
      border-radius: 18px;
      background: rgba(255, 255, 255, 0.10);
      border: 1px solid rgba(255, 255, 255, 0.12);
      backdrop-filter: blur(8px);
    }

    .feature-item strong {
      display: block;
      margin-bottom: 8px;
      font-size: 15px;
    }

    .feature-item span {
      color: rgba(255, 255, 255, 0.78);
      font-size: 13px;
      line-height: 1.6;
    }

    .login-panel {
      padding: 38px 34px;
      width: 100%;
      max-width: 520px;
      margin: 0 auto;
    }

    .login-panel h2 {
      font-size: 30px;
      color: var(--primary);
      margin-bottom: 10px;
    }

    .login-panel .copy {
      color: var(--muted);
      line-height: 1.7;
      margin-bottom: 24px;
      font-size: 14px;
    }

    .field {
      margin-bottom: 18px;
    }

    .field label {
      display: block;
      font-size: 14px;
      font-weight: 600;
      margin-bottom: 8px;
    }

    .field input {
      width: 100%;
      padding: 14px 15px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: #f9fbff;
      font-size: 15px;
      outline: none;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .field input:focus {
      border-color: var(--primary-soft);
      box-shadow: 0 0 0 4px rgba(46, 119, 200, 0.12);
    }

    .error-msg {
      margin-bottom: 16px;
      padding: 12px 14px;
      border-radius: 14px;
      background: rgba(214, 69, 69, 0.10);
      color: var(--danger);
      border: 1px solid rgba(214, 69, 69, 0.18);
      font-size: 14px;
      font-weight: 600;
    }

    .login-btn {
      width: 100%;
      border: 0;
      border-radius: 14px;
      padding: 14px 18px;
      background: linear-gradient(135deg, var(--primary-soft), var(--primary));
      color: #fff;
      font-size: 16px;
      font-weight: 700;
      cursor: pointer;
      box-shadow: 0 18px 34px rgba(18, 59, 105, 0.18);
    }

    .login-btn:hover {
      filter: brightness(1.03);
    }

    .utility-row {
      display: flex;
      justify-content: flex-end;
      margin: -4px 0 18px;
    }

    .forgot-link {
      color: var(--primary);
      font-size: 13px;
      font-weight: 600;
      text-decoration: none;
    }

    .forgot-link:hover {
      color: var(--primary-soft);
      text-decoration: underline;
    }

    .helper-note {
      margin-top: 18px;
      padding: 14px 16px;
      border-radius: 16px;
      background: #f5f9ff;
      color: var(--muted);
      border: 1px dashed rgba(18, 59, 105, 0.18);
      font-size: 13px;
      line-height: 1.7;
    }

    footer {
      padding: 16px;
      text-align: center;
      color: #5f6f85;
      font-size: 13px;
    }

    @media (max-width: 900px) {
      .page-shell {
        width: min(520px, calc(100% - 20px));
        padding: 22px 0;
      }

      .brand-panel,
      .login-panel {
        padding: 28px 22px;
      }
    }

    @media (max-width: 520px) {
      .page-shell {
        width: min(100% - 20px, 520px);
      }

      .login-panel h2 {
        font-size: 26px;
      }
    }
  </style>
</head>
<body>
  <main class="page-shell">
    <section class="brand-panel">
      <div>
        <span class="eyebrow">SR Communication</span>
      </div>
    </section>

    <section class="login-panel">
      <h2>Login</h2>
      <p class="copy">Enter a username or admin email. The system detects the account type and sends it to the correct dashboard.</p>

      <?php if ($loginError !== ''): ?>
        <div class="error-msg"><?= htmlspecialchars($loginError) ?></div>
      <?php endif; ?>

      <form method="POST" action="login.php">
        <div class="field">
          <label for="login_id">Username / Admin Email</label>
          <input
            type="text"
            id="login_id"
            name="login_id"
            value="<?= htmlspecialchars($loginId) ?>"
            placeholder="Enter username or admin email"
            required
            autofocus
          >
        </div>

        <div class="field">
          <label for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="Enter password"
            required
          >
        </div>

        <div class="utility-row">
          <a class="forgot-link" href="forgot_password.php">Forgot password?</a>
        </div>

        <button type="submit" class="login-btn">Login Now</button>
      </form>

      <div class="helper-note">
        Admin credentials are checked first, then user credentials. If the same identifier exists in both roles, a valid admin credential will open the admin dashboard.
      </div>
    </section>
  </main>

  <footer>&copy; <?= date("Y"); ?> SR Communication. All rights reserved.</footer>
</body>
</html>
