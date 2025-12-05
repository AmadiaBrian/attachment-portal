<?php
require_once '../../db.php';

// Check if course ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'Invalid course ID']);
    exit;
}

$courseId = (int)$_GET['id'];

// Prepare and execute the query
$stmt = $conn->prepare("
    SELECT c.*, d.name as department_name 
    FROM courses c 
    LEFT JOIN departments d ON c.department_id = d.id 
    WHERE c.id = ?
");
$stmt->bind_param('i', $courseId);
$stmt->execute();
$result = $stmt->get_result();

if ($course = $result->fetch_assoc()) {
    // Return course data as JSON
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'course' => [
            'id' => $course['id'],
            'name' => $course['name'],
            'code' => $course['code'],
            'department_id' => $course['department_id'],
            'department_name' => $course['department_name'],
            'description' => $course['description']
        ]
    ]);
} else {
    header('HTTP/1.1 404 Not Found');
    echo json_encode(['error' => 'Course not found']);
}

$stmt->close();
$conn->close();
?>
