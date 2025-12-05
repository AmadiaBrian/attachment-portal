<?php
session_start();
require_once __DIR__ . '/../logger.php';
app_log_request_start('delete_application.php');

if (!isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'unauthorized_access', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    header("Location: ../admin_login.php");
    exit();
}

app_log_event('admin', 'delete_application_attempt', [
    'admin_user' => $_SESSION['admin_user'],
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

require_once __DIR__ . '/../db.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    app_log_event('admin', 'invalid_application_id', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    die("Invalid application ID.");
}

$app_id = intval($_GET['id']);

// First, fetch the document and passport filenames to delete the files from the server
$sql = "SELECT document_path, passport FROM applications JOIN users ON applications.user_id = users.id WHERE applications.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $app_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    app_log_event('admin', 'application_not_found', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    die("Application not found.");
}

$app = $result->fetch_assoc();

// Delete the application row from database
$deleteSql = "DELETE FROM applications WHERE id = ?";
$deleteStmt = $conn->prepare($deleteSql);
$deleteStmt->bind_param("i", $app_id);

if ($deleteStmt->execute()) {
    app_log_event('admin', 'application_deleted', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'INFO');
    // Delete uploaded document file if exists
    if (!empty($app['document_path']) && file_exists('../uploads/' . $app['document_path'])) {
        unlink('../uploads/' . $app['document_path']);
        app_log_event('admin', 'document_file_deleted', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'INFO');
    }

    // Delete passport file if exists
    if (!empty($app['passport']) && file_exists('../uploads/passport/' . $app['passport'])) {
        unlink('../uploads/passport/' . $app['passport']);
        app_log_event('admin', 'passport_file_deleted', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'INFO');
    }

    app_log_request_end('success');
    header("Location: ../admin");
    exit();
} else {
    app_log_event('admin', 'application_delete_failed', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'ERROR');
    app_log_request_end('failed');
    die("Failed to delete application: " . $conn->error);
}
