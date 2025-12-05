<?php
session_start();
require_once 'db.php';

// Only allow access from admin
if (!isset($_SESSION['admin_user'])) {
    die("Access Denied: Admin login required");
}

// Set content type to text/plain for better readability
header('Content-Type: text/plain');

echo "=== Settings Table Diagnostic Tool ===\n\n";

// 1. Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
echo "✓ Connected to database successfully\n\n";

// 2. Check if settings table exists
$table_check = $conn->query("SHOW TABLES LIKE 'settings'");
if ($table_check->num_rows === 0) {
    die("✗ ERROR: The 'settings' table does not exist in the database.\n");
}
echo "✓ 'settings' table exists\n\n";

// 3. Show table structure
echo "=== Table Structure ===\n";
$structure = $conn->query("DESCRIBE settings");
if ($structure) {
    while ($row = $structure->fetch_assoc()) {
        echo "- " . $row['Field'] . ": " . $row['Type'] . 
             ($row['Key'] ? " [" . $row['Key'] . "]" : "") . 
             (isset($row['Default']) ? " DEFAULT " . $row['Default'] : "") . 
             (strtoupper($row['Null']) == 'NO' ? " NOT NULL" : "") . "\n";
    }
}

// 4. Show all data in settings table
echo "\n=== Current Settings ===\n";
$data = $conn->query("SELECT * FROM settings");
if ($data && $data->num_rows > 0) {
    while ($row = $data->fetch_assoc()) {
        echo "ID: " . ($row['id'] ?? 'N/A') . "\n";
        echo "Key: " . $row['setting_key'] . "\n";
        echo "Value: " . $row['setting_value'] . "\n";
        if (isset($row['updated_at'])) {
            echo "Last Updated: " . $row['updated_at'] . "\n";
        }
        echo str_repeat("-", 40) . "\n";
    }
} else {
    echo "No records found in settings table.\n";
}

// 5. Check for reporting_date specifically
echo "\n=== Reporting Date Check ===\n";
$reporting_date = $conn->query("SELECT * FROM settings WHERE setting_key = 'reporting_date'");
if ($reporting_date && $reporting_date->num_rows > 0) {
    $row = $reporting_date->fetch_assoc();
    echo "Reporting date is set to: " . $row['setting_value'] . "\n";
    echo "Record ID: " . ($row['id'] ?? 'N/A') . "\n";
    if (isset($row['updated_at'])) {
        echo "Last Updated: " . $row['updated_at'] . "\n";
    }
} else {
    echo "No reporting_date found in settings table.\n";
}

// 6. Test update capability
echo "\n=== Update Test ===\n";
try {
    $test_date = date('Y-m-d H:i:s');
    $test_key = 'test_key_' . time();
    
    // Test insert
    $insert = $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('$test_key', 'test_value')");
    if ($insert) {
        echo "✓ Successfully inserted test record\n";
        
        // Test update
        $update = $conn->query("UPDATE settings SET setting_value = 'updated_value' WHERE setting_key = '$test_key'");
        if ($update) {
            echo "✓ Successfully updated test record\n";
            
            // Clean up
            $conn->query("DELETE FROM settings WHERE setting_key = '$test_key'");
            echo "✓ Cleaned up test record\n";
        } else {
            echo "✗ Failed to update test record: " . $conn->error . "\n";
        }
    } else {
        echo "✗ Failed to insert test record: " . $conn->error . "\n";
    }
} catch (Exception $e) {
    echo "✗ Test failed: " . $e->getMessage() . "\n";
}

echo "\n=== Database User Permissions ===\n";
$perms = $conn->query("SHOW GRANTS");
if ($perms) {
    while ($row = $perms->fetch_row()) {
        echo $row[0] . "\n";
    }
}

echo "\n=== Diagnostic Complete ===\n";

// Check current settings in database
echo "\n=== Current Settings in Database ===\n";
$settings = $conn->query("SELECT * FROM settings");

if ($settings->num_rows > 0) {
    echo "ID\tSetting Key\tSetting Value\n";
    while($row = $settings->fetch_assoc()) {
        echo $row['id'] . "\t" . $row['setting_key'] . "\t" . $row['setting_value'] . "\n";
    }
} else {
    echo "No settings found in the database.\n";
}

echo "\n=== Required Settings Check ===\n";

// Check for required settings
$required_settings = [
    'reporting_date' => 'Reporting Date',
    'active_attachment_period' => 'Active Attachment Period'
];

$all_settings_present = true;
foreach ($required_settings as $key => $name) {
    $check = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $check->bind_param("s", $key);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows > 0) {
        $value = $result->fetch_assoc()['setting_value'];
        echo "✅ <strong>$name</strong>: " . $value . "\n";
    } else {
        echo "❌ <strong>$name</strong>: Not set!\n";
        $all_settings_present = false;
    }
}

if (!$all_settings_present) {
    echo "\n=== Fix Missing Settings ===\n";
    echo "Please set the missing settings.\n";
}
?>
