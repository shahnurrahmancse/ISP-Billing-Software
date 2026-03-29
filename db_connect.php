<?php

$servername = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "testdb";

// Backward-compatible aliases for files that use alternate variable names.
$username = $db_user;
$password = $db_pass;
$dbname = $db_name;
$dbUsername = $db_user;
$dbPassword = $db_pass;

function getDbConnection(): mysqli
{
    global $servername, $db_user, $db_pass, $db_name;

    $conn = new mysqli($servername, $db_user, $db_pass, $db_name);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    return $conn;
}
