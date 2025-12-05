<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('reset_password.php');

require 'db.php';

if (!isset($_SESSION['reset_email']) || !isset($_SESSION['reset_verified'])) {
    app_log_event('password_reset', 'unauthorized_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'session_data' => array_keys($_SESSION)
    ], 'WARN');
    die("Unauthorized access.");
}

$email = $_SESSION['reset_email'];
$message = "";

app_log_event('password_reset', 'reset_page_access', [
    'email' => $email,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];

    app_log_event('password_reset', 'password_update_attempt', [
        'email' => $email,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    if ($pass !== $confirm) {
        app_log_event('password_reset', 'password_mismatch', [
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $message = "<div class='alert alert-danger'>❌ Passwords do not match.</div>";
    } elseif (strlen($pass) < 6) {
        app_log_event('password_reset', 'password_too_short', [
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $message = "<div class='alert alert-danger'>❌ Password must be at least 6 characters.</div>";
    } else {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password=?, verification_code=NULL WHERE email=?");
        $stmt->bind_param("ss", $hash, $email);
        if ($stmt->execute()) {
            app_log_event('password_reset', 'password_update_success', [
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'INFO');
            unset($_SESSION['reset_email'], $_SESSION['reset_verified']);
            $message = "<div class='alert alert-success'>✅ Password reset successful. <a href='login.php' class='alert-link'>Login now</a></div>";
        } else {
            app_log_event('password_reset', 'password_update_failed', [
                'email' => $email,
                'error' => $conn->error,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'ERROR');
            $message = "<div class='alert alert-danger'>❌ Failed to update password. Try again later.</div>";
        }
    }
}

app_log_request_end('success');
?>

<!-- HTML -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reset Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
       body {
    background: 
        linear-gradient(135deg, rgba(9, 29, 31, 0.9) 0%, rgba(11, 79, 63, 0.9) 100%),
        url('sony back.jpg') no-repeat center center fixed;
    background-size: cover;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 1rem;
    color: #222831;
    /* Performance optimizations */
    will-change: auto;
    contain: layout style paint;
}
        .reset-container {
            background: white;
            padding: 2rem 2.5rem;
            border-radius: 1rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            max-width: 450px;
            width: 100%;
        }
        .form-control:focus {
            border-color: #1e3c72;
            box-shadow: 0 0 0 0.2rem rgba(30, 60, 114, 0.25);
        }
        .btn-primary {
            background: #1e3c72;
            border: none;
            font-weight: bold;
        }
        .btn-primary:hover {
            background: #17325e;
        }
        h3 {
            text-align: center;
            margin-bottom: 1.5rem;
            color: #1e3c72;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <h3>🔐 Reset Your Password</h3>

        <?= $message ?>

        <form method="POST" novalidate>
            <div class="mb-3">
                <label for="new_password" class="form-label">New Password</label>
                <input type="password" id="new_password" name="new_password" class="form-control" required placeholder="Enter new password">
            </div>

            <div class="mb-4">
                <label for="confirm_password" class="form-label">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required placeholder="Confirm new password">
            </div>

            <button type="submit" class="btn btn-primary w-100">Reset Password</button>
        </form>
    </div>
</body>
</html>
