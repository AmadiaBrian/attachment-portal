<?php
session_start();
require_once 'db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set JSON header
header('Content-Type: application/json');

// Initialize response
$response = [
    'success' => false,
    'message' => '',
    'error' => ''
];

try {
    // Check if user is logged in as supervisor
    if (!isset($_SESSION['supervisor_id'])) {
        throw new Exception('Unauthorized: Please log in as a supervisor');
    }

    $supervisor_id = intval($_SESSION['supervisor_id']);
    
    // Handle different actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Handle new time-off request
        if (isset($_POST['action']) && $_POST['action'] === 'submit_time_off') {
            // Validate required fields
            $required = ['application_id', 'start_date', 'end_date', 'reason'];
            foreach ($required as $field) {
                if (empty($_POST[$field])) {
                    throw new Exception("Missing required field: $field");
                }
            }

            $application_id = intval($_POST['application_id']);
            $start_date = $_POST['start_date'];
            $end_date = $_POST['end_date'];
            $reason = trim($_POST['reason']);

            // Validate dates
            if (!strtotime($start_date) || !strtotime($end_date)) {
                throw new Exception('Invalid date format');
            }
            if (strtotime($end_date) < strtotime($start_date)) {
                throw new Exception('End date cannot be before start date');
            }

            // Insert into database
            $stmt = $conn->prepare("INSERT INTO time_off_requests 
                (application_id, supervisor_id, start_date, end_date, reason, status) 
                VALUES (?, ?, ?, ?, ?, 'pending')");
                
            $stmt->bind_param('iisss', 
                $application_id, 
                $supervisor_id, 
                $start_date, 
                $end_date, 
                $reason
            );

            if ($stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'Time-off request submitted successfully';
                $response['request_id'] = $stmt->insert_id;
            } else {
                throw new Exception('Failed to submit time-off request: ' . $stmt->error);
            }
        } else {
            throw new Exception('Invalid action');
        }
    } else {
        throw new Exception('Invalid request method');
    }
} catch (Exception $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
}

echo json_encode($response);
?>
