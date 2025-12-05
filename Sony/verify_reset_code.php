<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('verify_reset_code.php');

require 'db.php';

if (!isset($_SESSION['reset_email'])) {
    app_log_event('password_reset', 'session_expired', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'session_data' => array_keys($_SESSION)
    ], 'WARN');
    die("Session expired.");
}

$email = $_SESSION['reset_email'];
$message = "";

app_log_event('password_reset', 'code_verification_page_access', [
    'email' => $email,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code']);

    app_log_event('password_reset', 'code_verification_attempt', [
        'email' => $email,
        'code_length' => strlen($code),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    $stmt = $conn->prepare("SELECT id FROM users WHERE email=? AND verification_code=?");
    $stmt->bind_param("ss", $email, $code);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows === 1) {
        app_log_event('password_reset', 'code_verification_success', [
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'INFO');
        $_SESSION['reset_verified'] = true;
        header("Location: reset_password.php");
        exit();
    } else {
        app_log_event('password_reset', 'code_verification_failed', [
            'email' => $email,
            'code_length' => strlen($code),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $message = "<div class='alert alert-danger text-center'>❌ Invalid verification code. Please try again.</div>";
    }
}

app_log_request_end('success');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verify Code - Kenya EduHub</title>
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

        .card {
            background: #fff;
            border-radius: 1rem;
            padding: 2rem 2.5rem;
            box-shadow: 0 0 20px rgba(0,0,0,0.15);
            width: 100%;
            max-width: 400px;
        }
        h3 {
            text-align: center;
            color: #1e3c72;
            margin-bottom: 1.5rem;
        }
        .form-control:focus {
            border-color: #1e3c72;
            box-shadow: 0 0 0 0.2rem rgba(30, 60, 114, 0.25);
        }
        .btn-primary {
            background-color: #1e3c72;
            border: none;
            font-weight: 600;
        }
        .btn-primary:hover {
            background-color: #16325c;
        }
    </style>
</head>
<body>
    <div class="card">
        <h3>🔑 Verify Reset Code</h3>
        <?= $message ?>
        <form method="POST" novalidate>
            <div class="mb-3">
                <label for="code" class="form-label">6-digit Code</label>
                <input type="text" name="code" id="code" class="form-control" placeholder="Enter code" required pattern="\d{6}">
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify</button>
        </form>
        <p class="text-center mt-3">
            <a href="forgot_password.php" class="text-decoration-none">← Go back</a>
        </p>
    </div>
</body>
</html>
