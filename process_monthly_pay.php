<?php
include 'db_connection.php';

if (isset($_POST['single_pay'])) {
    $userid = $_POST['single_pay'];
    $data = $_POST['payments'][$userid];
    
    $month = $data['month'];
    $year = $data['year'];
    $amount = $data['amount'];
    $date = date('Y-m-d');

    $sql = "INSERT INTO payments (user_id, payment_date, payment_month, payment_year, amount, admin_status, payment_method) 
            VALUES ('$userid', '$date', '$month', '$year', '$amount', 'Approved', 'Cash')";

    if ($conn->query($sql)) {
        header("Location: monthly_pay.php?status=success");
    } else {
        echo "Error: " . $conn->error;
    }
}
?>