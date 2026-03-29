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

$message = '';
$success = false;

if (isset($_GET['id'])) {
  $admin_id = intval($_GET['id']);

  // নিজেকে ডিলিট করতে পারবে না
  if ($admin_id == $_SESSION['admin_id']) {
    $message = "You cannot delete your own admin account.";
  } else {
    // ডিলিট অপারেশন
    $stmt = $conn->prepare("DELETE FROM admins WHERE admin_id = ?");
    $stmt->bind_param("i", $admin_id);
    if ($stmt->execute()) {
      $success = true;
      $message = "Admin deleted successfully.";
    } else {
      $message = "Error deleting admin.";
    }
    $stmt->close();
  }
} else {
  $message = "Invalid request. No ID provided.";
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <title>Delete Admin</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <style>
    body {
      font-family: 'Segoe UI', sans-serif;
      background-color: #f0f2f5;
      margin: 0;
      padding: 0;
    }

    .container {
      max-width: 600px;
      margin: 100px auto;
      background-color: #fff;
      padding: 30px;
      border-radius: 10px;
      text-align: center;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    h2 {
      color: #333;
    }

    .message {
      font-size: 18px;
      margin: 20px 0;
      color: <?= $success ? '#28a745' : '#dc3545' ?>;
    }

    .btn {
      padding: 10px 18px;
      background-color: #007bff;
      color: white;
      border: none;
      border-radius: 6px;
      text-decoration: none;
      font-size: 15px;
      margin-top: 20px;
      display: inline-block;
    }

    .btn:hover {
      background-color: #0056b3;
    }

    @media (max-width: 600px) {
      .container {
        margin: 40px 20px;
        padding: 20px;
      }

      .btn {
        width: 100%;
      }
    }
  </style>
</head>
<body>

<div class="container">
  <h2>🗑️ Delete Admin</h2>
  <div class="message"><?= htmlspecialchars($message) ?></div>
  <a href="manage_admin.php" class="btn">← Back to Manage Admin</a>
</div>

</body>
</html>
