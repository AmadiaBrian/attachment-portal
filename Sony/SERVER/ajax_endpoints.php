<?php
session_start();
header('Content-Type: application/json');

// Include necessary files
require_once 'db.php';
require_once 'logger.php';

// Function to send JSON response
function sendResponse($success, $data = null, $message = '', $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message
    ]);
    exit();
}

// Check if user is admin
function isAdmin() {
    return isset($_SESSION['admin_user']);
}

// Handle different AJAX actions
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_application_details':
        if (!isAdmin()) {
            sendResponse(false, null, 'Unauthorized access', 401);
        }
        
        $applicationId = intval($_GET['id'] ?? 0);
        if ($applicationId <= 0) {
            sendResponse(false, null, 'Invalid application ID');
        }
        
        $stmt = $conn->prepare("SELECT * FROM internship_applications WHERE id = ?");
        $stmt->bind_param("i", $applicationId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            sendResponse(false, null, 'Application not found');
        }
        
        $application = $result->fetch_assoc();
        sendResponse(true, $application);
        break;
        
    case 'update_application_status':
        if (!isAdmin()) {
            sendResponse(false, null, 'Unauthorized access', 401);
        }
        
        $applicationId = intval($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        
        if ($applicationId <= 0 || !in_array($status, ['pending', 'approved', 'rejected'])) {
            sendResponse(false, null, 'Invalid parameters');
        }
        
        $stmt = $conn->prepare("UPDATE internship_applications SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $applicationId);
        
        if ($stmt->execute()) {
            app_log_event('internship', 'status_updated', [
                'application_id' => $applicationId,
                'new_status' => $status,
                'admin_user' => $_SESSION['admin_user']
            ]);
            sendResponse(true, ['status' => $status], 'Status updated successfully');
        } else {
            sendResponse(false, null, 'Failed to update status');
        }
        break;
        
    case 'get_dashboard_stats':
        if (!isAdmin()) {
            sendResponse(false, null, 'Unauthorized access', 401);
        }
        
        $stats = [];
        
        // Total applications
        $result = $conn->query("SELECT COUNT(*) as total FROM internship_applications");
        $stats['total_applications'] = $result->fetch_assoc()['total'];
        
        // Pending applications
        $result = $conn->query("SELECT COUNT(*) as pending FROM internship_applications WHERE status = 'pending'");
        $stats['pending_applications'] = $result->fetch_assoc()['pending'];
        
        // Approved applications
        $result = $conn->query("SELECT COUNT(*) as approved FROM internship_applications WHERE status = 'approved'");
        $stats['approved_applications'] = $result->fetch_assoc()['approved'];
        
        // Rejected applications
        $result = $conn->query("SELECT COUNT(*) as rejected FROM internship_applications WHERE status = 'rejected'");
        $stats['rejected_applications'] = $result->fetch_assoc()['rejected'];
        
        sendResponse(true, $stats);
        break;
        
    case 'search_applications':
        if (!isAdmin()) {
            sendResponse(false, null, 'Unauthorized access', 401);
        }
        
        $searchTerm = $conn->real_escape_string($_GET['q'] ?? '');
        $status = $conn->real_escape_string($_GET['status'] ?? '');
        
        $query = "SELECT * FROM internship_applications WHERE 1=1 ";
        $params = [];
        $types = '';
        
        if (!empty($searchTerm)) {
            $query .= "AND (full_name LIKE ? OR email LIKE ? OR institution LIKE ?) ";
            $searchTerm = "%$searchTerm%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
            $types .= 'sss';
        }
        
        if (!empty($status) && in_array($status, ['pending', 'approved', 'rejected'])) {
            $query .= "AND status = ? ";
            $params[] = $status;
            $types .= 's';
        }
        
        $query .= "ORDER BY created_at DESC LIMIT 50";
        
        $stmt = $conn->prepare($query);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        $applications = [];
        
        while ($row = $result->fetch_assoc()) {
            $applications[] = $row;
        }
        
        sendResponse(true, $applications);
        break;
        
    default:
        sendResponse(false, null, 'Invalid action', 400);
}

// Close database connection
$conn->close();
?>
