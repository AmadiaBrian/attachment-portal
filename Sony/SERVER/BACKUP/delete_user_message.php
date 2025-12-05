<?php
session_start();
session_regenerate_id(true);

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';

$user_id = $_SESSION['user'];
$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message_id'])) {
    $message_id = intval($_POST['message_id']);
    
    try {
        // Verify the message belongs to the current user
        $check_stmt = $conn->prepare("SELECT id FROM messages WHERE id = ? AND user_id = ?");
        $check_stmt->bind_param("ii", $message_id, $user_id);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        
        if ($result->num_rows > 0) {
            // Delete the message
            $delete_stmt = $conn->prepare("DELETE FROM messages WHERE id = ? AND user_id = ?");
            $delete_stmt->bind_param("ii", $message_id, $user_id);
            
            if ($delete_stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'Message deleted successfully';
            } else {
                $response['message'] = 'Failed to delete message';
            }
            $delete_stmt->close();
        } else {
            $response['message'] = 'Message not found or access denied';
        }
        $check_stmt->close();
        
    } catch (Exception $e) {
        error_log("Delete message error: " . $e->getMessage());
        $response['message'] = 'An error occurred while deleting the message';
    }
} else {
    $response['message'] = 'Invalid request';
}

$conn->close();

// Return JSON response
header('Content-Type: application/json');
echo json_encode($response);
?> 