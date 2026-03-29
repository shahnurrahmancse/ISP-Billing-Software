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

$sql = "SELECT * FROM users WHERE userid = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $userid);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    echo "User not found.";
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8" />
  <title>View User - <?= htmlspecialchars($user['fullname']) ?></title>
  <style>
    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background-color: #f9fafb;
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
      max-width: 800px;
      margin: 40px auto;
      background: #fff;
      padding: 30px 40px;
      border-radius: 12px;
      box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }
    h2 {
      text-align: center;
      margin-bottom: 30px;
      color: #34495e;
      font-size: 28px;
    }
    .info-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 30px 60px;
    }
    .info label {
      font-weight: 700;
      display: block;
      margin-bottom: 6px;
      color: #2c3e50;
      font-size: 16px;
    }
    .info div {
      font-size: 16px;
      color: #555;
      word-wrap: break-word;
    }
    .billing-date {
      background-color: #1abc9c;
      color: white;
      padding: 10px 15px;
      border-radius: 8px;
      font-weight: 700;
      font-size: 17px;
      max-width: fit-content;
      box-shadow: 0 2px 8px rgba(26, 188, 156, 0.4);
    }
    .btn-back, .btn-change-pass {
      display: inline-block;
      margin-top: 40px;
      padding: 12px 20px;
      text-decoration: none;
      border-radius: 8px;
      font-weight: 600;
      box-shadow: 0 3px 8px rgba(0,0,0,0.15);
      cursor: pointer;
      transition: background-color 0.3s ease;
      user-select: none;
    }
    .btn-back {
      background-color: #3498db;
      color: white;
      box-shadow: 0 3px 8px rgba(52, 152, 219, 0.4);
    }
    .btn-back:hover {
      background-color: #217dbb;
    }
    .btn-change-pass {
      background-color: #e67e22;
      color: white;
      margin-left: 15px;
      box-shadow: 0 3px 8px rgba(230, 126, 34, 0.4);
    }
    .btn-change-pass:hover {
      background-color: #d35400;
    }
    @media (max-width: 600px) {
      .info-grid {
        grid-template-columns: 1fr;
      }
      .btn-change-pass {
        margin-left: 0;
        margin-top: 15px;
        display: block;
      }
      .btn-back {
        display: block;
      }
    }
  </style>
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
  <h2>👤 User Details: <?= htmlspecialchars($user['fullname']) ?></h2>

  <div class="info-grid">

    <div class="info">
      <label>Username (English):</label>
      <div><?= htmlspecialchars($user['username']) ?></div>
    </div>

    <div class="info">
      <label>Full Name (Bangla):</label>
      <div><?= htmlspecialchars($user['UsernameBangla'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Full Name:</label>
      <div><?= htmlspecialchars($user['fullname']) ?></div>
    </div>

    <div class="info">
      <label>Father's Name (Bangla):</label>
      <div><?= htmlspecialchars($user['fathers_namebangla'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Mother's Name (Bangla):</label>
      <div><?= htmlspecialchars($user['mothers_namebangla'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Gender:</label>
      <div><?= htmlspecialchars($user['gender'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Phone Number:</label>
      <div><?= htmlspecialchars($user['phone_number']) ?></div>
    </div>

    <div class="info">
      <label>Email:</label>
      <div><?= htmlspecialchars($user['email'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Package:</label>
      <div><?= htmlspecialchars($user['package_name'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Status:</label>
      <div><?= htmlspecialchars($user['status'] ?? 'Active') ?></div>
    </div>

    <div class="info">
      <label>ONU Serial:</label>
      <div><?= htmlspecialchars($user['onu_serial'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>NID Number:</label>
      <div><?= htmlspecialchars($user['nid_number'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Date of Birth:</label>
      <div><?= htmlspecialchars($user['date_of_birth'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Location:</label>
      <div><?= htmlspecialchars($user['location'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Connection Date:</label>
      <div><?= htmlspecialchars($user['connection_date'] ?? 'N/A') ?></div>
    </div>

    <div class="info">
      <label>Billing Date:</label>
      <div class="billing-date"><?= htmlspecialchars($user['billing_date'] ?? 'N/A') ?></div>
    </div>

  </div>

  <a class="btn-back" href="#" onclick="window.history.length > 1 ? history.back() : window.location.href='view_users.php'">← Back</a>
  <a class="btn-change-pass" href="change_password.php?id=<?= htmlspecialchars($user['userid']) ?>">🔒 Change Password</a>
  <a class="btn-change-pass" style="background-color:#16a085; margin-left:15px;" href="print_bill.php?id=<?= htmlspecialchars($user['userid']) ?>">🖨 Print Bill</a>
</div>

</body>
</html>

<?php $conn->close(); ?>
