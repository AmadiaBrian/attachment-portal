<?php
session_start();
include 'db.php';

// Check admin logged in
if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

// Drop existing settings table if it exists
$conn->query("DROP TABLE IF EXISTS settings");

// Create new table matching the backup structure
$createTable = "
    CREATE TABLE `settings` (
        `id` int(11) NOT NULL,
        `setting_key` varchar(100) NOT NULL,
        `setting_value` varchar(255) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($createTable)) {
    echo "✅ Settings table recreated successfully with backup structure<br>";
    
    // Insert the reporting_date setting with empty value
    $conn->query("INSERT INTO settings (id, setting_key, setting_value) VALUES (1, 'reporting_date', '')");
    
    echo "✅ Default settings initialized<br>";
    echo "<a href='admin_dashboard.php'>Go to Dashboard</a> | ";
    echo "<a href='update_reporting_date.php?test=1'>Test Reporting Date</a>";
} else {
    echo "❌ Error creating settings table: " . $conn->error . "<br>";
}
?>
