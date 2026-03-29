<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// DB connection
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
    die("User ID not provided.");
}

$successMsg = "";
$errorMsg = "";

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username           = $conn->real_escape_string($_POST['username']);
    $UsernameBangla     = $conn->real_escape_string($_POST['UsernameBangla']);
    $fullname           = $conn->real_escape_string($_POST['fullname']);
    $fathers_namebangla = $conn->real_escape_string($_POST['fathers_namebangla']);
    $mothers_namebangla = $conn->real_escape_string($_POST['mothers_namebangla']);
    $gender             = $conn->real_escape_string($_POST['gender']);
    $phone_number       = $conn->real_escape_string($_POST['phone_number']);
    $onu_serial         = $conn->real_escape_string($_POST['onu_serial']);
    $nid_number         = $conn->real_escape_string($_POST['nid_number']);
    $date_of_birth      = $_POST['date_of_birth'];
    $location           = $conn->real_escape_string($_POST['location']);
    $connection_date    = $_POST['connection_date'];
    $billing_date       = $_POST['billing_date'];
    $package_name       = $conn->real_escape_string($_POST['package_name']);
    $olt_id             = $conn->real_escape_string($_POST['olt_id']);
    $pon_id             = $conn->real_escape_string($_POST['pon_id']);

    $update_sql = "UPDATE users SET 
        username = '$username', UsernameBangla = '$UsernameBangla', fullname = '$fullname', 
        fathers_namebangla = '$fathers_namebangla', mothers_namebangla = '$mothers_namebangla', 
        gender = '$gender', phone_number = '$phone_number', onu_serial = '$onu_serial', 
        nid_number = '$nid_number', date_of_birth = '$date_of_birth', location = '$location', 
        connection_date = '$connection_date', billing_date = '$billing_date', 
        package_name = '$package_name', olt_id = '$olt_id', pon_id = '$pon_id' 
        WHERE userid = $userid";

    if ($conn->query($update_sql) === TRUE) {
        $successMsg = "✅ User updated successfully!";
    } else { $errorMsg = "❌ Error: " . $conn->error; }
}

// Fetch user data with null safety to avoid Undefined Array Key warnings
$stmt = $conn->prepare("SELECT * FROM users WHERE userid = ?");
$stmt->bind_param("i", $userid);
$stmt->execute();
$res = $stmt->get_result();
$raw_user = $res->fetch_assoc();

if (!$raw_user) { die("User not found."); }

// ডিফল্ট ভ্যালু সেট করা যাতে এরর না আসে
$user = array_merge([
    'username' => '', 'UsernameBangla' => '', 'fullname' => '', 
    'fathers_namebangla' => '', 'mothers_namebangla' => '', 'gender' => '', 
    'phone_number' => '', 'onu_serial' => '', 'nid_number' => '', 
    'date_of_birth' => '', 'location' => '', 'connection_date' => '', 
    'billing_date' => '', 'package_name' => '', 'olt_id' => '', 'pon_id' => ''
], $raw_user);

// Fetch OLTs & Packages
$olt_list = $conn->query("SELECT * FROM olt_table WHERE status = 'Active'");
$packages = $conn->query("SELECT package_name FROM package ORDER BY package_price ASC");

