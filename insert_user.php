<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = $_SESSION['admin_id'];
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Admin Info
$sql = "SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $adminId);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Notifications
$notif_sql = "
  SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
  FROM payments p
  JOIN users u ON p.user_id = u.userid
  WHERE p.admin_status = 'Pending'
  ORDER BY p.payment_date DESC
";
$notif_result = $conn->query($notif_sql);
$pending_count = $notif_result->num_rows;

// Load packages
$packages = [];
$presult = $conn->query("SELECT package_id, package_name FROM package ORDER BY package_name ASC");
if ($presult) {
    while ($row = $presult->fetch_assoc()) {
        $packages[] = $row;
    }
}

$message = "";

// Handle POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $username         = trim($_POST['username'] ?? "");
    $userpassword     = trim($_POST['upassword'] ?? "");
    $fullname         = trim($_POST['fullname'] ?? "");
    $onu_serial       = trim($_POST['onu_serial'] ?? "");
    $nid_number       = trim($_POST['nid_number'] ?? "");
    $dob              = $_POST['date_of_birth'] ?? "";
    $location         = trim($_POST['location'] ?? "");
    $phone_number     = trim($_POST['phone_number'] ?? "");
    $connection_date  = $_POST['connection_date'] ?? "";
    $package_id       = (int)($_POST['package_id'] ?? 0);

    if (
        empty($username) || empty($userpassword) || empty($fullname) ||
        empty($onu_serial) || empty($nid_number) || empty($dob) ||
        empty($location) || empty($phone_number) || empty($connection_date) || empty($package_id)
    ) {
        $message = "ÃƒÆ’Ã‚Â¢Ãƒâ€šÃ‚ÂÃƒâ€¦Ã¢â‚¬â„¢ Please fill in all fields.";
    } else {

        $hashedPassword = password_hash($userpassword, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            "INSERT INTO users 
            (username, userpassword, fullname, onu_serial, nid_number, date_of_birth, location, phone_number, connection_date, package_id) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "sssssssssi",
            $username,
            $hashedPassword,
            $fullname,
            $onu_serial,
            $nid_number,
            $dob,
            $location,
            $phone_number,
            $connection_date,
            $package_id
        );

        if ($stmt->execute()) {
            $message = "ÃƒÆ’Ã‚Â¢Ãƒâ€¦Ã¢â‚¬Å“ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ User added successfully!";
        } else {
            $message = "ÃƒÆ’Ã‚Â¢Ãƒâ€šÃ‚ÂÃƒâ€¦Ã¢â‚¬â„¢ Error: " . $stmt->error;
        }

        $stmt->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Add New User</title>

<style>
body {
  font-family: 'Segoe UI', sans-serif;
  margin: 0;
  background-color: #f4f6f9;
}

/* NAVBAR */
.navbar {
  background-color: #2c3e50;
  color: white;
  padding: 14px 30px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  position: relative;
}

.navbar .title {
  font-size: 20px;
  font-weight: bold;
}

.nav-right {
  display: flex;
  align-items: center;
  gap: 20px;
}

.drawer-btn {
  font-size: 24px;
  cursor: pointer;
  margin-right: 10px;
}

/* Drawer */
.app-drawer {
  height: 100%;
  width: 0;
  position: fixed;
  top: 0;
  left: 0;
  background-color: #34495e;
  padding-top: 60px;
  transition: 0.3s;
  overflow-x: hidden;
  z-index: 200;
}

.app-drawer a {
  padding: 14px 25px;
  text-decoration: none;
  display: block;
  color: white;
  font-size: 17px;
  border-bottom: 1px solid rgba(255,255,255,0.1);
}

.drawer-close {
  position: absolute;
  top: 10px;
  right: 20px;
  font-size: 30px;
  cursor: pointer;
  color: white;
}

/* Notification */
.notification {
  position: relative;
  cursor: pointer;
}

.notification .icon {
  font-size: 22px;
}

.notification .badge {
  position: absolute;
  top: -6px;
  right: -10px;
  background-color: red;
  color: white;
  font-size: 12px;
  padding: 2px 6px;
  border-radius: 50%;
}

.dropdown {
  position: absolute;
  top: 60px;
  right: 130px;
  background-color: white;
  color: black;
  width: 280px;
  max-height: 300px;
  overflow-y: auto;
  border-radius: 6px;
  box-shadow: 0 0 10px rgba(0,0,0,0.2);
  display: none;
  z-index: 100;
}

.dropdown.show {
  display: block;
}

.dropdown a {
  display: block;
  padding: 10px;
  text-decoration: none;
  color: #333;
  border-bottom: 1px solid #eee;
}

.profile {
  font-weight: bold;
}

.btn {
  padding: 6px 14px;
  background-color: #dc3545;
  border: none;
  color: white;
  border-radius: 5px;
  cursor: pointer;
  font-size: 14px;
}

/* Form Container */
.container {
  max-width: 700px;
  margin: 30px auto;
  background: white;
  padding: 25px;
  border-radius: 8px;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

label { display:block; margin-top:10px; font-weight:bold; }
input,select{
  width:100%; padding:10px; margin-top:5px;
  border:1px solid #ccc; border-radius:5px;
}
button {
  margin-top:20px; padding:10px;
  background:#007bff; color:white;
  border:none; border-radius:5px;
  font-size:16px; cursor:pointer;
}
</style>

</head>
<body>

<!-- Drawer -->
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<!-- NAVBAR -->
<div class="navbar">
  <span class="drawer-btn" onclick="openDrawer()">ÃƒÆ’Ã‚Â¢Ãƒâ€¹Ã…â€œÃƒâ€šÃ‚Â°</span>
  <div class="title">Add New User</div>

  <div class="nav-right">

    <div class="notification" onclick="toggleDropdown()">
      <span class="icon">ÃƒÆ’Ã‚Â°Ãƒâ€¦Ã‚Â¸ÃƒÂ¢Ã¢â€šÂ¬Ã‚ÂÃƒÂ¢Ã¢â€šÂ¬Ã‚Â</span>
      <?php if ($pending_count > 0): ?>
      <span class="badge"><?= $pending_count ?></span>
      <?php endif; ?>
      <div class="dropdown" id="notifDropdown">
        <?php if ($pending_count > 0): ?>
          <?php while ($row = $notif_result->fetch_assoc()): ?>
            <a href="payment_action.php">
              ÃƒÆ’Ã‚Â°Ãƒâ€¦Ã‚Â¸ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢Ãƒâ€šÃ‚Â³ <?= htmlspecialchars($row['fullname']) ?> - <?= htmlspecialchars($row['payment_month']) ?> <?= htmlspecialchars($row['payment_year']) ?>
            </a>
          <?php endwhile; ?>
        <?php else: ?>
          <a href="#">No new notifications</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="profile">ÃƒÆ’Ã‚Â°Ãƒâ€¦Ã‚Â¸ÃƒÂ¢Ã¢â€šÂ¬Ã‹Å“Ãƒâ€šÃ‚Â¤ <?= htmlspecialchars($admin['admin_name']) ?></div>

    <form action="admin_logout.php" method="POST">
      <button type="submit" class="btn">Logout</button>
    </form>

  </div>
</div>

<div class="container">
  <h2>ÃƒÆ’Ã‚Â¢Ãƒâ€¦Ã‚Â¾ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¢ Add New User</h2>

  <?php if (!empty($message)): ?>
    <div class="msg <?= strpos($message,'ÃƒÆ’Ã‚Â¢Ãƒâ€šÃ‚ÂÃƒâ€¦Ã¢â‚¬â„¢')!==false ? 'error':'' ?>">
      <?= $message ?>
    </div>
  <?php endif; ?>

  <form method="POST">

    <label>Username *</label>
    <input type="text" name="username" required>

    <label>Password *</label>
    <input type="password" name="upassword" required>

    <label>Full Name *</label>
    <input type="text" name="fullname" required>

    <label>ONU Serial *</label>
    <input type="text" name="onu_serial" required>

    <label>NID Number *</label>
    <input type="text" name="nid_number" required>

    <label>Date of Birth *</label>
    <input type="date" name="date_of_birth" required>

    <label>Location *</label>
    <input type="text" name="location" required>

    <label>Phone Number *</label>
    <input type="text" name="phone_number" required>

    <label>Connection Date *</label>
    <input type="date" name="connection_date" required>

    <label>Package *</label>
    <select name="package_id" required>
      <option value="">-- Select Package --</option>
      <?php foreach ($packages as $pkg): ?>
        <option value="<?= $pkg['package_id'] ?>"><?= htmlspecialchars($pkg['package_name']) ?></option>
      <?php endforeach; ?>
    </select>

    <button type="submit">ÃƒÆ’Ã‚Â¢Ãƒâ€¦Ã‚Â¾ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¢ Add User</button>
  </form>

  <a class="back-link" href="view_user.php">ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â Ãƒâ€šÃ‚Â Back to User List</a>
</div>

<script>
function openDrawer() {
  document.getElementById("appDrawer").style.width = "250px";
}
function closeDrawer() {
  document.getElementById("appDrawer").style.width = "0";
}
function toggleDropdown() {
  document.getElementById('notifDropdown').classList.toggle('show');
}
window.onclick = function(event) {
  if (!event.target.closest('.notification')) {
    const dropdown = document.getElementById('notifDropdown');
    if (dropdown && dropdown.classList.contains('show')) {
      dropdown.classList.remove('show');
    }
  }
}
</script>

</body>
</html>
