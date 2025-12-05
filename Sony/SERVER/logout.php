<?php
session_start();
require_once __DIR__ . '/logger.php';

// Log logout event before destroying session
if (isset($_SESSION['user'])) {
    app_log_event('auth', 'logout', [
        'user_id' => $_SESSION['user'],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');
} elseif (isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'logout', [
        'admin_user' => $_SESSION['admin_user'],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');
} else {
    app_log_event('auth', 'logout_unknown', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
}

session_destroy();
header("Location: index.php");
exit();
