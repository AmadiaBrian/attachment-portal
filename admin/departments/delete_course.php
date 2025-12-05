<?php
session_start();
require_once '../../db.php';
header('Content-Type: application/json');

// Check if user is logged in and is an admin
if (!isset($_SESSION['admin_user'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Check if course_id is provided
if (!isset($_POST['course_id']) || !is_numeric($_POST['course_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid course ID']);
    exit();
}

$course_id = (int)$_POST['course_id'];

try {
    // Start transaction
    $conn->begin_transaction();

    // First, delete any related records (e.g., from junction tables)
    // Example: $conn->query("DELETE FROM course_students WHERE course_id = $course_id");
    
    // Then delete the course
    $stmt = $conn->prepare("DELETE FROM courses WHERE id = ?");
    $stmt->bind_param("i", $course_id);
    $result = $stmt->execute();
    
    if ($result && $stmt->affected_rows > 0) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Course deleted successfully']);
    } else {
        throw new Exception('No course found with that ID or already deleted');
    }
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Failed to delete course: ' . $e->getMessage()
    ]);
}

$stmt->close();
$conn->close();
?>
