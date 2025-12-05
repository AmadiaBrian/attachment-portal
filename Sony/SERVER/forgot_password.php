<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('forgot_password.php');

require 'db.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    
    app_log_event('password_reset', 'attempt', [
        'email' => $email,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        app_log_event('password_reset', 'invalid_email', [
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $message = "<div class='alert alert-danger'>❌ Invalid email address.</div>";
    } else {
        $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $code = rand(100000, 999999);

            app_log_event('password_reset', 'code_generated', [
                'email' => $email,
                'user_id' => $user['id'],
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'INFO');

            $update = $conn->prepare("UPDATE users SET verification_code=? WHERE email=?");
            $update->bind_param("ss", $code, $email);
            $update->execute();

            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'otienobrian029@gmail.com'; // Replace with your Gmail address
            $mail->Password = 'dwuunoftzkodeome'; // Use App Password (not Gmail password)
            $mail->SMTPSecure = 'tls';
            $mail->Port = 587;

                $mail->setFrom('otienobrian029@gmail.com', 'Sony Sugar');
                $mail->addAddress($email, $user['name']);

                $mail->isHTML(true);
                $mail->Subject = 'Password Reset Code';
                $mail->Body = "
                    Hello <b>{$user['name']}</b>,<br><br>
                    Your password reset verification code is: <b>$code</b><br><br>
                    Please enter this code on the verification page to continue.<br><br>
                    Regards,<br>Sony Sugar Support Team
                ";

                $mail->send();
                
                app_log_event('password_reset', 'email_sent_success', [
                    'email' => $email,
                    'user_id' => $user['id'],
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'INFO');
                
                $_SESSION['reset_email'] = $email;
                header("Location: verify_reset_code.php");
                exit();
            } catch (Exception $e) {
                app_log_event('password_reset', 'email_send_failed', [
                    'email' => $email,
                    'user_id' => $user['id'],
                    'error' => $e->getMessage(),
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'ERROR');
                $message = "<div class='alert alert-danger'>❌ Could not send email. {$mail->ErrorInfo}</div>";
            }
        } else {
            app_log_event('password_reset', 'user_not_found', [
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'WARN');
            $message = "<div class='alert alert-danger'>❌ No user found with that email.</div>";
        }
    }
}

app_log_request_end('success');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Forgot Password - Kenya EduHub</title>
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
            padding: 2rem 2.5rem;
            border-radius: 1rem;
            box-shadow: 0 0 20px rgba(0,0,0,0.2);
            background-color: #fff;
            width: 100%;
            max-width: 420px;
        }
        h3 {
            text-align: center;
            margin-bottom: 1.5rem;
            color: #1e3c72;
        }
        .form-control:focus {
            border-color: #1e3c72;
            box-shadow: 0 0 0 0.2rem rgba(30, 60, 114, 0.25);
        }
        .btn-primary {
            background: #1e3c72;
            border: none;
            font-weight: 600;
        }
        .btn-primary:hover {
            background: #16325c;
        }
    </style>
</head>
<body>
    <div class="card">
        <h3>🔐 Forgot Your Password?</h3>
        <?= $message ?>
        <form method="POST" novalidate>
            <div class="mb-3">
                <label for="email" class="form-label">Registered Email</label>
                <input type="email" class="form-control" name="email" id="email" placeholder="Enter your email" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Send Verification Code</button>
        </form>
        <p class="text-center mt-3"><a href="login.php">← Back to Login</a></p>
    </div>
</body>
</html>
