<?php
session_start();
header('Content-Type: application/json');
require_once '../db.php';

// Ensure supervisor is logged in
if (!isset($_SESSION['supervisor_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$supervisor_id = (int)$_SESSION['supervisor_id'];

// Read input from either application/x-www-form-urlencoded, GET, or JSON/raw
$application_id_raw = $_POST['id'] ?? $_GET['id'] ?? null;
$status_raw = $_POST['status'] ?? $_GET['status'] ?? null;
$reason = isset($_POST['reason']) ? trim($_POST['reason']) : (isset($_GET['reason']) ? trim($_GET['reason']) : null);

if ($application_id_raw === null && $status_raw === null) {
    // Fallback: try to parse raw body
    $raw = file_get_contents('php://input');
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $application_id_raw = $json['id'] ?? $application_id_raw;
            $status_raw = $json['status'] ?? $status_raw;
            $reason = isset($json['reason']) ? trim((string)$json['reason']) : $reason;
        }
    } else {
        // Try parsing as query string
        $tmp = [];
        parse_str($raw, $tmp);
        if (is_array($tmp)) {
            $application_id_raw = $tmp['id'] ?? $application_id_raw;
            $status_raw = $tmp['status'] ?? $status_raw;
            $reason = isset($tmp['reason']) ? trim((string)$tmp['reason']) : $reason;
        }
    }
}

$application_id = is_numeric($application_id_raw) ? (int)$application_id_raw : 0;
$status = strtolower(trim((string)($status_raw ?? '')));

// Map common synonyms
if ($status === 'approve') $status = 'approved';
if ($status === 'reject') $status = 'rejected';

if ($application_id <= 0 || !in_array($status, ['approved', 'rejected'], true)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid input',
        'debug' => [
            'content_type' => $_SERVER['CONTENT_TYPE'] ?? '',
            'raw_body' => isset($raw) ? $raw : null,
            'received_id' => $application_id_raw,
            'parsed_id' => $application_id,
            'received_status' => $status_raw,
            'parsed_status' => $status,
        ]
    ]);
    exit;
}

// Ensure application_approvals table exists
$createTableSql = "CREATE TABLE IF NOT EXISTS application_approvals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    action ENUM('approved','rejected') NOT NULL,
    reason TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE,
    FOREIGN KEY (supervisor_id) REFERENCES supervisors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (!$conn->query($createTableSql)) {
    echo json_encode(['success' => false, 'message' => 'Failed to initialize approvals table: ' . $conn->error]);
    exit;
}

// Fetch supervisor course to authorize action
$course = null;
$supervisorCourseStmt = $conn->prepare("SELECT course FROM supervisors WHERE id = ?");
$supervisorCourseStmt->bind_param('i', $supervisor_id);
$supervisorCourseStmt->execute();
$courseRes = $supervisorCourseStmt->get_result();
if ($row = $courseRes->fetch_assoc()) {
    $course = $row['course'];
} else {
    echo json_encode(['success' => false, 'message' => 'Supervisor not found']);
    exit;
}

// Verify that the application belongs to the supervisor's course
$checkStmt = $conn->prepare("SELECT a.id FROM applications a WHERE a.id = ? AND a.course = ?");
$checkStmt->bind_param('is', $application_id, $course);
$checkStmt->execute();
$checkRes = $checkStmt->get_result();
if ($checkRes->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Not authorized to modify this application']);
    exit;
}

$conn->begin_transaction();
try {
    // Only insert/update in application_approvals - DO NOT touch applications.status
    $insertStmt = $conn->prepare("INSERT INTO application_approvals (application_id, supervisor_id, action, reason) 
                                 VALUES (?, ?, ?, ?)
                                 ON DUPLICATE KEY UPDATE 
                                    action = VALUES(action),
                                    reason = VALUES(reason),
                                    created_at = NOW()");
    $insertStmt->bind_param('iiss', $application_id, $supervisor_id, $status, $reason);
    if (!$insertStmt->execute()) {
        throw new Exception('Failed to log approval: ' . $conn->error);
    }

    $conn->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
