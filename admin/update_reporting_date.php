<?php
session_start();
include '../db.php';

// Check admin logged in
if (!isset($_SESSION['admin_user'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }
    header("Location: ../admin_login.php");
    exit();
}

// Function to send JSON response
function sendJsonResponse($success, $message = '', $data = []) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit();
}

// Check if it's an AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reporting_date'])) {
    $reporting_date = trim($_POST['reporting_date']);
    
    // Basic date validation
    if (empty($reporting_date)) {
        if ($isAjax) {
            sendJsonResponse(false, 'Reporting date cannot be empty');
        } else {
            $_SESSION['error'] = 'Reporting date cannot be empty';
            header("Location: ../admin");
            exit();
        }
    }

    try {
        // Insert or update the reporting_date setting
        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('reporting_date', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->bind_param("ss", $reporting_date, $reporting_date);
        
        if ($stmt->execute()) {
            // Set success message in session
            $_SESSION['success'] = 'Reporting date updated successfully';
            
            if ($isAjax) {
                sendJsonResponse(true, 'Reporting date updated successfully', [
                    'reporting_date' => $reporting_date,
                    'formatted_date' => date('F j, Y', strtotime($reporting_date)),
                    'redirect' => '../admin'  // Add redirect URL to JSON response
                ]);
            } else {
                // For non-AJAX requests, redirect immediately
                header("Location: ../admin");
                exit();
            }
        } else {
            throw new Exception('Failed to update reporting date');
        }
    } catch (Exception $e) {
        if ($isAjax) {
            sendJsonResponse(false, $e->getMessage());
        } else {
            $_SESSION['error'] = 'An error occurred while updating the reporting date';
            header("Location: ../admin");
            exit();
        }
    }
} else {
    if ($isAjax) {
        sendJsonResponse(false, 'Invalid request');
    } else {
        header("Location: ../admin");
        exit();
    }
}
?>
