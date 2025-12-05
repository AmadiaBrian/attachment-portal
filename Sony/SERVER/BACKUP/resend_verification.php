<?php
session_start();
include 'db.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

// Include logging functionality
require_once 'logger.php';
app_log_request_start('resend_verification.php');

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);

    $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ? AND is_verified = 0");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $code = rand(100000, 999999);

        $update = $conn->prepare("UPDATE users SET verification_code = ? WHERE email = ?");
        $update->bind_param("ss", $code, $email);
        $update->execute();

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'otienobrian029@gmail.com';
            $mail->Password = 'dwuunoftzkodeome'; // App password
            $mail->SMTPSecure = 'tls';
            $mail->Port = 587;

            $mail->setFrom('otienobrian029@gmail.com', 'Sony Sugar Portal');
            $mail->addAddress($email, $user['name']);

            $mail->isHTML(true);
            $mail->Subject = 'Your Verification Code - Sony Sugar Portal';
            $mail->Body = "
                Hi <b>{$user['name']}</b>,<br><br>
                Your 6-digit verification code is: <b>$code</b><br><br>
                Please enter this on the verification page to activate your account.<br><br>
                Thank you,<br>
                Sony Sugar Portal Team
            ";

            $mail->send();
            $_SESSION['pending_user_email'] = $email;
            header("Location: verify_code.php");
            exit();
        } catch (Exception $e) {
            $message = "<div class='alert alert-danger'>❌ Email could not be sent. Error: " . $mail->ErrorInfo . "</div>";
        }
    } else {
        $message = "<div class='alert alert-danger'>❌ No unverified account found with that email.</div>";
    }
}
?>

<!-- HTML -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resend Verification Code - Sony Sugar Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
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
        .resend-box {
            background: #ffffffee;
            padding: 2.5rem;
            border-radius: 1rem;
            max-width: 420px;
            width: 100%;
            box-shadow: 0 12px 35px rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(12px);
            animation: slideIn 0.5s ease;
        }
        h3 {
            color: #1e3c72;
            margin-bottom: 1.5rem;
            text-align: center;
            font-weight: bold;
        }
        .form-control {
            height: 48px;
            border-radius: 0.625rem;
            border: 1.5px solid #ced4da;
        }
        .btn-primary {
            background: linear-gradient(90deg, #1e3c72, #4ea1ff);
            border: none;
            font-weight: bold;
            height: 48px;
            border-radius: 0.75rem;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            background: linear-gradient(90deg, #4ea1ff, #1e3c72);
            transform: scale(1.03);
        }
        .alert {
            text-align: center;
            font-weight: 600;
        }
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <div class="resend-box">
        <h3>Resend Verification Code</h3>
        <?= $message ?>
        <form method="POST">
            <input type="email" name="email" class="form-control mb-3" placeholder="Enter your email" required>
            <button type="submit" class="btn btn-primary w-100">Send Code</button>
        </form>
    </div>
</body>
</html>
