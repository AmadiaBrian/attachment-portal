<?php
// Display all errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Include database connection
require_once '../includes/db.php';

// Set response header
header('Content-Type: application/json');

// Check if the request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Validate input
if (empty($_POST['application_id'])) {
    echo json_encode(['success' => false, 'message' => 'Application ID is required']);
    exit;
}

$application_id = intval($_POST['application_id']);
$user_id = $_SESSION['user'];

// Check if file was uploaded without errors
if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
    $error = 'No file was uploaded or there was an upload error.';
    if (isset($_FILES['document']['error'])) {
        switch ($_FILES['document']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error = 'The uploaded file exceeds the maximum file size limit.';
                break;
            case UPLOAD_ERR_PARTIAL:
                $error = 'The uploaded file was only partially uploaded.';
                break;
            case UPLOAD_ERR_NO_FILE:
                $error = 'No file was uploaded.';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $error = 'Missing a temporary folder.';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $error = 'Failed to write file to disk.';
                break;
            case UPLOAD_ERR_EXTENSION:
                $error = 'A PHP extension stopped the file upload.';
                break;
        }
    }
    echo json_encode(['success' => false, 'message' => $error]);
    exit;
}

// Validate file type (only PDF)
$file_type = $_FILES['document']['type'];
$allowed_types = ['application/pdf'];

if (!in_array($file_type, $allowed_types)) {
    echo json_encode(['success' => false, 'message' => 'Only PDF files are allowed']);
    exit;
}

// Validate file size (max 5MB)
$max_size = 5 * 1024 * 1024; // 5MB in bytes
if ($_FILES['document']['size'] > $max_size) {
    echo json_encode(['success' => false, 'message' => 'File size exceeds the maximum limit of 5MB']);
    exit;
}

// Check if the application belongs to the user
$stmt = $conn->prepare("SELECT id, document_path FROM applications WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $application_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Application not found or access denied']);
    exit;
}

$application = $result->fetch_assoc();
$old_document_path = $application['document_path'];

// Create uploads directory if it doesn't exist
$upload_dir = '../uploads/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Generate a unique filename to prevent overwriting
$file_extension = pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION);
$new_filename = 'doc_' . $user_id . '_' . time() . '.' . $file_extension;
$destination = $upload_dir . $new_filename;

// Move the uploaded file to the destination
if (!move_uploaded_file($_FILES['document']['tmp_name'], $destination)) {
    $error = error_get_last();
    $errorMsg = 'Failed to move uploaded file. ';
    $errorMsg .= isset($error['message']) ? $error['message'] : 'Unknown error occurred.';
    $errorMsg .= ' Destination: ' . $destination;
    
    // Check directory permissions
    if (!is_writable(dirname($destination))) {
        $errorMsg .= ' Directory is not writable. Please check permissions.';
    }
    
    echo json_encode(['success' => false, 'message' => $errorMsg]);
    exit;
}

// Update the database with the new document path
$new_document_path = 'uploads/' . $new_filename;

// Verify the file was actually moved
if (!file_exists($destination)) {
    $error = 'Error: File was not saved correctly. Destination: ' . $destination;
    error_log($error);
    echo json_encode(['success' => false, 'message' => $error]);
    exit;
}

// Check file size to ensure it was fully uploaded
if (filesize($destination) === 0) {
    unlink($destination); // Remove empty file
    $error = 'Error: The uploaded file is empty. File: ' . $destination;
    error_log($error);
    echo json_encode(['success' => false, 'message' => $error]);
    exit;
}

// Log the update attempt
error_log("Attempting to update document for application ID: " . $application_id);
error_log("New document path: " . $new_document_path);

$update_stmt = $conn->prepare("UPDATE applications SET document_path = ? WHERE id = ?");
if ($update_stmt === false) {
    $error = 'Database prepare error: ' . $conn->error;
    error_log($error);
    echo json_encode(['success' => false, 'message' => $error]);
    exit;
}

$update_stmt->bind_param("si", $new_document_path, $application_id);

if ($update_stmt->execute()) {
    // Check how many rows were affected
    $affected_rows = $update_stmt->affected_rows;
    error_log("Update executed. Affected rows: " . $affected_rows);
    
    if ($affected_rows > 0) {
        // Delete the old document if it exists and is different from the new one
        if (!empty($old_document_path) && file_exists('../' . $old_document_path) && ('../' . $old_document_path !== $destination)) {
            if (@unlink('../' . $old_document_path)) {
                error_log("Old document deleted: " . $old_document_path);
            } else {
                error_log("Failed to delete old document: " . $old_document_path);
            }
        }
        
        $response = [
            'success' => true, 
            'message' => 'Document updated successfully',
            'document_path' => $new_document_path,
            'file_exists' => file_exists($destination) ? 'yes' : 'no',
            'file_size' => filesize($destination)
        ];
        error_log("Update successful: " . print_r($response, true));
        echo json_encode($response);
    } else {
        $error = 'No rows affected. Document path might be the same or record not found.';
        error_log($error);
        // Don't delete the file if no rows were affected (nothing was updated)
        echo json_encode(['success' => false, 'message' => $error]);
    }
} else {
    $error = 'Database execute error: ' . $update_stmt->error;
    error_log($error);
    // Delete the uploaded file if database update fails
    if (file_exists($destination)) {
        if (@unlink($destination)) {
            error_log("Deleted uploaded file after database error: " . $destination);
        } else {
            error_log("Failed to delete uploaded file after database error: " . $destination);
        }
    }
    echo json_encode(['success' => false, 'message' => $error]);
}

$update_stmt->close();
$conn->close();
?>
