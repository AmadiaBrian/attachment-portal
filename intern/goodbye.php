<?php
session_start();

// Include logging functionality
require_once '../logger.php';
app_log_request_start('goodbye.php');

// Log goodbye page access
app_log_event('system', 'goodbye_page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Account Deleted</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
</head>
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
.p {
    font-size: 1.2rem;
    color: burlywood;
}
</style>
<body class="d-flex justify-content-center align-items-center vh-100 bg-light">
    <div class="text-center">
        <h2 class="text-danger">Your account has been deleted.</h2>
        <p class="p">We're sorry to see you go. You can always come back and register again.</p>
        <a href="register.php" class="btn btn-primary">Register Again</a>
    </div>
</body>

</html>



