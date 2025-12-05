<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('update_reporting_date.php');

include 'db.php';

// Check admin logged in
if (!isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'unauthorized_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    header("Location: admin_login.php");
    exit();
}

app_log_event('admin', 'reporting_date_update_attempt', [
    'admin_user' => $_SESSION['admin_user'],
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reporting_date'])) {
    $reporting_date = $_POST['reporting_date'];  // Validate date format if needed

    app_log_event('admin', 'reporting_date_update_requested', [
        'admin_user' => $_SESSION['admin_user'],
        'new_reporting_date' => $reporting_date,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    // Insert or update the reporting_date setting
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('reporting_date', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("ss", $reporting_date, $reporting_date);
    
    if ($stmt->execute()) {
        app_log_event('admin', 'reporting_date_update_success', [
            'admin_user' => $_SESSION['admin_user'],
            'new_reporting_date' => $reporting_date,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'INFO');
    } else {
        app_log_event('admin', 'reporting_date_update_failed', [
            'admin_user' => $_SESSION['admin_user'],
            'new_reporting_date' => $reporting_date,
            'error' => $stmt->error,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'ERROR');
    }
    
    $stmt->close();

    app_log_request_end('success');
    // Redirect back with success message or to dashboard
    header("Location: admin_dashboard.php?msg=reporting_date_updated");
    exit();
} else {
    app_log_event('admin', 'invalid_reporting_date_request', [
        'admin_user' => $_SESSION['admin_user'],
        'request_method' => $_SERVER['REQUEST_METHOD'],
        'post_data' => $_POST,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    
    app_log_request_end('failed');
    header("Location: admin_dashboard.php");
    exit();
}
?>
