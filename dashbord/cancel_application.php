<?php
session_start();
require_once __DIR__ . '/../db.php';

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

// Check if application ID is provided
if (!isset($_POST['app_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Application ID is required']);
    exit();
}

$app_id = (int)$_POST['app_id'];
$user_id = $_SESSION['user'];

// Start transaction
$conn->begin_transaction();

try {
    // First, verify the application belongs to the user and is pending, and get the document path
    $check_stmt = $conn->prepare("SELECT id, document_path FROM applications WHERE id = ? AND user_id = ? AND status = 'pending'");
    $check_stmt->bind_param("ii", $app_id, $user_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('Application not found, already processed, or you do not have permission to cancel it');
    }
    
    $application = $result->fetch_assoc();
    $document_path = $application['document_path'];
    
    // Delete the associated document file if it exists
    if (!empty($document_path)) {
        $full_path = __DIR__ . '/../uploads/' . basename($document_path);
        if (file_exists($full_path)) {
            if (!unlink($full_path)) {
                throw new Exception('Failed to delete the associated document file');
            }
        }
    }
    
    // Delete the application record
    $delete_stmt = $conn->prepare("DELETE FROM applications WHERE id = ?");
    $delete_stmt->bind_param("i", $app_id);
    $delete_stmt->execute();
    
    if ($delete_stmt->affected_rows === 0) {
        throw new Exception('Failed to delete the application');
    }
    
    // Commit the transaction
    $conn->commit();
    
    // Return success response
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Application cancelled and removed successfully']);
    
} catch (Exception $e) {
    // Rollback the transaction on error
    $conn->rollback();
    
    // Log the error
    error_log("Error cancelling application: " . $e->getMessage());
    
    // Return error response
    header('Content-Type: application/json');
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>
