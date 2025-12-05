<?php
// Include database connection and session
include 'db.php';
session_start();

// Check if user is admin
if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

// Get current reporting date
$reporting_date = 'Not set';
$result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $reporting_date = $row['setting_value'];
}

// Return just the formatted date for AJAX
if ($reporting_date === 'Not set') {
    echo 'No date set';
} else {
    echo date('M j, Y', strtotime($reporting_date));
}
?>
