<?php
// Start output buffering to catch any unwanted output
while (ob_get_level()) ob_end_clean();
ob_start();

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// Function to send JSON response and exit
function send_json_response($data, $status_code = 200) {
    // Clear any previous output
    while (ob_get_level() > 1) {
        ob_end_clean();
    }
    
    // Set the content type and status code
    header('Content-Type: application/json');
    http_response_code($status_code);
    
    // Encode the response
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    
    if ($json === false) {
        // If json_encode fails, send an error
        $error = [
            'success' => false,
            'message' => 'Failed to encode JSON response',
            'error' => json_last_error_msg()
        ];
        $json = json_encode($error);
        http_response_code(500);
    }
    
    // Send the response and exit
    echo $json;
    
    // Clean up and exit
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    exit();
}

// Start session after output buffering
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if required files exist and include them
$required_files = [
    '../../logger.php',
    '../../db.php'
];

foreach ($required_files as $file) {
    if (!file_exists($file)) {
        send_json_response([
            'success' => false, 
            'message' => 'Server configuration error',
            'error' => "Required file not found: $file"
        ], 500);
    }
    require_once $file;
}

// Check if user is logged in and is an admin
if (!isset($_SESSION['admin_user'])) {
    $error = ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'];
    if (function_exists('app_log_event')) {
        app_log_event('admin', 'unauthorized_access', $error, 'WARN');
    }
    send_json_response([
        'success' => false, 
        'message' => 'Unauthorized access',
        'error' => $error
    ], 401);
}

// Check if it's a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response([
        'success' => false, 
        'message' => 'Method not allowed'
    ], 405);
}

// Get and validate input data
$dept_id = isset($_POST['dept_id']) ? (int)$_POST['dept_id'] : 0;
$name = isset($_POST['dept_name']) ? trim($conn->real_escape_string($_POST['dept_name'])) : '';
$description = isset($_POST['dept_description']) ? trim($conn->real_escape_string($_POST['dept_description'])) : '';

// Validate required fields
if (empty($name) || $dept_id <= 0) {
    $error = [
        'dept_id' => $dept_id,
        'name_empty' => empty($name),
        'dept_id_invalid' => $dept_id <= 0
    ];
    send_json_response([
        'success' => false, 
        'message' => 'Department name is required and department ID must be valid',
        'error' => $error
    ], 400);
}

try {
    // Begin transaction
    if (!isset($conn)) {
        throw new Exception('Database connection is not established');
    }
    
    if (!$conn->ping()) {
        throw new Exception('Database connection is not active');
    }
    
    $conn->begin_transaction();
    
    // Check if department exists
    $check_sql = "SELECT id, name, description FROM departments WHERE id = ?";
    $check_stmt = $conn->prepare($check_sql);
    if (!$check_stmt) {
        throw new Exception('Database prepare failed: ' . ($conn->error ?? 'Unknown error'));
    }
    
    if (!$check_stmt->bind_param("i", $dept_id)) {
        throw new Exception('Failed to bind parameters: ' . $check_stmt->error);
    }
    
    if (!$check_stmt->execute()) {
        throw new Exception('Department check failed: ' . $check_stmt->error);
    }
    
    $check_result = $check_stmt->get_result();
    if ($check_result === false) {
        throw new Exception('Failed to get result set: ' . $check_stmt->error);
    }
    
    if ($check_result->num_rows === 0) {
        throw new Exception('Department not found with ID: ' . $dept_id);
    }
    
    $existing_dept = $check_result->fetch_assoc();
    $check_stmt->close();
    
    // Check if there are actual changes
    if ($existing_dept['name'] === $name && $existing_dept['description'] === $description) {
        send_json_response([
            'success' => true,
            'message' => 'No changes detected',
            'department' => [
                'id' => $dept_id,
                'name' => $name,
                'description' => $description
            ]
        ]);
    }
    
    // Update department
    $sql = "UPDATE departments SET name = ?, description = ?, updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . ($conn->error ?? 'Unknown error'));
    }
    
    if (!$stmt->bind_param("ssi", $name, $description, $dept_id)) {
        throw new Exception('Failed to bind parameters: ' . $stmt->error);
    }
    
    if (!$stmt->execute()) {
        throw new Exception('Execute failed: ' . $stmt->error);
    }
    
    if ($stmt->affected_rows === 0) {
        // Check if the data is the same
        $check_same = "SELECT id FROM departments WHERE id = ? AND name = ? AND (description = ? OR (description IS NULL AND ? = ''))";
        $check_stmt = $conn->prepare($check_same);
        $check_stmt->bind_param("isss", $dept_id, $name, $description, $description);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        $check_stmt->close();
        
        if ($result->num_rows > 0) {
            // Data is the same, no update needed
            $message = 'No changes detected. The department information is already up to date.';
            $success = true;
        } else {
            throw new Exception('No changes made. Please check if the department exists and you have made changes.');
        }
    } else {
        $message = 'Department updated successfully';
        $success = true;
    }
    
    // Log the update
    if (function_exists('app_log_event')) {
        try {
            app_log_event('admin', 'department_updated', [
                'admin_user' => $_SESSION['admin_user'] ?? 'unknown',
                'department_id' => $dept_id,
                'department_name' => $name,
                'old_name' => $existing_dept['name'] ?? null,
                'old_description' => $existing_dept['description'] ?? null,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'INFO');
        } catch (Exception $log_error) {
            // Don't fail the request if logging fails
            error_log('Failed to log department update: ' . $log_error->getMessage());
        }
    }
    
    // Commit transaction
    $conn->commit();
    
    // Return success response
    send_json_response([
        'success' => true,
        'message' => 'Department updated successfully',
        'department' => [
            'id' => $dept_id,
            'name' => $name,
            'description' => $description
        ]
    ]);
} catch (Exception $e) {
    // Rollback transaction on error
    if (isset($conn) && $conn) {
        $conn->rollback();
    }
    
    // Log the error
    $error_details = [
        'admin_user' => $_SESSION['admin_user'] ?? 'unknown',
        'department_id' => $dept_id,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ];
    
    if (function_exists('app_log_event')) {
        app_log_event('admin', 'department_update_failed', $error_details, 'ERROR');
    } else {
        error_log('Department update failed: ' . print_r($error_details, true));
    }
    
    // Return error response
    send_json_response([
        'success' => false, 
        'message' => 'Failed to update department: ' . $e->getMessage(),
        'error' => $error_details
    ], 500);
}

// Close statements and connection
if (isset($stmt) && $stmt) {
    $stmt->close();
}
if (isset($check_stmt) && $check_stmt) {
    $check_stmt->close();
}
if (isset($conn) && $conn) {
    $conn->close();
}

// Ensure no output after this point
exit();
?>;
}
?>
