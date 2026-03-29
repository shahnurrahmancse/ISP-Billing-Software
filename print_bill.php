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

// User ID
$userid = $_GET['id'] ?? null;
if (!$userid) {
    echo "Invalid User ID.";
    exit();
}

// Fetch user info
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

// Initialize payment variable
$payment = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $month = $_POST['month'] ?? null;
    $year = $_POST['year'] ?? null;

    if ($month && $year) {
        $sqlPay = "SELECT * FROM payments WHERE user_id = ? AND payment_month = ? AND payment_year = ?";
        $stmtPay = $conn->prepare($sqlPay);
        $stmtPay->bind_param("iss", $userid, $month, $year);
        $stmtPay->execute();
        $resPay = $stmtPay->get_result();
        $payment = $resPay->fetch_assoc();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Print Bill - <?= htmlspecialchars($user['fullname']) ?></title>
<style>
    body {
        font-family: Arial, sans-serif;
        background: #f4f4f4;
        margin: 0; padding: 20px;
    }
    .container {
        max-width: 900px;
        margin: auto;
        background: #fff;
        padding: 30px;
        border-radius: 12px;
        box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        position: relative;
    }
    h2 {
        text-align: center;
        margin-bottom: 20px;
    }
    form {
        text-align: center;
        margin-bottom: 30px;
    }
    select {
        padding: 8px 12px;
        margin-right: 15px;
        font-size: 16px;
    }
    button {
        padding: 10px 20px;
        font-size: 16px;
        cursor: pointer;
        border: none;
        background: #3498db;
        color: white;
        border-radius: 6px;
    }
    button:hover { background: #217dbb; }

    .bill {
        position: relative;
        padding: 30px;
        border: 1px solid #ccc;
        border-radius: 12px;
        background: #fff;
        overflow: hidden;
    }
    .bill-header {
        text-align: center;
        font-size: 22px;
        font-weight: bold;
        margin-bottom: 25px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 10px;
        font-size: 16px;
    }
    table, th, td {
        border: 1px solid #ccc;
    }
    th, td {
        padding: 10px 15px;
        text-align: left;
    }
    th {
        background: #3498db;
        color: white;
    }

    /* Watermark style */
    .watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-25deg);
        font-size: 60px;
        color: rgba(200,200,200,0.15);
        white-space: nowrap;
        pointer-events: none;
        z-index: 0;
    }

    /* Print adjustments */
    @media print {
        form, h2 {
            display: none; /* Hide form and heading on print */
        }
        body {
            background: #fff;
        }
        .container {
            box-shadow: none;
            border: none;
        }
        button {
            display: none;
        }
    }
</style>
</head>
<body>

<div class="container">
    <h2>Print Bill for <?= htmlspecialchars($user['fullname']) ?></h2>

    <form method="POST">
        <select name="month" required>
            <option value="">Select Month</option>
            <?php
            $months = [
                'January','February','March','April','May','June',
                'July','August','September','October','November','December'
            ];
            foreach($months as $m) {
                $selected = (isset($month) && $month == $m) ? 'selected' : '';
                echo "<option value=\"$m\" $selected>$m</option>";
            }
            ?>
        </select>

        <select name="year" required>
            <option value="">Select Year</option>
            <?php
            $currentYear = date('Y');
            for($y = $currentYear; $y >= $currentYear-10; $y--) {
                $selected = (isset($year) && $year == $y) ? 'selected' : '';
                echo "<option value=\"$y\" $selected>$y</option>";
            }
            ?>
        </select>

        <button type="submit">Generate</button>
    </form>

    <?php if($payment): ?>
    <div class="bill" id="billContent">
        <div class="watermark"><?= htmlspecialchars($payment['payment_date']) ?></div>

        <div class="bill-header">
            SR Communication<br>
            Bagatipara, Natore
        </div>

        <table>
            <tr><th>Full Name</th><td><?= htmlspecialchars($user['fullname']) ?></td></tr>
            <tr><th>Username</th><td><?= htmlspecialchars($user['username']) ?></td></tr>
            <tr><th>Month</th><td><?= htmlspecialchars($payment['payment_month']) ?></td></tr>
            <tr><th>Billing Date</th><td><?= htmlspecialchars($user['billing_date'] ?? 'N/A') ?></td></tr>
            <tr><th>Connection Date</th><td><?= htmlspecialchars($user['connection_date'] ?? 'N/A') ?></td></tr>
            <tr><th>Payment Method</th><td><?= htmlspecialchars($payment['payment_method']) ?></td></tr>
            <tr><th>Payment Date</th><td><?= htmlspecialchars($payment['payment_date']) ?></td></tr>
            <tr><th>Package</th><td><?= htmlspecialchars($user['package_name'] ?? 'N/A') ?></td></tr>
            <tr><th>Bill Status</th><td><?= htmlspecialchars($payment['admin_status']) ?></td></tr>
            <tr><th>Transaction / Note</th><td><?= htmlspecialchars($payment['transaction_id'] ?? $payment['payment_note'] ?? '') ?></td></tr>
        </table>

        <div style="text-align:center; margin-top:20px;">
            <button onclick="window.print()">🖨️ Print Bill</button>
        </div>
    </div>
    <?php elseif($_SERVER['REQUEST_METHOD']=='POST'): ?>
        <p style="color:red; text-align:center;">No payment record found for selected Month/Year.</p>
    <?php endif; ?>
</div>

</body>
</html>

<?php $conn->close(); ?>
