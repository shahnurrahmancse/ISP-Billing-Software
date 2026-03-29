<?php
session_start();

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();

$emailColumnExists = false;
$columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'email'");
if ($columnCheck && $columnCheck->num_rows > 0) {
    $emailColumnExists = true;
}

if (!$emailColumnExists) {
    $conn->query("ALTER TABLE users ADD COLUMN email VARCHAR(120) DEFAULT NULL");
}

$conn->query(
    "CREATE TABLE IF NOT EXISTS password_reset_otps (
        id INT AUTO_INCREMENT PRIMARY KEY,
        account_type VARCHAR(20) NOT NULL,
        account_id INT NOT NULL,
        email VARCHAR(120) NOT NULL,
        otp_code VARCHAR(6) NOT NULL,
        expires_at DATETIME NOT NULL,
        verified_at DATETIME DEFAULT NULL,
        used_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_account_lookup (account_type, account_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

if (!isset($_SESSION['password_reset_flow']) || !is_array($_SESSION['password_reset_flow'])) {
    $_SESSION['password_reset_flow'] = [];
}

$flow = $_SESSION['password_reset_flow'];
$statusMessage = '';
$statusType = '';
$statusDetail = '';
$activeStep = isset($flow['verified']) && $flow['verified'] === true
    ? 'reset'
    : ((isset($flow['otp_sent']) && $flow['otp_sent'] === true) ? 'verify' : 'request');
$accountType = $flow['account_type'] ?? 'user';
$identifier = $flow['identifier'] ?? '';
$emailInput = $flow['email'] ?? '';
$otpInput = '';

function sendOtpMail(string $recipientEmail, string $otpCode): array
{
    $subject = 'SR Communication Password Reset OTP';
    $message = "Your SR Communication password reset OTP is: {$otpCode}\n\n"
        . "This code will expire in 10 minutes.\n"
        . "If you did not request a password reset, please ignore this email.";
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/plain; charset=UTF-8',
        'From: SR Communication <no-reply@srcommunication.local>',
        'Reply-To: no-reply@srcommunication.local',
        'X-Mailer: PHP/' . phpversion(),
    ];

    $sent = @mail($recipientEmail, $subject, $message, implode("\r\n", $headers));

    return [
        'sent' => $sent,
        'fallback_otp' => $sent ? '' : $otpCode,
    ];
}

function findAccount(mysqli $conn, string $accountType, string $identifier, string $emailInput): ?array
{
    if ($accountType === 'admin') {
        $stmt = $conn->prepare(
            "SELECT admin_id AS account_id, admin_username AS username, email, admin_password AS password_hash
             FROM admins
             WHERE (admin_username = ? OR email = ?) AND email = ?
             LIMIT 1"
        );
        $stmt->bind_param('sss', $identifier, $identifier, $emailInput);
    } else {
        $stmt = $conn->prepare(
            "SELECT userid AS account_id, username, email, userpassword AS password_hash
             FROM users
             WHERE username = ? AND email = ?
             LIMIT 1"
        );
        $stmt->bind_param('ss', $identifier, $emailInput);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $account = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $account ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? 'request_otp';

    if ($formAction === 'request_otp') {
        $accountType = strtolower(trim($_POST['account_type'] ?? 'user'));
        $identifier = trim($_POST['login_identifier'] ?? '');
        $emailInput = trim($_POST['email'] ?? '');

        if (!in_array($accountType, ['admin', 'user'], true)) {
            $accountType = 'user';
        }

        if ($identifier === '' || $emailInput === '') {
            $statusMessage = 'Please enter the required account information and registered email.';
            $statusType = 'error';
        } else {
            $account = findAccount($conn, $accountType, $identifier, $emailInput);

            if (!$account) {
                $statusMessage = $accountType === 'admin'
                    ? 'No admin account matched the provided username/email and registered email address.'
                    : 'No user account matched the provided username and registered email address.';
                $statusType = 'error';
            } else {
                $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expiresAt = date('Y-m-d H:i:s', time() + 600);

                $clearStmt = $conn->prepare(
                    "UPDATE password_reset_otps
                     SET used_at = NOW()
                     WHERE account_type = ? AND account_id = ? AND used_at IS NULL"
                );
                $clearStmt->bind_param('si', $accountType, $account['account_id']);
                $clearStmt->execute();
                $clearStmt->close();

                $insertStmt = $conn->prepare(
                    "INSERT INTO password_reset_otps (account_type, account_id, email, otp_code, expires_at)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $insertStmt->bind_param(
                    'sisss',
                    $accountType,
                    $account['account_id'],
                    $emailInput,
                    $otpCode,
                    $expiresAt
                );

                if ($insertStmt->execute()) {
                    $otpId = (int) $conn->insert_id;
                    $mailResult = sendOtpMail($emailInput, $otpCode);

                    if ($mailResult['sent']) {
                        $_SESSION['password_reset_flow'] = [
                            'otp_id' => $otpId,
                            'account_type' => $accountType,
                            'account_id' => (int) $account['account_id'],
                            'identifier' => $identifier,
                            'email' => $emailInput,
                            'otp_sent' => true,
                            'verified' => false,
                        ];
                        $flow = $_SESSION['password_reset_flow'];
                        $activeStep = 'verify';
                        $statusMessage = 'OTP has been sent to your registered email. Please verify it to continue.';
                        $statusType = 'success';
                    } else {
                        $_SESSION['password_reset_flow'] = [
                            'otp_id' => $otpId,
                            'account_type' => $accountType,
                            'account_id' => (int) $account['account_id'],
                            'identifier' => $identifier,
                            'email' => $emailInput,
                            'otp_sent' => true,
                            'verified' => false,
                        ];
                        $flow = $_SESSION['password_reset_flow'];
                        $activeStep = 'verify';
                        $statusMessage = 'Mail server is not configured on this local server. For testing, use the OTP shown below.';
                        $statusType = 'error';
                        $statusDetail = 'Test OTP: ' . $mailResult['fallback_otp'];
                    }
                } else {
                    $statusMessage = 'OTP request could not be created right now. Please try again.';
                    $statusType = 'error';
                }

                $insertStmt->close();
            }
        }
    } elseif ($formAction === 'verify_otp') {
        $otpInput = trim($_POST['otp_code'] ?? '');

        if (!isset($flow['otp_id'], $flow['account_type'], $flow['account_id']) || !$flow['otp_sent']) {
            $statusMessage = 'Please request a new OTP first.';
            $statusType = 'error';
            $activeStep = 'request';
        } elseif (!preg_match('/^\d{6}$/', $otpInput)) {
            $statusMessage = 'Please enter a valid 6-digit OTP.';
            $statusType = 'error';
            $activeStep = 'verify';
        } else {
            $stmt = $conn->prepare(
                "SELECT id, otp_code, expires_at, used_at
                 FROM password_reset_otps
                 WHERE id = ? AND account_type = ? AND account_id = ?
                 LIMIT 1"
            );
            $stmt->bind_param('isi', $flow['otp_id'], $flow['account_type'], $flow['account_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $otpRow = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$otpRow || $otpRow['used_at'] !== null) {
                $statusMessage = 'This OTP is no longer valid. Please request a new one.';
                $statusType = 'error';
                $activeStep = 'request';
                $_SESSION['password_reset_flow'] = [];
            } elseif (strtotime($otpRow['expires_at']) < time()) {
                $expireStmt = $conn->prepare("UPDATE password_reset_otps SET used_at = NOW() WHERE id = ?");
                $expireStmt->bind_param('i', $flow['otp_id']);
                $expireStmt->execute();
                $expireStmt->close();
                $statusMessage = 'OTP has expired. Please request a new one.';
                $statusType = 'error';
                $activeStep = 'request';
                $_SESSION['password_reset_flow'] = [];
            } elseif (!hash_equals($otpRow['otp_code'], $otpInput)) {
                $statusMessage = 'OTP did not match. Please try again.';
                $statusType = 'error';
                $activeStep = 'verify';
            } else {
                $verifyStmt = $conn->prepare("UPDATE password_reset_otps SET verified_at = NOW() WHERE id = ?");
                $verifyStmt->bind_param('i', $flow['otp_id']);
                $verifyStmt->execute();
                $verifyStmt->close();

                $_SESSION['password_reset_flow']['verified'] = true;
                $flow = $_SESSION['password_reset_flow'];
                $activeStep = 'reset';
                $statusMessage = 'OTP verified successfully. You can now set a new password.';
                $statusType = 'success';
            }
        }
    } elseif ($formAction === 'reset_password') {
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!isset($flow['otp_id'], $flow['account_type'], $flow['account_id']) || !$flow['verified']) {
            $statusMessage = 'Please complete OTP verification first.';
            $statusType = 'error';
            $activeStep = 'request';
        } elseif (strlen($newPassword) < 6) {
            $statusMessage = 'New password must be at least 6 characters long.';
            $statusType = 'error';
            $activeStep = 'reset';
        } elseif ($newPassword !== $confirmPassword) {
            $statusMessage = 'New password and confirm password did not match.';
            $statusType = 'error';
            $activeStep = 'reset';
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

            if ($flow['account_type'] === 'admin') {
                $updateStmt = $conn->prepare("UPDATE admins SET admin_password = ? WHERE admin_id = ?");
            } else {
                $updateStmt = $conn->prepare("UPDATE users SET userpassword = ? WHERE userid = ?");
            }

            $updateStmt->bind_param('si', $hashedPassword, $flow['account_id']);
            $passwordUpdated = $updateStmt->execute();
            $updateStmt->close();

            if ($passwordUpdated) {
                $finishStmt = $conn->prepare("UPDATE password_reset_otps SET used_at = NOW() WHERE id = ?");
                $finishStmt->bind_param('i', $flow['otp_id']);
                $finishStmt->execute();
                $finishStmt->close();

                $_SESSION['password_reset_flow'] = [];
                $activeStep = 'request';
                $accountType = 'user';
                $identifier = '';
                $emailInput = '';
                $statusMessage = 'Password has been reset successfully. You can now log in with the new password.';
                $statusType = 'success';
            } else {
                $statusMessage = 'Password could not be updated right now. Please try again.';
                $statusType = 'error';
                $activeStep = 'reset';
            }
        }
    } elseif ($formAction === 'start_over') {
        $_SESSION['password_reset_flow'] = [];
        $flow = [];
        $activeStep = 'request';
        $accountType = 'user';
        $identifier = '';
        $emailInput = '';
        $statusMessage = 'Password reset flow has been cleared. You can start again.';
        $statusType = 'success';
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
  <title>Forgot Password</title>
  <style>
    :root {
      --bg: #edf4ff;
      --card: rgba(255, 255, 255, 0.96);
      --primary: #123b69;
      --primary-soft: #2e77c8;
      --text: #162033;
      --muted: #64748b;
      --border: rgba(18, 59, 105, 0.12);
      --success: #0b8f5a;
      --success-bg: rgba(11, 143, 90, 0.10);
      --danger: #d64545;
      --danger-bg: rgba(214, 69, 69, 0.10);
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
      width: min(720px, calc(100% - 32px));
      margin: auto;
      padding: 40px 0;
    }

    .card {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 28px;
      box-shadow: var(--shadow);
      overflow: hidden;
    }

    .hero {
      padding: 30px 32px 18px;
      background: linear-gradient(145deg, rgba(18, 59, 105, 0.96), rgba(46, 119, 200, 0.88));
      color: #fff;
    }

    .hero-badge {
      display: inline-flex;
      align-items: center;
      padding: 8px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
      letter-spacing: 0.3px;
    }

    .hero h1 {
      margin-top: 16px;
      font-size: clamp(28px, 4vw, 38px);
    }

    .hero p {
      margin-top: 12px;
      max-width: 560px;
      line-height: 1.7;
      color: rgba(255, 255, 255, 0.82);
      font-size: 14px;
    }

    .content {
      padding: 28px 32px 32px;
    }

    .stepper {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
      margin-bottom: 22px;
    }

    .step {
      padding: 14px 16px;
      border-radius: 18px;
      background: #f4f8ff;
      border: 1px solid rgba(18, 59, 105, 0.08);
      color: var(--muted);
    }

    .step.active {
      background: linear-gradient(135deg, rgba(46, 119, 200, 0.16), rgba(18, 59, 105, 0.12));
      border-color: rgba(46, 119, 200, 0.26);
      color: var(--primary);
    }

    .step span {
      display: block;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.7px;
      margin-bottom: 4px;
      font-weight: 700;
    }

    .step strong {
      font-size: 15px;
      line-height: 1.5;
    }

    .status-msg {
      margin-bottom: 18px;
      padding: 14px 16px;
      border-radius: 16px;
      font-size: 14px;
      line-height: 1.6;
      font-weight: 600;
    }

    .status-msg.success {
      background: var(--success-bg);
      color: var(--success);
      border: 1px solid rgba(11, 143, 90, 0.18);
    }

    .status-msg.error {
      background: var(--danger-bg);
      color: var(--danger);
      border: 1px solid rgba(214, 69, 69, 0.18);
    }

    .grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
    }

    .field {
      margin-bottom: 18px;
    }

    .field.full {
      grid-column: 1 / -1;
    }

    .field label {
      display: block;
      margin-bottom: 8px;
      font-size: 14px;
      font-weight: 700;
    }

    .field input,
    .field select {
      width: 100%;
      border: 1px solid var(--border);
      background: #f9fbff;
      border-radius: 14px;
      padding: 14px 15px;
      font-size: 15px;
      font-family: inherit;
      outline: none;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .field input:focus,
    .field select:focus {
      border-color: var(--primary-soft);
      box-shadow: 0 0 0 4px rgba(46, 119, 200, 0.12);
    }

    .hint,
    .summary {
      margin-top: 6px;
      color: var(--muted);
      font-size: 12px;
      line-height: 1.6;
    }

    .panel {
      padding: 20px;
      border-radius: 22px;
      background: #fbfdff;
      border: 1px solid rgba(18, 59, 105, 0.08);
    }

    .panel h2 {
      color: var(--primary);
      margin-bottom: 8px;
      font-size: 20px;
    }

    .panel p {
      color: var(--muted);
      font-size: 13px;
      line-height: 1.7;
      margin-bottom: 20px;
    }

    .actions {
      margin-top: 20px;
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
    }

    .btn {
      border: 0;
      border-radius: 14px;
      padding: 14px 18px;
      font-size: 15px;
      font-weight: 700;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .btn-primary {
      background: linear-gradient(135deg, var(--primary-soft), var(--primary));
      color: #fff;
      box-shadow: 0 18px 34px rgba(18, 59, 105, 0.18);
      min-width: 190px;
    }

    .btn-secondary {
      background: #eef5ff;
      color: var(--primary);
      border: 1px solid rgba(18, 59, 105, 0.12);
      min-width: 160px;
    }

    .btn-text {
      background: transparent;
      color: var(--muted);
      border: 1px dashed rgba(18, 59, 105, 0.16);
    }

    .info-panel {
      margin-top: 18px;
      padding: 18px;
      border-radius: 20px;
      background: #f5f9ff;
      border: 1px dashed rgba(18, 59, 105, 0.18);
      color: var(--muted);
      font-size: 13px;
      line-height: 1.8;
    }

    footer {
      padding: 16px;
      text-align: center;
      color: #5f6f85;
      font-size: 13px;
    }

    @media (max-width: 720px) {
      .page-shell {
        width: min(100% - 20px, 720px);
        padding: 20px 0;
      }

      .hero,
      .content {
        padding-left: 22px;
        padding-right: 22px;
      }

      .grid,
      .stepper {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body>
  <main class="page-shell">
    <section class="card">
      <div class="hero">
        <span class="hero-badge">SR Communication</span>
        <h1>Reset Password With OTP</h1>
        <p>Enter the account details and registered email, verify the OTP sent to that email, then set a new password. This keeps the reset flow cleaner for both admin and user accounts.</p>
      </div>

      <div class="content">
        <div class="stepper">
          <div class="step <?= $activeStep === 'request' ? 'active' : '' ?>">
            <span>Step 1</span>
            <strong>Request OTP</strong>
          </div>
          <div class="step <?= $activeStep === 'verify' ? 'active' : '' ?>">
            <span>Step 2</span>
            <strong>Verify Email OTP</strong>
          </div>
          <div class="step <?= $activeStep === 'reset' ? 'active' : '' ?>">
            <span>Step 3</span>
            <strong>Set New Password</strong>
          </div>
        </div>

        <?php if ($statusMessage !== ''): ?>
          <div class="status-msg <?= $statusType === 'success' ? 'success' : 'error' ?>">
            <?= htmlspecialchars($statusMessage) ?>
            <?php if ($statusDetail !== ''): ?>
              <div style="margin-top: 8px; font-size: 13px; font-weight: 700;">
                <?= htmlspecialchars($statusDetail) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($activeStep === 'request'): ?>
          <div class="panel">
            <h2>Send OTP</h2>
            <p>Use the registered email already saved with the account. For current user accounts, reset by email will work once that user has an email stored in the system.</p>

            <form method="POST" action="forgot_password.php">
              <input type="hidden" name="form_action" value="request_otp">

              <div class="grid">
                <div class="field">
                  <label for="account_type">Account Type</label>
                  <select id="account_type" name="account_type" required>
                    <option value="user" <?= $accountType === 'user' ? 'selected' : '' ?>>User</option>
                    <option value="admin" <?= $accountType === 'admin' ? 'selected' : '' ?>>Admin</option>
                  </select>
                </div>

                <div class="field">
                  <label for="login_identifier">Username / Admin Email</label>
                  <input
                    type="text"
                    id="login_identifier"
                    name="login_identifier"
                    value="<?= htmlspecialchars($identifier) ?>"
                    placeholder="Enter username or admin email"
                    required
                  >
                  <div class="hint">For admin accounts, username or email works. For users, use the username.</div>
                </div>

                <div class="field full">
                  <label for="email">Registered Email</label>
                  <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= htmlspecialchars($emailInput) ?>"
                    placeholder="Enter the registered email address"
                    required
                  >
                  <div class="hint">OTP will be sent to this email if it matches the account record.</div>
                </div>
              </div>

              <div class="actions">
                <button type="submit" class="btn btn-primary">Send OTP</button>
                <a href="login.php" class="btn btn-secondary">Back to Login</a>
              </div>
            </form>
          </div>
        <?php elseif ($activeStep === 'verify'): ?>
          <div class="panel">
            <h2>Verify OTP</h2>
            <p>We sent a 6-digit OTP to your email. Enter it here to continue to the password reset step.</p>

            <div class="summary">
              Account: <?= htmlspecialchars(ucfirst($flow['account_type'] ?? 'user')) ?> |
              Identifier: <?= htmlspecialchars($flow['identifier'] ?? '') ?> |
              Email: <?= htmlspecialchars($flow['email'] ?? '') ?>
            </div>

            <form method="POST" action="forgot_password.php">
              <input type="hidden" name="form_action" value="verify_otp">

              <div class="field" style="margin-top: 18px;">
                <label for="otp_code">OTP Code</label>
                <input
                  type="text"
                  id="otp_code"
                  name="otp_code"
                  value="<?= htmlspecialchars($otpInput) ?>"
                  placeholder="Enter 6-digit OTP"
                  maxlength="6"
                  inputmode="numeric"
                  required
                >
              </div>

              <div class="actions">
                <button type="submit" class="btn btn-primary">Verify OTP</button>
              </div>
            </form>
          </div>
        <?php else: ?>
          <div class="panel">
            <h2>Create New Password</h2>
            <p>Your OTP has been verified. Enter the new password below and confirm it once more.</p>

            <div class="summary">
              Reset for: <?= htmlspecialchars(ucfirst($flow['account_type'] ?? 'user')) ?> |
              Identifier: <?= htmlspecialchars($flow['identifier'] ?? '') ?>
            </div>

            <form method="POST" action="forgot_password.php">
              <input type="hidden" name="form_action" value="reset_password">

              <div class="grid" style="margin-top: 18px;">
                <div class="field">
                  <label for="new_password">New Password</label>
                  <input
                    type="password"
                    id="new_password"
                    name="new_password"
                    placeholder="Enter new password"
                    required
                  >
                </div>

                <div class="field">
                  <label for="confirm_password">Confirm Password</label>
                  <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Confirm new password"
                    required
                  >
                </div>
              </div>

              <div class="actions">
                <button type="submit" class="btn btn-primary">Update Password</button>
              </div>
            </form>
          </div>
        <?php endif; ?>

        <div class="actions" style="margin-top: 16px;">
          <form method="POST" action="forgot_password.php">
            <input type="hidden" name="form_action" value="start_over">
            <button type="submit" class="btn btn-text">Start Over</button>
          </form>
        </div>

        <div class="info-panel">
          Note: OTP email delivery uses PHP `mail()`. On XAMPP or local Windows setups, outgoing mail must be configured first for real email delivery. Also, user email-based reset will only work for user accounts that already have an email saved in the database.
        </div>
      </div>
    </section>
  </main>

  <footer>&copy; <?= date('Y'); ?> SR Communication. All rights reserved.</footer>
</body>
</html>
