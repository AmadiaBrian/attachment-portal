<?php
session_start();
require_once 'db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Only allow access from admin
if (!isset($_SESSION['admin_user'])) {
    die("Access Denied: Admin login required");
}

// Set content type to text/plain for better readability
header('Content-Type: text/plain');

echo "=== Reporting Date Debug ===\n\n";

try {
    // 1. Check if this is a POST request with reporting_date
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['reporting_date'])) {
        throw new Exception("Invalid request. Please submit the form with a date.");
    }

    $reporting_date = trim($_POST['reporting_date']);
    echo "1. Received date: " . $reporting_date . "\n";

    // 2. Validate the date format (YYYY-MM-DD)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reporting_date)) {
        throw new Exception("Invalid date format. Please use YYYY-MM-DD format.");
    }
    echo "2. Date format is valid\n";

    // 3. Check current value in database
    $current = $conn->query("SELECT * FROM settings WHERE setting_key = 'reporting_date'");
    if ($current === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }
    
    if ($current->num_rows > 0) {
        $row = $current->fetch_assoc();
        echo "3. Current value in database: " . $row['setting_value'] . " (ID: " . $row['id'] . ")\n";
    } else {
        echo "3. No existing reporting_date found in database\n";
    }

    // 4. Update the database
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('reporting_date', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    $stmt->bind_param("ss", $reporting_date, $reporting_date);
    $result = $stmt->execute();
    
    if ($result === false) {
        throw new Exception("Update failed: " . $stmt->error);
    }
    
    $affected_rows = $stmt->affected_rows;
    echo "4. Database update successful. Rows affected: " . $affected_rows . "\n";

    // 5. Verify the update
    $verify = $conn->query("SELECT * FROM settings WHERE setting_key = 'reporting_date'");
    if ($verify && $verify->num_rows > 0) {
        $row = $verify->fetch_assoc();
        echo "5. Verified update - New value: " . $row['setting_value'] . "\n";
    } else {
        echo "5. Warning: Could not verify update in database\n";
    }

    // 6. Log the change
    $log_message = "Reporting date updated to: " . $reporting_date;
    error_log($log_message);
    echo "\n=== Update Successful ===\n";
    echo $log_message . "\n";
    
    // 7. Redirect back to admin dashboard
    header("Location: admin_dashboard.php?success=reporting_date_updated&new_date=" . urlencode($reporting_date));
    exit();
    
} catch (Exception $e) {
    echo "\n=== ERROR ===\n";
    echo $e->getMessage() . "\n";
    echo "\nDebug Info:\n";
    echo "POST data: " . print_r($_POST, true) . "\n";
    
    // Log the error
    error_log("Reporting date update failed: " . $e->getMessage());
    
    // Don't redirect, let the error be displayed
    die();
}
?>
