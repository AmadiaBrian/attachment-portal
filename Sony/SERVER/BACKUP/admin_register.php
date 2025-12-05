<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('admin_register.php');

include 'db.php'; // your database connection

$error = '';
$success = '';

app_log_event('admin', 'admin_register_page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    app_log_event('admin', 'admin_register_attempt', [
        'email' => $email,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    // Basic validation
    if (empty($name) || empty($email) || empty($password)) {
        app_log_event('admin', 'admin_register_validation_failed', [
            'email' => $email,
            'reason' => 'empty_fields',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        app_log_event('admin', 'admin_register_validation_failed', [
            'email' => $email,
            'reason' => 'invalid_email',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $error = "Please enter a valid email address.";
    } else {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            app_log_event('admin', 'admin_register_email_exists', [
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'WARN');
            $error = "Email is already registered.";
        } else {
            // Hash the password
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Insert new admin
            $insert = $conn->prepare("INSERT INTO admins (name, email, password) VALUES (?, ?, ?)");
            $insert->bind_param("sss", $name, $email, $passwordHash);

            if ($insert->execute()) {
                app_log_event('admin', 'admin_register_success', [
                    'email' => $email,
                    'admin_id' => $conn->insert_id,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'INFO');
                $success = "Registration successful! You can now <a href='index.php'>login</a>.";
            } else {
                app_log_event('admin', 'admin_register_failed', [
                    'email' => $email,
                    'error' => $conn->error,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'ERROR');
                $error = "Something went wrong. Please try again later.";
            }
        }
        $stmt->close();
    }
}

app_log_request_end('success');
?>

