<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('admin_delete_user.php');

include 'db.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    app_log_event('admin', 'unauthorized_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'session_user' => $_SESSION['user'] ?? 'none',
        'session_role' => $_SESSION['role'] ?? 'none'
    ], 'WARN');
    http_response_code(403);
    exit("Access denied.");
}

app_log_event('admin', 'delete_user_attempt', [
    'admin_user' => $_SESSION['user'],
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    $userId = (int) $_POST['user_id'];
    $now = date('Y-m-d H:i:s');

    app_log_event('admin', 'user_deletion_requested', [
        'admin_user' => $_SESSION['user'],
        'target_user_id' => $userId,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    // Soft delete the user
    $stmt = $conn->prepare("UPDATE users SET deleted_at = ? WHERE id = ?");
    $stmt->bind_param("si", $now, $userId);

    if ($stmt->execute()) {
        app_log_event('admin', 'user_deletion_success', [
            'admin_user' => $_SESSION['user'],
            'target_user_id' => $userId,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'INFO');
        echo "User account soft-deleted.";
    } else {
        app_log_event('admin', 'user_deletion_failed', [
            'admin_user' => $_SESSION['user'],
            'target_user_id' => $userId,
            'error' => $conn->error,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'ERROR');
        echo "Failed to delete user.";
    }
} else {
    app_log_event('admin', 'invalid_delete_request', [
        'admin_user' => $_SESSION['user'],
        'request_method' => $_SERVER['REQUEST_METHOD'],
        'post_data' => $_POST,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    echo "Invalid request.";
}

app_log_request_end('success');
?>
