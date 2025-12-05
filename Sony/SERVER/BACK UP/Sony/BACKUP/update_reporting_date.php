<?php
session_start();
include 'db.php';

// Check admin logged in
if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reporting_date'])) {
    $reporting_date = $_POST['reporting_date'];  // Validate date format if needed

    // Insert or update the reporting_date setting
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('reporting_date', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("ss", $reporting_date, $reporting_date);
    $stmt->execute();
    $stmt->close();

    // Redirect back with success message or to dashboard
    header("Location: admin_dashboard.php?msg=reporting_date_updated");
    exit();
} else {
    header("Location: admin_dashboard.php");
    exit();
}
?>
