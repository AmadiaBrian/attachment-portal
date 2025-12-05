<?php
session_start();
require_once 'db.php';

// Set JSON content type
header('Content-Type: application/json');

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false, 
        'message' => 'You must be logged in to change your password.',
        'type' => 'auth_error'
    ]);
    exit();
}

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false, 
        'message' => 'Invalid request method. Please use POST.',
        'type' => 'method_error'
    ]);
    exit();
}

// Get and sanitize user input
$current_password = trim($_POST['current_password'] ?? '');
$new_password = trim($_POST['new_password'] ?? '');
$confirm_password = trim($_POST['confirm_password'] ?? '');
$user_id = (int)$_SESSION['user'];

// Validate input
$errors = [];

if (empty($current_password)) {
    $errors['current_password'] = 'Current password is required';
}

if (empty($new_password)) {
    $errors['new_password'] = 'New password is required';
} elseif (strlen($new_password) < 8) {
    $errors['new_password'] = 'Password must be at least 8 characters long';
} elseif (!preg_match('/[A-Z]/', $new_password)) {
    $errors['new_password'] = 'Password must contain at least one uppercase letter';
} elseif (!preg_match('/[a-z]/', $new_password)) {
    $errors['new_password'] = 'Password must contain at least one lowercase letter';
} elseif (!preg_match('/[0-9]/', $new_password)) {
    $errors['new_password'] = 'Password must contain at least one number';
}

if (empty($confirm_password)) {
    $errors['confirm_password'] = 'Please confirm your new password';
} elseif ($new_password !== $confirm_password) {
    $errors['confirm_password'] = 'Passwords do not match';
}

// If there are validation errors, return them
if (!empty($errors)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Please fix the following errors:',
        'errors' => $errors,
        'type' => 'validation_error'
    ]);
    exit();
}

try {
    // Get current password hash from database
    $stmt = $conn->prepare("SELECT id, password, email FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('User not found');
    }
    
    $user = $result->fetch_assoc();
    
    // Verify current password
    if (!password_verify($current_password, $user['password'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false, 
            'message' => 'The current password you entered is incorrect',
            'type' => 'auth_error',
            'field' => 'current_password'
        ]);
        exit();
    }
    
    // Check if new password is different from current password
    if ($current_password === $new_password) {
        http_response_code(422);
        echo json_encode([
            'success' => false, 
            'message' => 'New password must be different from current password',
            'type' => 'validation_error',
            'field' => 'new_password'
        ]);
        exit();
    }
    
    // Hash the new password
    $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
    
    // Update password in database
    $updateStmt = $conn->prepare("UPDATE users SET password = ?, token = NULL WHERE id = ?");
    $updateStmt->bind_param("si", $new_password_hash, $user_id);
    
    if ($updateStmt->execute()) {
        // Log out all other sessions
        session_destroy();
        
        // Start a new session to store the success message
        session_start();
        $_SESSION['password_changed'] = true;
        $_SESSION['message'] = [
            'type' => 'success',
            'title' => 'Success!',
            'text' => 'Your password has been updated successfully. Please log in with your new password.'
        ];
        
        echo json_encode([
            'success' => true, 
            'message' => 'Password updated successfully. Redirecting to login...',
            'redirect' => 'login.php'
        ]);
    } else {
        throw new Exception('Failed to update password. Please try again later.');
    }
    
    $updateStmt->close();
    $stmt->close();
    $conn->close();
    
} catch (Exception $e) {
    error_log('Password update error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'An unexpected error occurred. Please try again later.',
        'type' => 'server_error'
    ]);
    exit();
}