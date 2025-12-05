<?php
session_start();
require_once 'db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set content type to JSON
header('Content-Type: application/json');

// Check if supervisor is logged in
if (!isset($_SESSION['supervisor_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// Test database connection
$test_query = "SELECT 1 as test";
$test_result = $conn->query($test_query);

if (!$test_result) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed: ' . $conn->error]);
    exit();
}

// Check if we have test data
if (isset($_GET['test'])) {
    // Test data
    $test_data = [
        'application_id' => 1, // Replace with a valid application_id from your database
        'start_date' => date('Y-m-d'),
        'end_date' => date('Y-m-d', strtotime('+1 day')),
        'reason' => 'Test time-off request',
        'supervisor_id' => $supervisor_id
    ];
    
    // Try to insert test data
    $sql = "INSERT INTO time_off_requests 
            (application_id, supervisor_id, start_date, end_date, reason, status, created_at) 
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())";
    
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
        exit();
    }
    
    $bound = $stmt->bind_param('iisss', 
        $test_data['application_id'], 
        $test_data['supervisor_id'],
        $test_data['start_date'],
        $test_data['end_date'],
        $test_data['reason']
    );
    
    if ($bound === false) {
        echo json_encode(['success' => false, 'error' => 'Bind failed: ' . $stmt->error]);
        exit();
    }
    
    $executed = $stmt->execute();
    if ($executed) {
        echo json_encode([
            'success' => true,
            'message' => 'Test time-off request inserted successfully',
            'insert_id' => $stmt->insert_id
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Execute failed: ' . $stmt->error,
            'sqlstate' => $stmt->sqlstate,
            'errno' => $stmt->errno
        ]);
    }
    exit();
}

// Handle actual time-off request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        $data = $_POST; // Fallback to regular POST data
    }
    
    $required = ['application_id', 'start_date', 'end_date', 'reason'];
    $missing = array_diff($required, array_keys($data));
    
    if (!empty($missing)) {
        echo json_encode([
            'success' => false,
            'error' => 'Missing required fields: ' . implode(', ', $missing)
        ]);
        exit();
    }
    
    $application_id = intval($data['application_id']);
    $start_date = $data['start_date'];
    $end_date = $data['end_date'];
    $reason = trim($data['reason']);
    
    // Insert the time-off request
    $sql = "INSERT INTO time_off_requests 
            (application_id, supervisor_id, start_date, end_date, reason, status, created_at) 
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())";
    
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
        exit();
    }
    
    $bound = $stmt->bind_param('iisss', $application_id, $supervisor_id, $start_date, $end_date, $reason);
    if ($bound === false) {
        echo json_encode(['success' => false, 'error' => 'Bind failed: ' . $stmt->error]);
        exit();
    }
    
    $executed = $stmt->execute();
    if ($executed) {
        echo json_encode([
            'success' => true,
            'message' => 'Time-off request submitted successfully',
            'insert_id' => $stmt->insert_id
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to submit time-off request: ' . $stmt->error,
            'sqlstate' => $stmt->sqlstate,
            'errno' => $stmt->errno
        ]);
    }
    exit();
}

echo json_encode(['success' => false, 'error' => 'Invalid request']);
?>
