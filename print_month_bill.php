<?php
session_start();

// ------------------------------
// Admin Login Check
// ------------------------------
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = $_SESSION['admin_id'];

// ------------------------------
// Database Connection
// ------------------------------
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}
$conn->set_charset("utf8");

// ------------------------------
// Admin Info
// ------------------------------
$sql = "SELECT admin_name, email, admin_category FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $adminId);
$stmt->execute();
$adminData = $stmt->get_result()->fetch_assoc();

// ------------------------------
// Notifications
// ------------------------------
$notif_sql = "
  SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
  FROM payments p
  JOIN users u ON p.user_id = u.userid
  WHERE p.admin_status = 'Pending'
  ORDER BY p.payment_date DESC
";
$notif_result = $conn->query($notif_sql);
$pending_count = $notif_result->num_rows;

// ------------------------------
// Month-Year Filter
// ------------------------------
$month = '';
$year  = '';
$results = [];

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $month = $_POST["month"];
    $year  = $_POST["year"];

    $query = "
        SELECT 
            u.userid AS id,
            u.fullname,
            pkg.package_price AS bill_amount
        FROM users u
        LEFT JOIN package pkg ON u.package_id = pkg.package_id
        ORDER BY u.userid ASC
    ";

    $stmt = $conn->prepare($query);
    $stmt->execute();
    $results = $stmt->get_result();
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Power By SR Group </title>

<style>
@media print {
    .no-print { display: none !important; }
}

/* Basic Layout */
body {
  margin: 0;
  font-family: 'Segoe UI', sans-serif;
  background: #f4f6f9;
}

/* Page */
.page {
    width: 210mm;
    min-height: 297mm;
    padding: 10mm;
    background: white;
    box-sizing: border-box;
    page-break-after: always;
}

.card-container { display: grid; grid-template-columns: 1fr; gap: 20px; }

.card {
    border: 2px solid black;
    padding: 10px;
}

.copy-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

.single-copy {
    border: 1px solid black;
    padding: 8px;
    font-size: 14px;
}

.copy-title {
    text-align: center;
    font-weight: bold;
    padding-bottom: 3px;
    margin-bottom: 5px;
    border-bottom: 1px dashed #000;
}

.header-row h2 { text-align: center; margin: 0; font-size: 16px; }

h3 { text-align: center; margin: 3px 0; font-size: 13px; }

.info p { margin: 3px 0; }

.row-flex { display: flex; justify-content: space-between; }

.amount-box { border: 0px solid #000; padding: 2px 25px; }

.sig {
    margin-top: 6px;
    font-size: 13px;
    border-top: 1px dashed #000;
    padding-top: 4px;
}
</style>
</head>

<body>

<h2 class="no-print" style="text-align:center; margin-top:20px;">মাস অনুযায়ী কার্ড প্রিন্ট</h2>

<form method="POST" class="no-print" style="text-align:center; margin-top:10px;">
    <label>Month:</label>
    <select name="month" required>
        <option value="">Select Month</option>
        <?php
        for ($m = 1; $m <= 12; $m++) {
            $sel = ($month == $m) ? "selected" : "";
            echo "<option value='$m' $sel>".date("F", mktime(0,0,0,$m,1))."</option>";
        }
        ?>
    </select>

    <label>Year:</label>
    <select name="year" required>
        <option value="">Select Year</option>
        <?php
        for ($y = 2022; $y <= date("Y"); $y++) {
            $sel = ($year == $y) ? "selected" : "";
            echo "<option value='$y' $sel>$y</option>";
        }
        ?>
    </select>

    <button type="submit">Generate Cards</button>
    <button type="button" onclick="window.print()" style="margin-left:10px;">Print</button>
</form>

<?php
if (!empty($results)) {

    $counter = 0;
    $monthName = date("F", mktime(0,0,0,$month,1));

    while ($row = $results->fetch_assoc()) {

        // প্রতি পেজে এখন ৫টি কার্ড
        if ($counter % 5 == 0) {
            if ($counter > 0) echo "</div></div>";
            echo "<div class='page'><div class='card-container'>";
        }

        echo "
        <div class='card'>
            <div class='copy-row'>

                <div class='single-copy'>
                    <div class='copy-title'>Office Copy</div>

                    <div class='header-row'>
                        <h2><b>SR Communication</b></h2>
                    </div>

                    <h3>Faguardiar, Bagatipara, Natore</h3>

                    <div class='info'>
                        <p><b>Name:</b> {$row['fullname']}</p>
                        <div class='row-flex'>
                            <span><b>Month:</b> {$monthName} {$year}</span>
                            <span><b>Amount:</b> <span class='amount-box'>{$row['bill_amount']} Tk</span></span>
                        </div>
                    </div>

                    <div class='sig'><b>Signature:</b> ________________________</div>
                </div>


                <div class='single-copy'>
                    <div class='copy-title'>Customer Copy</div>

                    <div class='header-row'>
                        <h2><b>SR Communication</b></h2>
                    </div>

                    <h3>Faguardiar, Bagatipara, Natore</h3>

                    <div class='info'>
                        <p><b>Name:</b> {$row['fullname']}</p>
                        <div class='row-flex'>
                            <span><b>Month:</b> {$monthName} {$year}</span>
                            <span><b>Amount:</b> <span class='amount-box'>{$row['bill_amount']} Tk</span></span>
                        </div>
                    </div>

                    <div class='sig'><b>Signature:</b> ________________________</div>
                </div>

            </div>
        </div>
        ";

        $counter++;
    }
    echo "</div></div>";
}
?>

</body>
</html>
