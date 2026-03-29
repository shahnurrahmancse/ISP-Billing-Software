<?php
session_start();

if (!isset($_SESSION['userid'])) {
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Submit Payment</title>
  <style>
    body {
      font-family: Arial, sans-serif;
      background-color: #f2f4f7;
      margin: 0;
      padding: 40px;
    }
    .container {
      max-width: 500px;
      background: #fff;
      padding: 25px;
      margin: auto;
      border-radius: 10px;
      box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }
    h2 {
      text-align: center;
      margin-bottom: 20px;
    }
    label {
      display: block;
      margin-top: 15px;
      margin-bottom: 5px;
    }
    select, input, textarea {
      width: 100%;
      padding: 10px;
      margin-bottom: 10px;
      border-radius: 5px;
      border: 1px solid #ccc;
      font-size: 16px;
    }
    button {
      width: 100%;
      padding: 12px;
      background-color: #007bff;
      color: white;
      font-size: 16px;
      border: none;
      border-radius: 5px;
      cursor: pointer;
    }
    button:hover {
      background-color: #0056b3;
    }
    .back-link {
      display: block;
      text-align: center;
      margin-top: 15px;
      text-decoration: none;
      color: #555;
    }
  </style>
  <script>
    function toggleTransactionField() {
      const method = document.getElementById('method').value;
      const txnField = document.getElementById('txn-id-group');
      txnField.style.display = (method === 'Hand Cash') ? 'none' : 'block';
    }
  </script>
</head>
<body>

  <div class="container">
    <h2>Submit Your Payment</h2>
    <form action="submit_payment.php" method="POST">

      <label for="method">Payment Method</label>
      <select id="method" name="payment_method" onchange="toggleTransactionField()" required>
        <option value="">-- Select Method --</option>
        <option value="bKash">bKash</option>
        <option value="Nagad">Nagad</option>
        <option value="Rocket">Rocket</option>
        <option value="Hand Cash">Hand Cash</option>
      </select>

      <label for="payment_month">Payment Month</label>
      <select id="payment_month" name="payment_month" required>
        <option value="">-- Select Month --</option>
        <option value="January">January</option>
        <option value="February">February</option>
        <option value="March">March</option>
        <option value="April">April</option>
        <option value="May">May</option>
        <option value="June">June</option>
        <option value="July">July</option>
        <option value="August">August</option>
        <option value="September">September</option>
        <option value="October">October</option>
        <option value="November">November</option>
        <option value="December">December</option>
      </select>

      <label for="payment_year">Payment Year</label>
      <select id="payment_year" name="payment_year" required>
        <option value="">-- Select Year --</option>
        <option value="2023">2023</option>
        <option value="2024" selected>2024</option>
        <option value="2025">2025</option>
        <option value="2026">2026</option>
        <option value="2027">2027</option>
      </select>

      <div id="txn-id-group">
        <label for="txn_id">Transaction ID</label>
        <input type="text" id="txn_id" name="transaction_id" placeholder="Enter Transaction ID">
      </div>

      <!-- ✅ New Amount Field -->
      <label for="amount">Amount (৳)</label>
      <input type="number" id="amount" name="amount" min="0" step="0.01" placeholder="Enter amount in Taka" required>

      <label for="note">Payment Note</label>
      <textarea id="note" name="note" rows="4" placeholder="Any note for admin..."></textarea>

      <button type="submit">Submit Payment</button>
      <a href="dashboard.php" class="back-link">← Back to Dashboard</a>
    </form>
  </div>

</body>
</html>
