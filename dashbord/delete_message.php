<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
session_regenerate_id(true);

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Include logger from the root directory
require_once __DIR__ . '/../logger.php';
app_log_request_start('delete_message.php');

// Check authentication
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Include database connection from the root directory
require_once __DIR__ . '/../db.php';

$user_id = $_SESSION['user'];
$response = ['success' => false, 'message' => 'Invalid request'];
$debug_info = [];

// Debug: log what we received
$method = $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN';
$ct = $_SERVER['CONTENT_TYPE'] ?? 'NONE';
$raw = file_get_contents('php://input');
$post = $_POST;
$get = $_GET;

app_log_event('messages', 'debug_request', [
    'method' => $method,
    'content_type' => $ct,
    'raw_input' => $raw,
    'post' => $post,
    'get' => $get,
    'user_id' => $user_id
]);

// Try to get message_id from various sources
$message_id = null;

// 1. Try POST first
if (isset($_POST['message_id'])) {
    $message_id = $_POST['message_id'];
}

// 2. Try raw input as form data
if (!$message_id && $raw) {
    parse_str($raw, $parsed);
    if (isset($parsed['message_id'])) {
        $message_id = $parsed['message_id'];
    }
}

// 3. Try raw input as JSON
if (!$message_id && $raw && stripos($ct, 'json') !== false) {
    $json = json_decode($raw, true);
    if (is_array($json) && isset($json['message_id'])) {
        $message_id = $json['message_id'];
    }
}

// 4. Try GET as last resort
if (!$message_id && isset($_GET['message_id'])) {
    $message_id = $_GET['message_id'];
}

if ($message_id !== null) {
    $message_id = intval($message_id);
    app_log_event('messages', 'delete_attempt', ['message_id' => $message_id, 'method' => $method]);
    
    if ($message_id > 0) {
        try {
            $stmt = $conn->prepare("DELETE FROM messages WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $message_id, $user_id);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $response = [
                        'success' => true, 
                        'message' => 'The message has been successfully deleted.',
                        'redirect' => 'messages.php'
                    ];
                    app_log_event('messages', 'delete_success', ['message_id' => $message_id]);
                } else {
                    $response = [
                        'success' => false, 
                        'message' => 'Message not found or already deleted'
                    ];
                    app_log_event('messages', 'delete_not_found', ['message_id' => $message_id], 'WARN');
                }
            } else {
                $response = [
                    'success' => false, 
                    'message' => 'Failed to delete message'
                ];
                app_log_event('messages', 'delete_failed', ['message_id' => $message_id, 'error' => $stmt->error ?? null], 'ERROR');
            }
            $stmt->close();
        } catch (Exception $e) {
            app_log_exception($e, 'messages', 'delete_exception', ['message_id' => $message_id]);
            $response = [
                'success' => false, 
                'message' => 'System error occurred: ' . $e->getMessage(),
                'debug' => [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]
            ];
        }
    } else {
        $response = [
            'success' => false, 
            'message' => 'Invalid message ID'
        ];
        app_log_event('messages', 'delete_invalid_id', ['message_id' => $message_id], 'WARN');
    }
} else {
    app_log_event('messages', 'delete_missing_payload', ['method' => $method, 'content_type' => $ct], 'WARN');
    $response = [
        'success' => false, 
        'message' => 'No message ID provided'
    ];
}

$conn->close();

// Return JSON response
header('Content-Type: application/json');
echo json_encode($response);
?>