// Fetch current PON list for the user's OLT
$current_pon_list = [];
if(!empty($user['olt_id'])){
    $oid = $user['olt_id'];
    $pon_res = $conn->query("SELECT * FROM pon_no WHERE olt_id = '$oid'");
    while($p = $pon_res->fetch_assoc()) { $current_pon_list[] = $p; }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <title>Edit User</title>
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f7f6; margin: 0; }
    .navbar { background-color: #343a40; color: white; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; }
    .navbar a { color: white; text-decoration: none; margin-left: 20px; font-weight: bold; }
    .container { max-width: 900px; margin: 30px auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    h2 { text-align: center; color: #333; margin-top: 0; }
    form { display: grid; grid-template-columns: 1fr 1fr; gap: 15px 25px; }
    form label { font-weight: bold; font-size: 14px; margin-bottom: 5px; display: block; color: #555; }
    form input, form select { width: 100%; padding: 10px; border-radius: 5px; border: 1px solid #ddd; box-sizing: border-box; }
    .full-width { grid-column: 1 / -1; }
    button { background-color: #28a745; color: white; padding: 12px; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; width: 100%; margin-top: 10px; font-weight: bold; }
    .message { padding: 15px; margin-bottom: 20px; border-radius: 5px; text-align: center; font-weight: bold; }
    .success { background-color: #d4edda; color: #155724; }
    .error { background-color: #f8d7da; color: #721c24; }
    .btn-back { display: inline-block; margin-top: 20px; color: #666; text-decoration: none; font-size: 14px; }
    .btn-back:hover { text-decoration: underline; }
  </style>
</head>
<body>

<div class="navbar">
  <div>Admin Panel</div>
  <div><a href="admin_dashboard.php">Dashboard</a><a href="admin_logout.php">Logout</a></div>
</div>

<div class="container">
  <h2>✏️ Edit User Details</h2>

  <?php if ($successMsg): ?><div class="message success"><?= $successMsg ?></div><?php endif; ?>
  <?php if ($errorMsg): ?><div class="message error"><?= $errorMsg ?></div><?php endif; ?>

  <form method="POST">
    <div><label>Username (English)</label><input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" required></div>
    <div><label>Full Name (English)</label><input type="text" name="fullname" value="<?= htmlspecialchars($user['fullname']) ?>" required></div>

    <div><label>Full Name (Bangla)</label><input type="text" name="UsernameBangla" value="<?= htmlspecialchars($user['UsernameBangla']) ?>"></div>
    <div><label>Father's Name (Bangla)</label><input type="text" name="fathers_namebangla" value="<?= htmlspecialchars($user['fathers_namebangla']) ?>"></div>
    <div><label>Mother's Name (Bangla)</label><input type="text" name="mothers_namebangla" value="<?= htmlspecialchars($user['mothers_namebangla']) ?>"></div>

    <div>
      <label>Gender</label>
      <select name="gender">
        <option value="Male" <?= $user['gender'] == "Male" ? "selected" : "" ?>>Male</option>
        <option value="Female" <?= $user['gender'] == "Female" ? "selected" : "" ?>>Female</option>
      </select>
    </div>
    <div><label>Phone Number</label><input type="text" name="phone_number" value="<?= htmlspecialchars($user['phone_number']) ?>" required></div>
    <div><label>NID Number</label><input type="text" name="nid_number" value="<?= htmlspecialchars($user['nid_number']) ?>"></div>
    <div><label>Date of Birth</label><input type="date" name="date_of_birth" value="<?= $user['date_of_birth'] ?>"></div>
    <div><label>ONU Serial</label><input type="text" name="onu_serial" value="<?= htmlspecialchars($user['onu_serial']) ?>"></div>
    <div><label>Location</label><input type="text" name="location" value="<?= htmlspecialchars($user['location']) ?>"></div>

    <div>
      <label>Select OLT</label>
      <select name="olt_id" id="olt_select" required onchange="fetchPons(this.value)">
        <option value="">-- Select OLT --</option>
        <?php while($olt = $olt_list->fetch_assoc()): ?>
          <option value="<?= $olt['olt_id'] ?>" <?= ($olt['olt_id'] == $user['olt_id']) ? 'selected' : '' ?>><?= htmlspecialchars($olt['olt_name']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>

    <div>
      <label>Select PON No</label>
      <select name="pon_id" id="pon_select" required>
        <option value="">-- Select PON --</option>
        <?php foreach($current_pon_list as $pon): ?>
          <option value="<?= $pon['pon_id'] ?>" <?= ($pon['pon_id'] == $user['pon_id']) ? 'selected' : '' ?>><?= htmlspecialchars($pon['pon_no']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div><label>Connection Date</label><input type="date" name="connection_date" value="<?= $user['connection_date'] ?>"></div>
    <div><label>Billing Date</label><input type="date" name="billing_date" value="<?= $user['billing_date'] ?>"></div>

    <div class="full-width">
      <label>Package</label>
      <select name="package_name" required>
        <?php while ($pkg = $packages->fetch_assoc()): ?>
          <option value="<?= htmlspecialchars($pkg['package_name']) ?>" <?= ($pkg['package_name'] === $user['package_name']) ? 'selected' : '' ?>><?= htmlspecialchars($pkg['package_name']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>

    <div class="full-width"><button type="submit">💾 Save Changes</button></div>
  </form>
  <a class="btn-back" href="view_user.php">← Back to Users List</a>
</div>

<script>
function fetchPons(oltId) {
    const ponSelect = document.getElementById('pon_select');
    ponSelect.innerHTML = '<option value="">Loading...</option>';
    if (!oltId) { ponSelect.innerHTML = '<option value="">-- Select PON --</option>'; return; }

    fetch('get_pons.php?olt_id=' + oltId)
        .then(response => response.json())
        .then(data => {
            ponSelect.innerHTML = '<option value="">-- Select PON --</option>';
            data.forEach(pon => {
                const option = document.createElement('option');
                option.value = pon.pon_id;
                option.textContent = pon.pon_no;
                ponSelect.appendChild(option);
            });
        }).catch(err => {
            console.error(err);
            ponSelect.innerHTML = '<option value="">Error loading</option>';
        });
}
</script>
</body>
</html>