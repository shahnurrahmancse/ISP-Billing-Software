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

// Fetch admin info
$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$adminResult = $stmtAdmin->get_result();
$admin = $adminResult->fetch_assoc();

// Get user id from URL
$userId = $_GET['id'] ?? 0;
$userResult = $conn->query("SELECT username, fullname FROM users WHERE userid = $userId");
$user = $userResult->fetch_assoc();

// Handle form submission
$success = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_date = $_POST['payment_date'];
    $payment_month = $_POST['payment_month'];
    $payment_year = $_POST['payment_year'];
    $payment_method = $_POST['payment_method'];
    $amount = $_POST['amount'];
    $transaction_id = $_POST['transaction_id'];
    $payment_note = $_POST['payment_note'];
    $admin_status = $_POST['admin_status'];

    // ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã¢â‚¬Â¦ÃƒÂ¢Ã¢â€šÂ¬Ã…â€œÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ Duplicate check
    $checkStmt = $conn->prepare("SELECT * FROM payments WHERE user_id = ? AND payment_month = ? AND payment_year = ?");
    $checkStmt->bind_param("iss", $userId, $payment_month, $payment_year);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if($checkResult->num_rows > 0){
        $error = "Payment for this user in $payment_month $payment_year already exists!";
    } else {
        $stmt = $conn->prepare("INSERT INTO payments 
            (user_id, payment_date, payment_month, payment_year, payment_method, amount, transaction_id, payment_note, admin_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssdsss", $userId, $payment_date, $payment_month, $payment_year, $payment_method, $amount, $transaction_id, $payment_note, $admin_status);

        if ($stmt->execute()) {
            $success = "Payment added successfully!";
        } else {
            $error = "Error adding payment: " . $stmt->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Add Payment</title>
<style>
body { font-family: 'Segoe UI', sans-serif; background-color: #eef2f5; margin: 0; }
.navbar { background-color: #2c3e50; color: white; padding: 14px 30px; display: flex; justify-content: space-between; align-items: center; position: relative; }
.navbar .title { font-size: 20px; font-weight: bold; }
.nav-right { display: flex; align-items: center; gap: 20px; }
.drawer-btn { font-size: 24px; cursor: pointer; margin-right: 10px; }
.app-drawer { height: 100%; width: 0; position: fixed; top: 0; left: 0; background-color: #34495e; padding-top: 60px; transition: 0.3s; overflow-x: hidden; z-index: 200; }
.app-drawer a { padding: 14px 25px; text-decoration: none; display: block; color: white; font-size: 17px; border-bottom: 1px solid rgba(255,255,255,0.1); }
.drawer-close { position: absolute; top: 10px; right: 20px; font-size: 30px; cursor: pointer; color: white; }
.profile { font-weight: bold; }
.btn { padding: 6px 14px; background-color: #dc3545; border: none; color: white; border-radius: 5px; cursor: pointer; }
.container { max-width: 700px; margin: 40px auto; background: #fff; padding: 20px 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
h2 { margin-bottom: 20px; }
form input, form select, form textarea { width: 100%; padding: 8px 10px; margin-bottom: 15px; border-radius: 4px; border: 1px solid #ccc; font-size: 14px; }
form button { padding: 10px 20px; background: #28a745; border: none; color: #fff; border-radius: 5px; cursor: pointer; font-size: 15px; }
form button:hover { background: #218838; }
.success { background: #d4edda; color: #155724; padding: 10px; margin-bottom: 15px; border-radius: 5px; }
.error { background: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 15px; border-radius: 5px; }
label { font-weight: bold; }
</style>
</head>
<body>

<!-- Drawer Menu -->
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<!-- Navbar -->
<div class="navbar">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">Add Payment</div>
  </div>
  <div class="nav-right">
    <div class="profile"><span style="opacity:.85;">Admin</span> <strong><?= htmlspecialchars($admin['admin_name']) ?></strong></div>
    <form action="admin_logout.php" method="POST">
      <button type="submit" class="btn">Logout</button>
    </form>
  </div>
</div>

<div class="container">
    <h2>Add Payment for <?= htmlspecialchars($user['fullname']) ?> (<?= htmlspecialchars($user['username']) ?>)</h2>

    <?php if($success) echo "<div class='success'>$success</div>"; ?>
    <?php if($error) echo "<div class='error'>$error</div>"; ?>

    <form method="POST">
        <label>Payment Date</label>
        <input type="date" name="payment_date" required>

        <label>Payment Month</label>
        <select name="payment_month" required>
            <?php 
            $months = ["January","February","March","April","May","June","July","August","September","October","November","December"];
            foreach($months as $m) echo "<option value='$m'>$m</option>";
            ?>
        </select>

        <label>Payment Year</label>
        <input type="number" name="payment_year" value="<?= date('Y') ?>" required>

        <label>Payment Method</label>
        <select name="payment_method" required>
            <option value="Hand Cash">Hand Cash</option> 
            <option value="Bkash">Bkash</option> 
            <option value="Nagad">Nagad</option> 
            <option value="Rocket">Rocket</option> 
            <option value="Bank Card">Bank Card</option> 
            <option value="Online">Online</option>
        </select>

        <label>Amount</label>
        <input type="number" name="amount" step="0.01" required>

        <label>Transaction ID</label>
        <input type="text" name="transaction_id">

        <label>Payment Note</label>
        <textarea name="payment_note" rows="3"></textarea>

        <label>Admin Status</label>
        <select name="admin_status" required>
            <option value="Pending">Pending</option>
            <option value="Approved">Approved</option>
            <option value="Rejected">Rejected</option>
        </select>

        <button type="submit">Add Payment</button>
    </form>
</div>

<script>
function openDrawer() { document.getElementById("appDrawer").style.width = "250px"; }
function closeDrawer() { document.getElementById("appDrawer").style.width = "0"; }
</script>

</body>
</html>
