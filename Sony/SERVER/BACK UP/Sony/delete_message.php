<?php
session_start();
session_regenerate_id(true);

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'db.php';

$user_id = $_SESSION['user'];
$response = ['success' => false, 'message' => 'Invalid request'];

// Check if it's a POST request with message ID
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message_id'])) {
    $message_id = intval($_POST['message_id']);
    
    if ($message_id > 0) {
        try {
            // Verify the message belongs to the current user and delete it
            $stmt = $conn->prepare("DELETE FROM messages WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $message_id, $user_id);
            
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $response = ['success' => true, 'message' => 'Message deleted successfully'];
                } else {
                    $response = ['success' => false, 'message' => 'Message not found or already deleted'];
                }
            } else {
                $response = ['success' => false, 'message' => 'Failed to delete message'];
            }
            
            $stmt->close();
        } catch (Exception $e) {
            error_log("Delete message error: " . $e->getMessage());
            $response = ['success' => false, 'message' => 'System error occurred'];
        }
    } else {
        $response = ['success' => false, 'message' => 'Invalid message ID'];
    }
}

$conn->close();

// Return JSON response
header('Content-Type: application/json');
echo json_encode($response);
?> 