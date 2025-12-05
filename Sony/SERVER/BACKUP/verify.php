<?php
require 'db.php';
require_once 'logger.php';
app_log_request_start('verify.php');

// Log verification page access
app_log_event('verification', 'page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

if (isset($_GET['token'])) {
    $token = $_GET['token'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE token=? AND is_verified=0");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 1) {
        $update = $conn->prepare("UPDATE users SET is_verified=1, token=NULL WHERE token=?");
        $update->bind_param("s", $token);
        $update->execute();
        echo "<h2>✅ Email verified successfully! You can now log in.</h2>";
    } else {
        echo "<h2>❌ Invalid or already verified token.</h2>";
    }
} else {
    echo "<h2>❌ No token provided.</h2>";
}
?>
