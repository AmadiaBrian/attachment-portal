<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set JSON content type header
header('Content-Type: application/json');

session_start();

// Check if user is admin
if (!isset($_SESSION['admin_user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized', 'session' => $_SESSION]);
    exit;
}

try {
    // Include database connection
    require_once '../db.php';
    
    // Check database connection
    if (!$conn) {
        throw new Exception('Database connection failed: ' . ($conn->connect_error ?? 'Unknown error'));
    }
    
    // Test the connection
    if (!$conn->ping()) {
        throw new Exception('Database ping failed');
    }
    
    // Initialize stats array
    $stats = [];
    
    // Function to safely get row count
    function getRowCount($conn, $table, $where = '') {
        $query = "SELECT COUNT(*) as count FROM `$table`";
        if ($where) {
            $query .= " WHERE $where";
        }
        $result = $conn->query($query);
        if ($result === false) {
            error_log("Query failed: " . $conn->error);
            return 0;
        }
        return (int)$result->fetch_assoc()['count'];
    }

    // Check if tables exist
    $tables = [];
    $result = $conn->query("SHOW TABLES");
    if ($result) {
        while ($row = $result->fetch_array()) {
            $tables[] = $row[0];
        }
    }
    
    $stats['tables'] = $tables; // For debugging
    
    // Get application counts if table exists
    if (in_array('applications', $tables)) {
        $stats['total_applications'] = getRowCount($conn, 'applications');
        $stats['pending_applications'] = getRowCount($conn, 'applications', "status = 'pending'");
        $stats['approved_applications'] = getRowCount($conn, 'applications', "status = 'approved'");
        $stats['rejected_applications'] = getRowCount($conn, 'applications', "status = 'rejected'");
    } else {
        $stats['total_applications'] = 0;
        $stats['pending_applications'] = 0;
        $stats['approved_applications'] = 0;
        $stats['rejected_applications'] = 0;
        $stats['applications_table_exists'] = false;
    }
    
    // Get documents count if table exists
    if (in_array('general_forms', $tables)) {
        $stats['total_documents'] = getRowCount($conn, 'general_forms');
    } else {
        $stats['total_documents'] = 0;
        $stats['general_forms_table_exists'] = false;
    }
    
    // Get active period if settings table exists
    if (in_array('settings', $tables)) {
        $result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
        $stats['active_period'] = $result && $result->num_rows > 0 ? $result->fetch_assoc()['setting_value'] : 'Not set';
    } else {
        $stats['active_period'] = 'Settings table not found';
    }

    // Server info
    $stats['server_info'] = [
        'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'N/A',
        'php_version' => phpversion(),
        'mysql_version' => $conn->server_info,
        'server_time' => date('Y-m-d H:i:s'),
        'server_load' => function_exists('sys_getloadavg') ? sys_getloadavg()[0] : 'N/A',
        'memory_usage' => round(memory_get_usage() / 1024 / 1024, 2) . ' MB',
        'max_execution_time' => ini_get('max_execution_time') . 's',
        'upload_max_filesize' => ini_get('upload_max_filesize')
    ];
    
    // Add debug info
    $stats['debug'] = [
        'session_id' => session_id(),
        'session_data' => $_SESSION,
        'request_method' => $_SERVER['REQUEST_METHOD'],
        'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
        'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? ''
    ];

    // Output the stats as JSON
    echo json_encode([
        'success' => true,
        'data' => $stats,
        'debug' => [
            'session_user' => $_SESSION['admin_user'] ?? 'not_set',
            'server_time' => date('Y-m-d H:i:s')
        ]
    ]);

} catch (Exception $e) {
    // Log the error
    error_log('Error in get_portal_status.php: ' . $e->getMessage());
    
    // Return error response
    http_response_code(500);
    echo json_encode([
        'error' => 'An error occurred while fetching portal status',
        'message' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
}
?>
