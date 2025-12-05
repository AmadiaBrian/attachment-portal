<?php
session_start();
require_once 'db.php';

// Only allow access from admin
if (!isset($_SESSION['admin_user'])) {
    die("Access Denied");
}

// Set content type to text/plain for better readability
header('Content-Type: text/plain');

echo "=== Reporting Date Fix Tool ===\n\n";

// 1. Check if settings table exists
$result = $conn->query("SHOW TABLES LIKE 'settings'");
if ($result->num_rows === 0) {
    echo "- Settings table does not exist. Creating it now...\n";
    $create_table = "CREATE TABLE settings (
        setting_key VARCHAR(50) NOT NULL,
        setting_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($create_table)) {
        echo "- Settings table created successfully.\n";
    } else {
        die("Failed to create settings table: " . $conn->error);
    }
} else {
    echo "- Settings table exists.\n";
}

// 2. Check current reporting date
$result = $conn->query("SELECT * FROM settings WHERE setting_key = 'reporting_date'");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "- Current reporting date in database: " . $row['setting_value'] . " (last updated: " . $row['updated_at'] . ")\n";
} else {
    echo "- No reporting date is currently set in the database.\n";
}

// 3. Test inserting a reporting date
$test_date = date('Y-m-d');
echo "\n=== Testing Reporting Date Update ===\n";

try {
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('reporting_date', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("ss", $test_date, $test_date);
    
    if ($stmt->execute()) {
        echo "- Successfully set test reporting date to: $test_date\n";
    } else {
        echo "- Failed to set test reporting date: " . $stmt->error . "\n";
    }
    $stmt->close();
} catch (Exception $e) {
    echo "- Error: " . $e->getMessage() . "\n";
}

// 4. Show all settings for verification
$result = $conn->query("SELECT * FROM settings");
echo "\n=== Current Settings ===\n";
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['setting_key'] . ": " . $row['setting_value'] . " (updated: " . $row['updated_at'] . ")\n";
    }
} else {
    echo "- No settings found in the database.\n";
}

// 5. Check table structure
echo "\n=== Table Structure ===\n";
$result = $conn->query("DESCRIBE settings");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['Field'] . ": " . $row['Type'] . " " . ($row['Key'] ? "[KEY: " . $row['Key'] . "]" : "") . "\n";
    }
}

// 6. Verify permissions
$result = $conn->query("SELECT CURRENT_USER() as user, DATABASE() as db");
if ($result) {
    $row = $result->fetch_assoc();
    echo "\n=== Database Connection ===\n";
    echo "- Connected as: " . $row['user'] . "\n";
    echo "- Database: " . $row['db'] . "\n";
}

echo "\n=== Test Complete ===\n";
echo "Check the output above for any issues. If you see any errors, please share them.\n";
?>
