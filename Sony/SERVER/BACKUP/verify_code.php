<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('verify_code.php');

require 'db.php';

if (!isset($_SESSION['pending_user_email'])) {
    app_log_event('verification', 'invalid_session', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    die("Session expired or invalid access.");
}

$email = $_SESSION['pending_user_email'];
$message = "";

app_log_event('verification', 'page_view', ['email' => $email], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code']);

    app_log_event('verification', 'code_submitted', ['email' => $email, 'code_length' => strlen($code)], 'INFO');

    // Fetch the correct code from DB
    $stmt = $conn->prepare("SELECT verification_code, is_verified FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows === 1) {
        $row = $result->fetch_assoc();
        $correctCode = $row['verification_code'];
        $isVerified = $row['is_verified'];

        if ($isVerified == 1) {
            $message = "<div class='alert alert-info'>✅ Your email is already verified.</div>";
            app_log_event('verification', 'already_verified', ['email' => $email], 'INFO');
        } elseif ($code === $correctCode) {
            // Update is_verified to 1
            $update = $conn->prepare("UPDATE users SET is_verified = 1, verification_code = NULL WHERE email = ?");
            $update->bind_param("s", $email);
            
            if ($update->execute()) {
                app_log_event('verification', 'successful', ['email' => $email], 'INFO');
                
                unset($_SESSION['pending_user_email']);
                $_SESSION['reset_verified'] = true;

                // Redirect to success or login
                header("Location: login.php");
                exit();
            } else {
                app_log_event('verification', 'update_failed', [
                    'email' => $email, 
                    'error' => $update->error
                ], 'ERROR');
                $message = "<div class='alert alert-danger'>❌ Verification update failed. Please try again.</div>";
            }
        } else {
            $message = "<div class='alert alert-danger'>❌ Invalid verification code. Please try again.</div>";
            app_log_event('verification', 'invalid_code', ['email' => $email], 'WARN');
        }
    } else {
        $message = "<div class='alert alert-danger'>❌ No matching user found.</div>";
        app_log_event('verification', 'user_not_found', ['email' => $email], 'WARN');
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verify Code</title>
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
        }

        .verify-container {
            background: white;
            padding: 2.5rem;
            border-radius: 1rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            max-width: 420px;
            width: 100%;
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
            font-weight: bold;
        }

        .btn-primary:hover {
            background: #16305d;
        }
    </style>
</head>
<body>
    <div class="verify-container">
        <h3>🔐 Email Verification</h3>

        <?php if (!empty($message)) echo $message; ?>

        <form method="POST" novalidate>
            <div class="mb-3">
                <label for="code" class="form-label">Enter 6-digit Code</label>
                <input type="text" id="code" name="code" class="form-control" placeholder="e.g. 123456" required pattern="\d{6}">
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify</button>
        </form>
    </div>
<?php
app_log_request_end('success');
?>
</body>
</html>
