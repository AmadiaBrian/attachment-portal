<?php
session_start();
require_once 'db.php'; // Your DB connection file, adjust as needed

$message = '';
$showResetForm = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['email']) && !isset($_POST['new_password'])) {
        // Step 1: Email submitted, check if exists
        $email = trim($_POST['email']);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            // Prepare statement to check email in DB
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                // Email exists, show password reset form
                $_SESSION['reset_email'] = $email;
                $showResetForm = true;
            } else {
                $message = "No user found with that email address.";
            }
            $stmt->close();
        } else {
            $message = "Please enter a valid email address.";
        }
    } elseif (isset($_POST['new_password'], $_POST['confirm_password'])) {
        // Step 2: New password submitted, update DB
        if (!isset($_SESSION['reset_email'])) {
            $message = "Session expired. Please start again.";
        } else {
            $email = $_SESSION['reset_email'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];

            if ($new_password !== $confirm_password) {
                $message = "Passwords do not match.";
                $showResetForm = true;
            } elseif (strlen($new_password) < 6) {
                $message = "Password must be at least 6 characters.";
                $showResetForm = true;
            } else {
                // Hash the new password and update DB
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
                $stmt->bind_param("ss", $hashed_password, $email);
                if ($stmt->execute()) {
                    $message = "Password updated successfully! You can now <a href='login.php'>login</a>.";
                    unset($_SESSION['reset_email']);
                } else {
                    $message = "Failed to update password. Please try again.";
                    $showResetForm = true;
                }
                $stmt->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Forgot Password - Kenya EduHub</title>
    <link rel="stylesheet" href="login.css" />
</head>
<body>
    <div class="container">
        <h2>Forgot Password</h2>

        <?php if ($message): ?>
            <p><?= $message ?></p>
        <?php endif; ?>

        <?php if ($showResetForm): ?>
            <form method="post" action="">
                <input type="password" name="new_password" placeholder="Enter new password" required />
                <input type="password" name="confirm_password" placeholder="Confirm new password" required />
                <button type="submit">Reset Password</button>
            </form>
        <?php else: ?>
            <form method="post" action="">
                <input type="email" name="email" placeholder="Enter your registered email" required />
                <button type="submit">Verify Email</button>
            </form>
        <?php endif; ?>

        <p><a href="login.php">Back to Login</a></p>
    </div>
</body>
</html>
