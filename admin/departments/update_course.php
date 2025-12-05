<?php
require_once '../db.php';
session_start();

// Check if user is logged in as admin
if (!isset($_SESSION['admin_user'])) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['error' => 'Unauthorized access']);
    exit;
}

// Check if it's a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 405 Method Not Allowed');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Get and validate input
$courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
$name = trim($_POST['course_name'] ?? '');
$code = trim($_POST['course_code'] ?? '');
$deptId = isset($_POST['department_id']) ? (int)$_POST['department_id'] : 0;
$description = trim($_POST['course_description'] ?? '');

// Basic validation
if (empty($name) || $deptId <= 0) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'Course name and department are required']);
    exit;
}

try {
    // Prepare the update query
    $stmt = $conn->prepare("UPDATE courses SET name = ?, code = ?, department_id = ?, description = ? WHERE id = ?");
    $stmt->bind_param('ssisi', $name, $code, $deptId, $description, $courseId);
    
    // Execute the query
    if ($stmt->execute()) {
        // Log the action
        app_log_event('courses', 'update', [
            'course_id' => $courseId,
            'admin_id' => $_SESSION['admin_user'],
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
        
        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Course updated successfully',
            'redirect' => 'index.php'
        ]);
    } else {
        throw new Exception('Failed to update course');
    }
    
    $stmt->close();
} catch (Exception $e) {
    // Log the error
    error_log('Error updating course: ' . $e->getMessage());
    
    // Return error response
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode([
        'error' => 'Failed to update course: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
