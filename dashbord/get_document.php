<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../../logs/php_errors.log');

// Start session and include database connection
session_start();
require_once __DIR__ . '/../db.php';

// Set JSON header
header('Content-Type: application/json');

// Create logs directory if it doesn't exist
if (!is_dir(__DIR__ . '/../../logs')) {
    mkdir(__DIR__ . '/../../logs', 0755, true);
}

// Initialize response array
$response = ['success' => false, 'message' => ''];

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Unauthorized access. Please log in.');
    }

    // Check if application ID is provided and valid
    if (!isset($_GET['app_id']) || !is_numeric($_GET['app_id'])) {
        throw new Exception('Invalid application ID');
    }

    $app_id = intval($_GET['app_id']);
    $user_id = $_SESSION['user_id'];

    // Check if the application belongs to the user
    $stmt = $conn->prepare("SELECT document_path FROM applications WHERE id = ? AND user_id = ?");
    if (!$stmt) {
        throw new Exception('Database query preparation failed: ' . $conn->error);
    }

    $stmt->bind_param("ii", $app_id, $user_id);
    
    if (!$stmt->execute()) {
        throw new Exception('Query execution failed: ' . $stmt->error);
    }

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Application not found or access denied');
    }

    $application = $result->fetch_assoc();
    $stmt->close();

    // Check if document exists
    if (empty($application['document_path'])) {
        throw new Exception('No document has been uploaded for this application yet.');
    }

    // Get the document path from the database
    $document_file = $application['document_path'];
    
    // Log the raw document path from database
    error_log('Document path from DB: ' . $document_file);
    
    // Construct the full path to the document
    $document_path = realpath(__DIR__ . '/../uploads/' . basename($document_file));
    $relative_path = '../uploads/' . basename($document_file);
    
    // Log the constructed paths
    error_log('Document full path: ' . $document_path);
    error_log('Relative path: ' . $relative_path);
    
    // Check if file exists
    if (!file_exists($document_path)) {
        // Log directory contents for debugging
        $upload_dir = __DIR__ . '/../uploads/';
        $files = scandir($upload_dir);
        error_log('Upload directory contents: ' . print_r($files, true));
        
        throw new Exception('Document file not found at: ' . $document_path);
    }

    // Return success with document path (relative to web root)
    $response = [
        'success' => true, 
        'document_path' => $relative_path
    ];

} catch (Exception $e) {
    // Log the error
    error_log('Error in get_document.php: ' . $e->getMessage());
    
    // Return detailed error response
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'debug' => [
            'document_path' => $document_file ?? 'Not set',
            'full_path' => $document_path ?? 'Not set',
            'relative_path' => $relative_path ?? 'Not set',
            'file_exists' => isset($document_path) ? (file_exists($document_path) ? 'Yes' : 'No') : 'Not checked',
            'upload_dir' => __DIR__ . '/../uploads/'
        ]
    ];
    
    // Log the full response for debugging
    error_log('Error response: ' . print_r($response, true));
}

// Ensure no output before this point
if (ob_get_level() > 0) {
    ob_clean();
}

// Send JSON response
echo json_encode($response);

// Close database connection if it exists
if (isset($conn) && $conn) {
    $conn->close();
}

exit;
?>