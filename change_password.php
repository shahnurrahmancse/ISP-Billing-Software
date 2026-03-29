<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$userid = $_GET['id'] ?? null;
if (!$userid) {
    echo "Invalid User ID.";
    exit();
}

// ইউজার চেক
$sql = "SELECT username, fullname FROM users WHERE userid = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $userid);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    echo "User not found.";
    exit();
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($new_password) || empty($confirm_password)) {
        $error = "Both password fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($new_password) < 4) {
        $error = "Password must be at least 4 characters long.";
    } else {
        // পাসওয়ার্ড হ্যাশ করে আপডেট
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        $update_sql = "UPDATE users SET userpassword = ? WHERE userid = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("si", $hashed_password, $userid);

        if ($update_stmt->execute()) {
            $message = "Password changed successfully.";
        } else {
            $error = "Error updating password. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8" />
  <title>Change Password - <?= htmlspecialchars($user['fullname']) ?></title>
  <style>
    body {
      font-family: Arial, sans-serif;
      background-color: #f4f7f8;
      margin: 0; padding: 0;
      color: #333;
    }
    .navbar {
      background-color: #2c3e50;
      color: white;
      padding: 15px 25px;
      display: flex; justify-content: space-between; align-items: center;
      font-weight: 600;
      font-size: 18px;
    }
    .navbar a {
      color: white;
      text-decoration: none;
      margin-left: 25px;
      font-weight: 600;
      transition: color 0.3s ease;
    }
    .navbar a:hover {
      color: #1abc9c;
    }
    .container {
      max-width: 450px;
      margin: 60px auto;
      background: #fff;
      padding: 30px 35px;
      border-radius: 10px;
      box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }
    h2 {
      text-align: center;
      margin-bottom: 30px;
      color: #34495e;
      font-size: 26px;
    }
    form label {
      display: block;
      margin-bottom: 8px;
      font-weight: 600;
      color: #2c3e50;
    }
    form input[type="password"] {
      width: 100%;
      padding: 10px 12px;
      margin-bottom: 20px;
      border: 1px solid #ccc;
      border-radius: 6px;
      font-size: 15px;
    }
    .show-password {
      margin-bottom: 20px;
      user-select: none;
      font-size: 14px;
      color: #555;
    }
    form button {
      width: 100%;
      padding: 12px;
      background-color: #e67e22;
      border: none;
      border-radius: 8px;
      color: white;
      font-weight: 700;
      font-size: 16px;
      cursor: pointer;
      transition: background-color 0.3s ease;
    }
    form button:hover {
      background-color: #d35400;
    }
    .message {
      margin-bottom: 15px;
      padding: 10px;
      border-radius: 6px;
      font-weight: 600;
      text-align: center;
    }
    .message.success {
      background-color: #2ecc71;
      color: white;
    }
    .message.error {
      background-color: #e74c3c;
      color: white;
    }
    .back-link {
      display: block;
      margin-top: 25px;
      text-align: center;
      font-weight: 600;
      color: #3498db;
      text-decoration: none;
    }
    .back-link:hover {
      text-decoration: underline;
    }
  </style>
  <script>
    function togglePasswordVisibility() {
      const newPass = document.getElementById('new_password');
      const confirmPass = document.getElementById('confirm_password');
      const checked = document.getElementById('show_password').checked;
      newPass.type = checked ? 'text' : 'password';
      confirmPass.type = checked ? 'text' : 'password';
    }
  </script>
</head>
<body>

<div class="navbar">
  <div>Admin Panel</div>
  <div>
    <a href="admin_dashboard.php">Dashboard</a>
    <a href="admin_logout.php">Logout</a>
  </div>
</div>

<div class="container">
  <h2>Change Password for <?= htmlspecialchars($user['fullname']) ?></h2>

  <?php if ($message): ?>
    <div class="message success"><?= $message ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="message error"><?= $error ?></div>
  <?php endif; ?>

  <form method="POST" action="">
    <label for="new_password">New Password</label>
    <input type="password" id="new_password" name="new_password" required minlength="4" />

    <label for="confirm_password">Confirm Password</label>
    <input type="password" id="confirm_password" name="confirm_password" required minlength="4" />

    <label class="show-password">
      <input type="checkbox" id="show_password" onclick="togglePasswordVisibility()" /> Show Password
    </label>

    <button type="submit">Change Password</button>
  </form>

  <a class="back-link" href="user_view.php?id=<?= htmlspecialchars($userid) ?>">← Back to User Details</a>
</div>

</body>
</html>

<?php
$conn->close();
?>
