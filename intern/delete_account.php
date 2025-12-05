<?php
session_start();
include '../db.php';

// Include logging functionality
require_once 'logger.php';
app_log_request_start('delete_account.php');

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    app_log_event('auth', 'unauthorized_delete_account_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ], 'WARN');
    header("Location: ../login.php");
    exit();
}

// Log account deletion attempt
app_log_event('account', 'delete_attempt', [
    'user_id' => $_SESSION['user'],
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

$userId = $_SESSION['user'];

// 1. Delete passport file if it exists
$query = $conn->prepare("SELECT passport FROM users WHERE id = ?");
$query->bind_param("i", $userId);
$query->execute();
$query->bind_result($passport);
$query->fetch();
$query->close();

if (!empty($passport)) {
    $passportPath = "../uploads/passports/" . $passport;
    if (file_exists($passportPath)) {
        unlink($passportPath);
    }
}

// 2. Delete any related applications first
$stmt = $conn->prepare("DELETE FROM applications WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->close();

// 3. Delete from other related tables if needed (like internship_applications, messages etc)

// 4. Finally delete the user
$delete = $conn->prepare("DELETE FROM users WHERE id = ?");
$delete->bind_param("i", $userId);

if ($delete->execute()) {
    session_unset();
    session_destroy();
    header("Location: goodbye.php"); // Optional redirect page after deletion
    exit();
} else {
    echo "❌ Error deleting account. Please try again.";
}
?>
