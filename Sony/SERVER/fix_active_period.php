<?php
session_start();
include 'db.php';

// Check admin logged in
if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

// Set default active period (current year)
$current_year = date('Y');
$next_year = $current_year + 1;
$default_period = "$current_year-$next_year";

// Insert or update the active_attachment_period setting
$stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('active_attachment_period', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
$stmt->bind_param("ss", $default_period, $default_period);

if ($stmt->execute()) {
    echo "✅ Active attachment period set to: " . htmlspecialchars($default_period) . "<br>";
    echo "<a href='admin_dashboard.php'>Go to Dashboard</a>";
} else {
    echo "❌ Error: " . $conn->error;
}

$stmt->close();
?>
