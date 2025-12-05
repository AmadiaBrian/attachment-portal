<?php
session_start();
include '../db.php';
// Handle document upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_document'])) {
    $title = trim($_POST['new_title']);
    
    if (isset($_FILES['new_file']) && $_FILES['new_file']['error'] === 0) {
        $newFile = uniqid() . "_" . basename($_FILES['new_file']['name']);
        $target = "../uploads/" . $newFile;

        if (move_uploaded_file($_FILES['new_file']['tmp_name'], $target)) {
            $stmt = $conn->prepare("INSERT INTO general_forms (title, file_path) VALUES (?, ?)");
            $stmt->bind_param("ss", $title, $newFile);
            if ($stmt->execute()) {
                $success_message = "Document added successfully!";
            } else {
                $error_message = "Error saving document to database: " . $conn->error;
            }
        } else {
            $error_message = "Error uploading file. Please try again.";
        }
    } else {
        $error_message = "Please select a valid PDF file to upload.";
    }
}
// Handle active period update
if (isset($_POST['update_period']) && isset($_POST['active_period'])) {
    $new_period = trim($_POST['active_period']);
    
    // Update in database
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) 
                           VALUES ('active_attachment_period', ?) 
                           ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("ss", $new_period, $new_period);
    
    if ($stmt->execute()) {
        $active_period = $new_period;
        $success_message = "Active period updated successfully!";
    } else {
        $error_message = "Failed to update active period: " . $conn->error;
    }
}

// Get current active period
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
$active_period = ($period_result && $period_result->num_rows > 0) 
    ? $period_result->fetch_assoc()['setting_value'] 
    : 'Not set';

// Include logging functionality

// Ensure app_log_event function exists
if (!function_exists('app_log_event')) {
    function app_log_event($category, $action, $details = [], $level = 'INFO') {
        // Simple fallback logging
        error_log(sprintf(
            "[%s] [%s] %s: %s %s",
            date('Y-m-d H:i:s'),
            $level,
            $category,
            $action,
            json_encode($details)
        ));
    }
}

if (!isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'unauthorized_dashboard_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ], 'WARN');
    header("Location: ../admin");
    exit();
}



// Auto logout after 30 mins inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    app_log_event('admin', 'session_timeout', [
        'admin_user' => $_SESSION['admin_user'],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    session_unset();
    session_destroy();
    header("Location: ../admin_login.php?timeout=1");
    exit();
}

$_SESSION['last_activity'] = time();


// Fetch active period
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active attachment period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// Fetch applications only from active period
$sql = "SELECT applications.*, users.name, users.email, users.institution, users.passport, applications.phone_number
        FROM applications 
        JOIN users ON applications.user_id = users.id
        WHERE applications.application_period = ?
        ORDER BY applications.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("s", $active_period);
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Query failed: " . $conn->error);
}

// Calculate application statistics
$totalApplications = $result ? $result->num_rows : 0;
$pendingApplications = 0;
$approvedApplications = 0;
$rejectedApplications = 0;

if ($result && $result->num_rows > 0) {
    // Reset result pointer to beginning
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        switch ($row['status']) {
            case 'pending':
                $pendingApplications++;
                break;
            case 'approved':
                $approvedApplications++;
                break;
            case 'rejected':
                $rejectedApplications++;
                break;
        }
    }
    // Reset result pointer again for later use
    $result->data_seek(0);
}

// Fetch latest supervisor approval per application (for all apps in active period)
$latestSupervisorApprovals = [];
$approvalsSql = "
    SELECT aa.application_id, aa.action, aa.reason, aa.created_at, s.name AS supervisor_name
    FROM application_approvals aa
    JOIN (
        SELECT application_id, MAX(created_at) AS max_created
        FROM application_approvals
        GROUP BY application_id
    ) latest ON aa.application_id = latest.application_id AND aa.created_at = latest.max_created
    JOIN applications a ON a.id = aa.application_id
    LEFT JOIN supervisors s ON s.id = aa.supervisor_id
    WHERE a.application_period = ?
";
if ($stmtAp = $conn->prepare($approvalsSql)) {
    $stmtAp->bind_param('s', $active_period);
    if ($stmtAp->execute()) {
        $resAp = $stmtAp->get_result();
        while ($ap = $resAp->fetch_assoc()) {
            $aid = (int)$ap['application_id'];
            $latestSupervisorApprovals[$aid] = $ap;
        }
    }
    $stmtAp->close();
}

// Get current portal status
$current_status = 'unknown';
$stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'portal_status' LIMIT 1");
$stmt->execute();
$stmt->bind_result($current_status);
$stmt->fetch();
$stmt->close();

// Update reporting date if form is submitted
if (isset($_POST['update_reporting_date'])) {
    $reporting_date = $_POST['reporting_date'];
    
    // Update in database
    $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'reporting_date'");
    $stmt->bind_param("s", $reporting_date);
    $stmt->execute();
    $stmt->close();
    
    // Check if it's an AJAX request
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        // Return JSON response for AJAX
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'reporting_date' => $reporting_date,
            'formatted_date' => date('F j, Y', strtotime($reporting_date))
        ]);
        exit();
    }
    
    // For non-AJAX requests, redirect back
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Update active period if form is submitted
if (isset($_POST['update_period'])) {
    $new_period = trim($_POST['active_period']);
    
    // Update in database
    $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'active_period'");
    $stmt->bind_param("s", $new_period);
    $stmt->execute();
    $stmt->close();
    
    // Update current period for display
    $active_period = $new_period;
    
    // Log the period change
    app_log_event('admin', 'active_period_updated', [
        'admin_user' => $_SESSION['admin_user'],
        'new_period' => $new_period,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
    
    // Check if it's an AJAX request
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        // Return JSON response for AJAX
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'period' => $new_period]);
        exit();
    }
    
    // For non-AJAX requests, redirect back
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Update portal status if form is submitted
if (isset($_POST['toggle_portal'])) {
    // Start output buffering to catch any potential output
    while (ob_get_level()) ob_end_clean();
    
    // Set content type to JSON
    header('Content-Type: application/json');
    
    try {
        $new_status = $_POST['portal_status'];
        
        // Validate status
        if (!in_array($new_status, ['open', 'closed'])) {
            throw new Exception('Invalid portal status');
        }
        
        // Update in database
        $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'portal_status'");
        $stmt->bind_param("s", $new_status);
        $result = $stmt->execute();
        $stmt->close();
        
        if (!$result) {
            throw new Exception('Failed to update portal status in database');
        }
        
        // Update current status for display
        $current_status = $new_status;
        
        // Log the portal status change
        app_log_event('admin', 'portal_status_changed', [
            'admin_user' => $_SESSION['admin_user'],
            'new_status' => $new_status,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        
        // Return success response
        echo json_encode([
            'success' => true, 
            'status' => $new_status,
            'message' => 'Portal status updated successfully'
        ]);
        exit();
        
    } catch (Exception $e) {
        // Log the error
        error_log('Portal status update error: ' . $e->getMessage());
        
        // Return error response
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to update portal status: ' . $e->getMessage()
        ]);
        exit();
    }
}

// Get current reporting date
$reporting_date = 'Not set';
$stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
if ($stmt) {
    $stmt->execute();
    $stmt->bind_result($reporting_date);
    $stmt->fetch();
    $stmt->close();
}

// Handle document deletion
if (isset($_GET['delete_doc'])) {
    $doc_id = intval($_GET['delete_doc']);
    
    // Get file path before deleting
    $stmt = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
    $stmt->bind_param("i", $doc_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $doc = $result->fetch_assoc();
    
    if ($doc) {
        // Delete file if exists
        $file_path = "../uploads/" . $doc['file_path'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM general_forms WHERE id = ?");
        $stmt->bind_param("i", $doc_id);
        $stmt->execute();
        
        echo "<script>alert('Document deleted successfully'); window.location.href='admin_dashboard.php';</script>";
        exit();
    }
}

// Handle document update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_document'])) {
    $doc_id = intval($_POST['doc_id']);
    $title = trim($_POST['edit_title']);
    
    if (!empty($_FILES['edit_file']['name'])) {
        // Handle file upload
        $newFile = uniqid() . "_" . basename($_FILES['edit_file']['name']);
        $target = "../uploads/" . $newFile;
        
        if (move_uploaded_file($_FILES['edit_file']['tmp_name'], $target)) {
            // Get old file path to delete it
            $stmt = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
            $stmt->bind_param("i", $doc_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $old_doc = $result->fetch_assoc();
            
            if ($old_doc && file_exists("../uploads/" . $old_doc['file_path'])) {
                unlink("../uploads/" . $old_doc['file_path']);
            }
            
            // Update with new file
            $stmt = $conn->prepare("UPDATE general_forms SET title = ?, file_path = ? WHERE id = ?");
            $stmt->bind_param("ssi", $title, $newFile, $doc_id);
        } else {
            echo "<script>alert('Error uploading file');</script>";
        }
    } else {
        // Only update title
        $stmt = $conn->prepare("UPDATE general_forms SET title = ? WHERE id = ?");
        $stmt->bind_param("si", $title, $doc_id);
    }
    
    if ($stmt->execute()) {
        echo "<script>alert('Document updated successfully'); window.location.href='../admin';</script>";
    } else {
        echo "<script>alert('Error updating document: " . $conn->error . "');</script>";
    }
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Admin Dashboard - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <style>
        body {
            background: linear-gradient(135deg, #1e3c72, #4ea1ff);
            min-height: 100vh;
            color: #222831;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 2rem 1rem;
        }
        
        .container-fluid {
            background: #ffffffdd;
            border-radius: 1rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            padding: 2rem 2.5rem;
            max-width: 100%;
            margin: 0 auto;
            height: 100%;
        }
        
        .logo-img {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .logo-img img {
            max-width: 120px;
            height: auto;
            filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
        }
        
        /* Enhanced Admin Navigation Styling */
        .admin-nav-card {
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .admin-nav-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
        }
        
        /* Base button styles with colored borders */
        .admin-nav-btn {
            transition: all 0.3s ease !important;
            border-radius: 8px !important;
            border: 1px solid !important;
            padding: 12px 8px !important;
            background-color: #f8f9fa !important;
            color: #212529 !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05) !important;
            transform: translateY(0) !important;
        }
        
        /* Border colors for each button type */
        .admin-nav-btn.btn-outline-primary {
            border-color: #b8d4ff !important;
        }
        
        .admin-nav-btn.btn-outline-success {
            border-color: #b8dfc7 !important;
        }
        
        .admin-nav-btn.btn-outline-warning {
            border-color: #ffe8a1 !important;
        }
        
        .admin-nav-btn.btn-outline-danger {
            border-color: #f5b7b1 !important;
        }
        
        .admin-nav-btn.btn-outline-info {
            border-color: #9eeaf9 !important;
        }
        
        .admin-nav-btn.btn-outline-secondary {
            border-color: #ced4da !important;
        }
        
        /* Base hover effects for all buttons */
        .admin-nav-btn:hover {
            transform: translateY(-2px) !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
        }
        
        /* Primary Button Hover */
        .admin-nav-btn.btn-outline-primary:hover {
            background-color: #0d6efd !important;
            color: white !important;
            border-color: #0d6efd !important;
        }
        
        /* Success Button Hover */
        .admin-nav-btn.btn-outline-success:hover {
            background-color: #198754 !important;
            color: white !important;
            border-color: #198754 !important;
        }
        
        /* Warning Button Hover */
        .admin-nav-btn.btn-outline-warning:hover {
            background-color: #ffc107 !important;
            color: #212529 !important;
            border-color: #ffc107 !important;
        }
        
        /* Danger Button Hover */
        .admin-nav-btn.btn-outline-danger:hover {
            background-color: #dc3545 !important;
            color: white !important;
            border-color: #dc3545 !important;
        }
        
        /* Info Button Hover */
        .admin-nav-btn.btn-outline-info:hover {
            background-color: #0dcaf0 !important;
            color: #212529 !important;
            border-color: #0dcaf0 !important;
        }
        
        /* Purple Button Hover */
        .admin-nav-btn.btn-outline-purple {
            border-color: #b8a1ff !important;
        }
        
        .admin-nav-btn.btn-outline-purple:hover {
            background-color: #6f42c1 !important;
            color: white !important;
            border-color: #6f42c1 !important;
        }
        
        /* Secondary Button Hover */
        .admin-nav-btn.btn-outline-secondary:hover {
            background-color: #6c757d !important;
            color: white !important;
            border-color: #6c757d !important;
        }
        
        .admin-nav-btn i {
            transition: all 0.3s ease;
            margin-bottom: 6px !important;
        }
        
        .admin-nav-btn:hover i {
            transform: scale(1.1);
        }
        
        .admin-nav-card {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        
        .admin-nav-card .card-header {
            border-bottom: none;
            font-weight: 600;
        }
        
        .admin-nav-card .card-body {
            padding: 1.5rem;
        }
        
        .stats-card {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .stats-card:hover {
            background: linear-gradient(135deg, #e9ecef 0%, #dee2e6 100%);
            transform: translateY(-2px);
        }
        
        .stats-number {
            font-weight: 700;
            font-size: 1.5rem;
            margin-bottom: 0.25rem;
        }
        
        .stats-label {
            font-size: 0.8rem;
            color: #6c757d;
            font-weight: 500;
        }
        
        /* Breadcrumb styling */
        .breadcrumb {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 8px;
            padding: 12px 20px;
            margin: 0;
            border: 1px solid #dee2e6;
        }
        
        .breadcrumb-item a {
            color: #007bff;
            text-decoration: none;
            transition: color 0.3s ease;
        }
        
        .breadcrumb-item a:hover {
            color: #0056b3;
            text-decoration: underline;
        }
        
        .breadcrumb-item.active {
            color: #6c757d;
            font-weight: 600;
        }
        
        /* Page header styling */
        .page-header {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .page-title {
            color: #2c3e50;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .page-subtitle {
            color: #6c757d;
            font-size: 1rem;
        }
        
        /* Button enhancements */
        .btn-enhanced {
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .btn-enhanced:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        /* Enhanced table styling */
        .enhanced-table {
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .enhanced-table thead th {
            background: linear-gradient(135deg, #343a40, #495057);
            color: white;
            border: none;
            padding: 15px 12px;
            font-weight: 600;
        }
        
        .enhanced-table tbody tr {
            transition: all 0.2s ease;
        }
        
        .enhanced-table tbody tr:hover {
            background-color: #f8f9fa;
            transform: scale(1.01);
        }
        
        /* Status badges with better styling */
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .status-approved {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .status-rejected {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }
        
        /* Responsive design improvements */
        @media (max-width: 768px) {
            .admin-nav-btn {
                margin-bottom: 12px;
                padding: 10px 6px !important;
                font-size: 0.9rem;
            }
            
            .stats-card {
                margin-bottom: 10px;
            }
        }
        
        /* Scrollable Table Styling */
        .table-header-fixed {
            position: sticky;
            top: 0;
            z-index: 10;
            background: #343a40;
            border-bottom: 2px solid #dee2e6;
            width: 100%;
            table-layout: fixed;
        }
        
        .table-header-fixed table {
            margin-bottom: 0;
            width: 100%;
            table-layout: fixed;
        }
        
        .table-header-fixed thead {
            display: table;
            width: 100%;
            table-layout: fixed;
            background: #343a40;
        }
        
        .table-header-fixed thead th {
            background: linear-gradient(135deg, #343a40, #495057);
            color: white;
            border: none;
            padding: 15px 12px;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 11;
        }
        
        .table-body-scrollable {
            max-height: 500px;
            overflow-y: auto;
            overflow-x: hidden;
            border: 1px solid #dee2e6;
            border-top: none;
            display: block;
            width: 100%;
        }
        
        .table-body-scrollable table {
            width: 100%;
            table-layout: fixed;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .table-body-scrollable tbody {
            display: block;
            width: 100%;
        }
        
        .table-body-scrollable table {
            margin-bottom: 0;
        }
        
        .table-body-scrollable tbody tr {
            transition: all 0.2s ease;
            display: table;
            width: 100%;
            table-layout: fixed;
        }
        
        .table-body-scrollable tbody tr:hover {
            background-color: #f8f9fa;
            transform: scale(1.01);
        }
        
        .table-body-scrollable tbody td {
            padding: 12px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }
        
        /* Action buttons styling */
        .action-buttons {
            min-width: 160px;
            max-width: 200px;
            white-space: nowrap;
            padding: 4px !important;
        }
        
        .action-buttons .btn {
            margin: 2px 0;
            text-align: center;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            width: 100%;
            padding: 0.25rem 0.5rem;
            font-size: 0.85rem;
        }
        
        @media (max-width: 1200px) {
            .action-buttons .btn {
                padding: 0.25rem 0.5rem;
                font-size: 0.75rem;
            }
        }
        
        /* Ensure column widths are consistent between header and body */
        .table-header-fixed th,
        .table-body-scrollable td {
            min-width: 120px;
            max-width: 200px;
            word-wrap: break-word;
        }
        
        /* Specific column widths for better layout */
        
        .table-header-fixed th:nth-child(1), /* Row Number */
        .table-body-scrollable td:nth-child(1) {
            min-width: 80px;
            max-width: 100px;
            text-align: center;
        }
        
        .table-header-fixed th:nth-child(2), /* Applicant */
        .table-body-scrollable td:nth-child(2) {
            min-width: 150px;
            max-width: 200px;
        }
        
        .table-header-fixed th:nth-child(3), /* Email */
        .table-body-scrollable td:nth-child(3) {
            min-width: 200px;
            max-width: 250px;
        }
        
        .table-header-fixed th:nth-child(4), /* Phone */
        .table-body-scrollable td:nth-child(4) {
            min-width: 120px;
            max-width: 150px;
        }
        
        .table-header-fixed th:nth-child(5), /* Institution */
        .table-body-scrollable td:nth-child(5) {
            min-width: 150px;
            max-width: 200px;
        }
        
        .table-header-fixed th:nth-child(6), /* Course */
        .table-body-scrollable td:nth-child(6) {
            min-width: 120px;
            max-width: 150px;
        }
        
        .table-header-fixed th:nth-child(7), /* Department */
        .table-body-scrollable td:nth-child(7) {
            min-width: 120px;
            max-width: 150px;
        }
        
        .table-header-fixed th:nth-child(8), /* Period */
        .table-body-scrollable td:nth-child(8) {
            min-width: 150px;
            max-width: 200px;
        }
        
        .table-header-fixed th:nth-child(9), /* Passport */
        .table-body-scrollable td:nth-child(9) {
            min-width: 100px;
            max-width: 100px;
            text-align: center;
        }
        
        .table-header-fixed th:nth-child(10), /* Document */
        .table-body-scrollable td:nth-child(10) {
            min-width: 120px;
            max-width: 150px;
            text-align: center;
        }
        
        .table-header-fixed th:nth-child(11), /* Supervisor Approval */
        .table-body-scrollable td:nth-child(11) {
            min-width: 150px;
            max-width: 200px;
        }
        
        .table-header-fixed th:nth-child(12), /* Status */
        .table-body-scrollable td:nth-child(12) {
            min-width: 100px;
            max-width: 120px;
            text-align: center;
        }
        
        .table-header-fixed th:nth-child(13) { /* Action header */
            width: 180px;
            min-width: 180px;
            max-width: 180px;
            text-align: center;
            padding: 12px 4px !important;
        }
        
        .table-body-scrollable td:nth-child(13) { /* Action cells */
            width: 180px;
            min-width: 180px;
            max-width: 180px;
            text-align: center;
            padding: 4px !important;
            overflow: visible;
        }
        
        /* Table Info Bar Styling */
        .table-info-bar {
            background: #f8f9fa;
            border-top: 1px solid #dee2e6;
        }
        
        .table-info-bar .text-muted {
            font-size: 0.85rem;
        }
        
        /* Custom scrollbar for the table body */
        .table-body-scrollable::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        .table-body-scrollable::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        .table-body-scrollable::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        .table-body-scrollable::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
        
        /* Responsive adjustments for scrollable table */
        @media (max-width: 1200px) {
            .table-body-scrollable {
                max-height: 400px;
            }
        }
        
        @media (max-width: 768px) {
            .table-body-scrollable {
                max-height: 350px;
            }
            
            .table-header-fixed th,
            .table-body-scrollable td {
                min-width: 100px;
                max-width: 150px;
                font-size: 0.85rem;
                padding: 8px 6px;
            }
        }
        
        /* Portal status container styling */
        .portal-status-container {
            position: fixed;
            top: 20px;
            right: 20px;
            background: rgba(0, 0, 0, 0.7);
            padding: 15px;
            border-radius: 8px;
            color: white;
            z-index: 1000;
            max-width: 300px;
            transition: all 0.3s ease;
        }
        
        .reporting-date-container {
            position: fixed;
            top: 20px;
            left: 20px;
            background: rgba(0, 0, 0, 0.7);
            padding: 15px;
            border-radius: 8px;
            color: white;
            z-index: 1000;
            max-width: 300px;
            transition: all 0.3s ease;
        }
        
        .reporting-date-container:hover {
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
            transform: translateY(-2px);
        }
        
        .portal-status-container:hover {
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
            transform: translateY(-2px);
        }
        
        /* Reporting date form styling */
        .rp-date-form {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background: rgba(30, 60, 114, 0.9);
            border-radius: 8px;
            padding: 12px;
            border: 1px solid goldenrod;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(5px);
            transition: all 0.3s ease;
        }

        .rp-date-form:hover {
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
        }
        
        /* Custom button styling */
        .btn-custom {
            background-color: #0057a4;
            color: #fff;
            transition: all 0.3s ease;
        }

        .btn-custom:hover {
            background-color: #004080;
        }
        
        /* Table styling */
        .custom-table th {
            background-color: #003366;
            color: #fff;
            text-align: center;
        }

        .custom-table td {
            vertical-align: middle;
        }
        
        /* Responsive improvements */
        @media (max-width: 768px) {
            .portal-status-container,
            .reporting-date-container,
            .rp-date-form {
                top: 10px;
                padding: 8px;
                max-width: calc(100% - 20px);
            }
            
            .portal-form {
                flex-direction: column;
                gap: 8px;
            }
            
            .portal-form .label {
                margin-right: 0;
                font-size: 14px;
            }
            
            .portal-form .input,
            .portal-form .btnn {
                width: 100%;
                height: 32px;
            }
        }
    </style>
</head>
<body>

<div class="container-fluid">
    <!-- Breadcrumb Navigation -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item active" aria-current="page"><i class="fas fa-tachometer-alt me-1"></i>Admin Dashboard</li>
        </ol>
    </nav>

    <div class="logo-img">
        <img src="../sony logo.png" alt="Logo">
    </div>
    
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="page-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="page-title">
                            <i class="fas fa-tachometer-alt me-2"></i>Admin Dashboard
                        </h1>
                        <p class="page-subtitle">Manage attachment applications and system settings</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="../logout.php" class="btn btn-outline-danger btn-enhanced">
                            <i class="fas fa-sign-out-alt me-1"></i>Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Professional Admin Navigation Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm admin-nav-card">
                <div class="card-header" style="background-color: #8B4513; color: white;">
                    <h5 class="mb-0">
                        <i class="fas fa-tools me-2"></i>Admin Control Panel
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <!-- View All Comments -->
                        <div class="col-md-3">
                            <a href="all_supervisor_comments.php" class="btn btn-outline-info w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-comments me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>View All Comments</span>
                                <small class="text-muted">Supervisor feedback & notes</small>
                            </a>
                        </div>
                        <!-- Manage Departments & Courses -->
<div class="col-md-3">
    <a href="departments" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
        <i class="fas fa-building me-2 mb-2" style="font-size: 1.5rem;"></i>
        <span>Manage Departments</span>
        <small class="text-muted">Departments & Courses</small>
    </a>
</div>
                        <!-- View Time Off Requests -->
                        <div class="col-md-3">
                            <a href="admin_time_off_requests.php" class="btn btn-outline-warning w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-calendar-minus me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Time Off Requests</span>
                                <small class="text-muted">View & manage time off</small>
                            </a>
                        </div>
                        
                        <!-- Internship Management -->
                        <div class="col-md-3">
                            <a href="interns.php" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-user-graduate me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Manage Interns</span>
                                <small class="text-muted">View & manage interns</small>
                            </a>
                        </div>
                        
                        <!-- Safety Team Management -->
                        <div class="col-md-3">
                            <a href="admin_manage_safety.php" class="btn btn-outline-danger w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-user-shield me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Safety Team</span>
                                <small class="text-muted">Manage safety team</small>
                            </a>
                        </div>
                        
                        <!-- IP Ban & Log Management -->
                        <div class="col-md-3">
                            <a href="admin_ip_ban.php" class="btn btn-outline-warning w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-shield-alt me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Security & Logs</span>
                                <small class="text-muted">IP bans & system logs</small>
                            </a>
                        </div>
                        
                        <!-- Messages Admin -->
                        <div class="col-md-3">
                            <a href="messages_admin.php" class="btn btn-outline-info w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-envelope me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Messages</span>
                                <small class="text-muted">Manage user messages</small>
                            </a>
                        </div>
                                            <!-- Add New Document Button -->
<div class="col-md-3">
    <a href="#" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn" 
       data-bs-toggle="modal" data-bs-target="#addDocumentModal">
        <i class="fas fa-file-pdf me-2 mb-2" style="font-size: 1.5rem;"></i>
        <span>Add New Document</span>
        <small class="text-muted">Upload PDF files</small>
    </a>
</div>
                        <!-- Reporting Date -->
                        <div class="col-md-3">
                            <a href="#" class="btn btn-outline-purple w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn" 
                               data-bs-toggle="modal" data-bs-target="#reportingDateModal">
                                <i class="fas fa-calendar-day me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Reporting Date</span>
                                <small class="text-muted">Set reporting date</small>
                            </a>
                        </div>
                        
                        <!-- Active Period -->
                        <div class="col-md-3">
                            <a href="#" class="btn btn-outline-warning w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn" 
                               data-bs-toggle="modal" data-bs-target="#activePeriodModal">
                                <i class="fas fa-calendar-alt me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Active Period</span>
                                <small class="text-muted">Set current period</small>
                            </a>
                        </div>
                        
                        <!-- Portal Status -->
                        <div class="col-md-3">
                            <a href="#" class="btn btn-outline-info w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn" 
                               data-bs-toggle="modal" data-bs-target="#portalStatusModal">
                                <i class="fas fa-door-open me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Portal Status</span>
                                <small class="text-muted">Manage portal access</small>
                            </a>
                        </div>
                        <!-- Approved Applicants -->
                        <div class="col-md-3">
                            <a href="approved_applicants.php" class="btn btn-outline-success w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-users me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Approved Applicants</span>
                                <small class="text-muted">View & print approved</small>
                            </a>
                        </div>
                    </div>
                    


                    <!-- Quick Stats Row -->
                    <div class="row mt-4 g-2">
                        <div class="col-md-2">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-primary"><?= $totalApplications ?></div>
                                <div class="stats-label">Total Applications</div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-warning"><?= $pendingApplications ?></div>
                                <div class="stats-label">Pending Review</div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-success"><?= $approvedApplications ?></div>
                                <div class="stats-label">Approved</div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-danger"><?= $rejectedApplications ?></div>
                                <div class="stats-label">Rejected</div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-purple">
                                    <?= $reporting_date === 'Not set' ? 'Not Set' : date('M j, Y', strtotime($reporting_date)) ?>
                                </div>
                                <div class="stats-label">Reporting Date</div>
                            </div>
                        </div>
                        <div class="col-md-1">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number <?= $current_status === 'open' ? 'text-success' : 'text-danger' ?>">
                                    <?= $current_status === 'open' ? 'OPEN' : 'CLOSED' ?>
                                </div>
                                <div class="stats-label">Portal Status</div>
                            </div>
                        </div>
                        <div class="col-md-1">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-warning">
                                    <?= htmlspecialchars($active_period) ?: 'N/A' ?>
                                </div>
                                <div class="stats-label">Active Period</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    
    
    
    <!-- Reporting Date Modal -->
    <div class="modal fade" id="reportingDateModal" tabindex="-1" aria-labelledby="reportingDateModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-purple text-white">
                    <h5 class="modal-title" id="reportingDateModalLabel">
                        <i class="fas fa-calendar-day me-2"></i>Set Reporting Date
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="reportingDateForm">
                        <div class="mb-3">
                            <label for="reportingDateInput" class="form-label fw-bold">Reporting Date</label>
                            <input type="date" class="form-control" id="reportingDateInput" name="reporting_date" 
                                   value="<?= $reporting_date === 'Not set' ? '' : date('Y-m-d', strtotime($reporting_date)) ?>" required>
                            <div class="form-text">
                                <i class="fas fa-info-circle me-1"></i>
                                This will be displayed as the official reporting date.
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center pt-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-1"></i> Cancel
                            </button>
                            <button type="submit" name="update_reporting_date" class="btn btn-purple">
                                <i class="fas fa-save me-1"></i> Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Active Period Modal -->
    <div class="modal fade" id="activePeriodModal" tabindex="-1" aria-labelledby="activePeriodModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="activePeriodModalLabel">
                        <i class="fas fa-calendar-edit me-2"></i>Set Active Period
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="activePeriodForm">
                        <div class="mb-3">
                            <label for="activePeriodInput" class="form-label fw-bold">Active Period</label>
                            <input type="text" class="form-control" id="activePeriodInput" name="active_period" 
                                   placeholder="e.g., January 2024 - April 2024" value="<?= htmlspecialchars($active_period) ?>">
                            <div class="form-text">
                                <i class="fas fa-info-circle me-1"></i>
                                This will be displayed as the current active period on the portal.
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center pt-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-1"></i> Cancel
                            </button>
                            <button type="submit" name="update_period" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i> Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Portal Status Modal -->
    <div class="modal fade" id="portalStatusModal" tabindex="-1" aria-labelledby="portalStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="portalStatusModalLabel">
                        <i class="fas fa-door-open me-2"></i>Portal Status Management
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Current Status Card -->
                    <div class="card mb-4 border-0 shadow-sm">
                        <div class="card-body text-center">
                            <h5 class="card-title">Current Status</h5>
                            <div id="currentPortalStatus" class="mb-3" style="font-size: 1.5rem; font-weight: bold;">
                                <?php if ($current_status === 'open'): ?>
                                    <span class="text-success">🟢 PORTAL IS OPEN</span>
                                    <p class="text-muted mt-2 mb-0">The portal is currently accepting applications.</p>
                                <?php else: ?>
                                    <span class="text-danger">🔴 PORTAL IS CLOSED</span>
                                    <p class="text-muted mt-2 mb-0">The portal is not accepting applications.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Status Update Form -->
                    <form method="POST" id="portalStatusForm">
                        <div class="mb-3">
                            <label for="portalStatusSelect" class="form-label fw-bold">Update Portal Status</label>
                            <select class="form-select" id="portalStatusSelect" name="portal_status">
                                <option value="open" <?= $current_status === 'open' ? 'selected' : '' ?>>Open Portal</option>
                                <option value="closed" <?= $current_status === 'closed' ? 'selected' : '' ?>>Close Portal</option>
                            </select>
                            <div class="form-text">
                                <i class="fas fa-info-circle me-1"></i>
                                When closed, users won't be able to submit new applications.
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center pt-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-1"></i> Cancel
                            </button>
                            <button type="submit" name="toggle_portal" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i> Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    // Update the portal status display when the modal is shown
    document.getElementById('portalStatusModal').addEventListener('show.bs.modal', function () {
        const statusSelect = document.getElementById('portalStatusSelect');
        const statusDisplay = document.getElementById('currentPortalStatus');
        
        // Update display when selection changes
        statusSelect.addEventListener('change', updateStatusDisplay);
        
        function updateStatusDisplay() {
            if (statusSelect.value === 'open') {
                statusDisplay.innerHTML = `
                    <span class="text-success">🟢 PORTAL WILL BE OPEN</span>
                    <p class="text-muted mt-2 mb-0">The portal will accept new applications.</p>`;
            } else {
                statusDisplay.innerHTML = `
                    <span class="text-danger">🔴 PORTAL WILL BE CLOSED</span>
                    <p class="text-muted mt-2 mb-0">The portal will not accept new applications.</p>`;
            }
        }
        
        // Initial update
        updateStatusDisplay();
    });
    
    // Handle reporting date form submission
    document.getElementById('reportingDateForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const form = this;
        const submitBtn = form.querySelector('[type="submit"]');
        const originalBtnText = submitBtn.innerHTML;
        const formData = new FormData(form);
        
        // Add the update_reporting_date parameter to the form data
        formData.append('update_reporting_date', '1');
        
        // Show loading state
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...';
        
        // Submit form data
        fetch('update_reporting_date.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            // Check if we should redirect
            if (data.redirect) {
                window.location.href = data.redirect;
                return;
            }

            // Restore button state
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnText;
            
            if (data.success) {
                // Show success message
                const successHtml = `
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <strong>Success!</strong> ${data.message || 'Reporting date has been updated.'}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `;
                
                // Insert success message before the form
                form.insertAdjacentHTML('beforebegin', successHtml);
                
                // Update all date displays on the page
                if (data.data && data.data.reporting_date) {
                    const formattedDate = new Date(data.data.reporting_date).toLocaleDateString('en-US', { 
                        year: 'numeric', 
                        month: 'long', 
                        day: 'numeric' 
                    });
                    
                    // Update all date displays
                    document.querySelectorAll('.reporting-date-display, .stats-number.text-purple').forEach(el => {
                        el.textContent = formattedDate;
                    });
                }
                
                // Close the modal after a short delay
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('reportingDateModal'));
                    if (modal) modal.hide();
                    
                    // Remove the success message after closing
                    const alert = form.previousElementSibling;
                    if (alert && alert.classList.contains('alert-success')) {
                        alert.remove();
                    }
                    
                    // Page will be reloaded to show updated data
                    window.location.reload();
                }, 1000);
            } else {
                throw new Error(data.message || 'Failed to update reporting date');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            const errorHtml = `
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Error!</strong> ${error.message || 'Failed to update reporting date. Please try again.'}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Insert error message before the form
            form.insertAdjacentHTML('beforebegin', errorHtml);
        })
        .finally(() => {
            // Reset button state
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnText;
        });
    });
    
    // Handle active period form submission
    document.getElementById('activePeriodForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const form = this;
        const submitBtn = form.querySelector('[type="submit"]');
        const originalBtnText = submitBtn.innerHTML;
        const formData = new FormData(form);
        
        // Add the update_period parameter to the form data
        formData.append('update_period', '1');
        
        // Show loading state
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...';
        
        // Submit form data
        fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.text();
        })
        .then(() => {
            // Show success message
            const successHtml = `
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Success!</strong> Active period has been updated.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Insert success message before the form
            form.insertAdjacentHTML('beforebegin', successHtml);
            
            // Update the displayed active period
            const newPeriod = form.querySelector('input[name="active_period"]').value;
            const periodDisplay = document.querySelector('.active-period-container div:nth-child(2)');
            
            // Only update if the period display element exists
            if (periodDisplay) {
                periodDisplay.textContent = newPeriod || 'Not Set';
            } else {
                console.warn('Period display element not found in the DOM');
            }
            
            // Close the modal and redirect to admin_dashboard.php after 1 second
            console.log('Preparing to redirect...'); // Debug log
            setTimeout(() => {
                console.log('Executing redirect...'); // Debug log
                const modal = bootstrap.Modal.getInstance(document.getElementById('activePeriodModal'));
                if (modal) {
                    console.log('Hiding modal...'); // Debug log
                    modal.hide();
                }
                
                // Remove the success message after closing
                const alert = form.previousElementSibling;
                if (alert && alert.classList.contains('alert-success')) {
                    console.log('Removing alert...'); // Debug log
                    alert.remove();
                }
                
                // Redirect to admin_dashboard.php
                console.log('Redirecting to ../admin'); // Debug log
                window.location.href = '../admin';
            }, 1000);
        })
        .catch(error => {
            console.error('Error:', error);
            const errorHtml = `
                
            `;
            
            // Insert error message before the form
            form.insertAdjacentHTML('beforebegin', errorHtml);
        })
        .finally(() => {
            // Reset button state
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnText;
        });
    });
    
    // Handle portal status form submission with AJAX
    document.getElementById('portalStatusForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const form = this;
        const submitBtn = form.querySelector('[type="submit"]');
        const originalBtnText = submitBtn.innerHTML;
        const formData = new FormData(form);
        
        // Add the toggle_portal parameter to the form data
        formData.append('toggle_portal', '1');
        
        // Show loading state
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...';
        
        // Submit form data
        fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(response => {
            if (!response.ok) {
                return response.text().then(text => {
                    throw new Error(text || 'Network response was not ok');
                });
            }
            return response.json().catch(() => ({}));
        })
        .then(data => {
            // Show success message
            const successHtml = `
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Success!</strong> Portal status has been updated.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Insert success message before the form
            form.insertAdjacentHTML('beforebegin', successHtml);
            
            // Update the displayed status
            const newStatus = form.querySelector('select[name="portal_status"]').value;
            const statusDisplay = document.querySelector('.portal-status-container div:first-child');
            
            // Only update if the status display element exists
            if (statusDisplay) {
                if (newStatus === 'open') {
                    statusDisplay.innerHTML = '🔓 Portal is <span style="color: lime;">OPEN</span>';
                } else {
                    statusDisplay.innerHTML = '🔒 Portal is <span style="color: red;">CLOSED</span>';
                }
            } else {
                console.warn('Status display element not found in the DOM');
            }
            
            // Close the modal and redirect to admin_dashboard.php after 1 second
            console.log('Preparing to redirect...'); // Debug log
            setTimeout(() => {
                console.log('Executing redirect...'); // Debug log
                const modal = bootstrap.Modal.getInstance(document.getElementById('portalStatusModal'));
                if (modal) {
                    console.log('Hiding modal...'); // Debug log
                    modal.hide();
                }
                
                // Remove the success message after closing
                const alert = document.querySelector('.alert-success');
                if (alert) {
                    console.log('Removing alert...'); // Debug log
                    alert.remove();
                }
                
                // Redirect to admin_dashboard.php
                console.log('Redirecting to ../admin'); // Debug log
                window.location.href = '../admin';
            }, 1000);
        })
        .catch(error => {
            console.error('Error details:', error);
            console.error('Error stack:', error.stack);
            
            // Show error in console and as an alert for debugging
            const errorMessage = error.message || 'An unknown error occurred';
            console.error('Error message:', errorMessage);
            alert('Error: ' + errorMessage);
            
            const errorHtml = `
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Error!</strong> ${errorMessage}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Insert error message before the form
            form.insertAdjacentHTML('beforebegin', errorHtml);
        })
        .finally(() => {
            // Reset button state
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnText;
        });
    });
    </script>

    


    <!-- Main Content Section -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0">
                        <i class="fas fa-list me-2"></i>All Applications
                    </h4>
                </div>
                <div class="card-body p-0">
                    <?php if ($result->num_rows > 0): ?>
                        <!-- Success Alert for Deleted Applications -->
                        <?php if (isset($_GET['deleted'])): ?>
                            <div id="delete-alert" class="alert alert-success text-center fw-semibold m-3 show-alert">
                                <i class="fas fa-check-circle me-2"></i>Application deleted successfully.
                            </div>
                        <?php else: ?>
                            <div id="delete-alert" class="alert alert-success text-center fw-semibold m-3" style="display: none;"></div>
                        <?php endif; ?>
                        
                        <!-- Table Header (Fixed) -->
                        <div class="table-header-fixed">
                            <table class="table table-bordered m-0 enhanced-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Applicant</th>
                                        <th>Email</th>
                                        <th>Phone Number</th>
                                        <th>Institution</th>
                                        <th>Course</th>
                                        <th>Department</th>
                                        <th>Period</th>
                                        <th>Passport</th>
                                        <th>Document</th>
                                        <th>Supervisor Approval</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                        
                        <!-- Table Body (Scrollable) -->
                        <div class="table-body-scrollable">
                            <table class="table table-bordered m-0 enhanced-table">
                                <tbody>
                                    <?php $i = 1; while ($app = $result->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= $i++ ?></td>
                                            <td><?= htmlspecialchars($app['name']) ?></td>
                                            <td><?= htmlspecialchars($app['email']) ?></td>
                                            <td><?= htmlspecialchars($app['phone_number']) ?></td>
                                            <td><?= htmlspecialchars($app['institution']) ?></td>
                                            <td><?= htmlspecialchars($app['course']) ?></td>
                                            <td><?= htmlspecialchars($app['department']) ?></td>
                                            <td>
                                                <?php
                                                    $startDate = new DateTime($app['start_date']);
                                                    $endDate = new DateTime($app['end_date']);
                                                    $interval = $startDate->diff($endDate);
                                                    $months = $interval->y * 12 + $interval->m;
                                                    // Round up if more than half a month has passed
                                                    if ($interval->d > 15) {
                                                        $months++;
                                                    }
                                                    $duration = $months . ' month' . ($months != 1 ? 's' : '');
                                                    echo $duration;
                                                ?>
                                            </td>
                                            <td>
                                                <?php
                                                    $passportFile = $app['passport'];
                                                    $passportRelativePath = '../uploads/passports/' . $passportFile;
                                                    $passportAbsolutePath = __DIR__ . '/../uploads/passports/' . $passportFile;

                                                    if (!empty($passportFile) && file_exists($passportAbsolutePath)):
                                                ?>
                                                    <img src="<?= htmlspecialchars($passportRelativePath) ?>" alt="Passport" 
                                                         style="width: 60px; height: 60px; object-fit: cover; border-radius: 50%; box-shadow: 0 0 6px rgba(0,0,0,0.2);" />
                                                <?php else: ?>
                                                    <span class="text-muted">No Image</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($app['document_path'])): 
                                                    $docPath = '../uploads/' . htmlspecialchars($app['document_path']);
                                                    $docName = basename($app['document_path']);
                                                ?>
                                                    <a href="#" class="btn btn-outline-primary btn-sm view-document" 
                                                       data-doc-path="<?= $docPath ?>"
                                                       data-doc-name="<?= $docName ?>">
                                                        <i class="fas fa-file-alt me-1"></i> View Document
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">No Document</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                    <?php
                                                        $aid = (int)$app['id'];
                                                        $currentStatus = 'pending';
                                                        if (isset($latestSupervisorApprovals[$aid])) {
                                                            $ap = $latestSupervisorApprovals[$aid];
                                                            $currentStatus = strtolower($ap['action']);
                                                        }
                                                        if ($currentStatus === 'approved') {
                                                            echo '<span style="color: green; font-weight: bold;">Approved</span>';
                                                        } else {
                                                            echo '<span style="color: red; font-weight: bold;">Pending</span>';
                                                        }
                                                    ?>
                                            </td>
                                            <td>
                                                <?php 
                                                    $statusClass = $app['status'] === 'approved' ? 'text-success' : 
                                                                   ($app['status'] === 'rejected' ? 'text-danger' : 'text-warning');
                                                ?>
                                                <span class="<?= $statusClass ?> fw-bold"><?= ucfirst(htmlspecialchars($app['status'])) ?></span>
                                            </td>
                                            <td style="width: 180px; padding: 4px !important;">
                                                <div class="d-flex flex-column gap-1" style="min-width: 160px;">
                                                    <?php if ($app['status'] === 'pending'): ?>
                                                        <a href="update_status.php?id=<?= $app['id'] ?>&status=approved" class="btn btn-success btn-sm py-1">
                                                            <i class="fas fa-check"></i> Approve
                                                        </a>
                                                        <a href="update_status.php?id=<?= $app['id'] ?>&status=rejected" class="btn btn-danger btn-sm py-1">
                                                            <i class="fas fa-times"></i> Reject
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="delete_application.php?id=<?= $app['id'] ?>" 
                                                       class="btn btn-outline-danger btn-sm py-1"
                                                       onclick="return confirm('Are you sure you want to delete this application? This action cannot be undone.')">
                                                        <i class="fas fa-trash"></i> Delete
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Table Info Bar -->
                        <div class="table-info-bar">
                            <div class="d-flex justify-content-between align-items-center p-2 bg-light border-top">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Showing <?= $totalApplications ?> application(s) • 
                                    <span class="text-warning"><?= $pendingApplications ?> pending</span> • 
                                    <span class="text-success"><?= $approvedApplications ?> approved</span> • 
                                    <span class="text-danger"><?= $rejectedApplications ?> rejected</span>
                                </small>
                                <small class="text-muted">
                                    <i class="fas fa-mouse me-1"></i>
                                    Scroll to view all data
                                </small>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info text-center fw-semibold m-3">No applications found.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Document Management Section -->
    <div class="card mt-4">
        <div class="card-header" style="background-color: #8B4513; color: white;">
            <h5 class="mb-0">Document Management</h5>
        </div>
        <div class="card-body">
            <?php
            // Fetch documents
            $docs = $conn->query("SELECT * FROM general_forms ORDER BY uploaded_at DESC");
            if ($docs && $docs->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Title</th>
                                <th>File Name</th>
                                <th>Uploaded At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($doc = $docs->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($doc['title']) ?></td>
                                    <td>
                                        <a href="#" class="view-document text-decoration-none" data-doc-path="../uploads/<?= htmlspecialchars($doc['file_path']) ?>">
                                            <i class="fas fa-file-pdf text-danger me-2"></i>
                                            <?= htmlspecialchars($doc['file_path']) ?>
                                        </a>
                                    </td>
                                    <td><?= date('M d, Y H:i', strtotime($doc['uploaded_at'])) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-primary me-1" data-bs-toggle="modal" data-bs-target="#editDocumentModal<?= $doc['id'] ?>">
                                            <i class="fas fa-edit"></i> Update
                                        </button>
                                        <button type="button" class="btn btn-sm btn-info me-1 view-document" data-doc-path="../uploads/<?= htmlspecialchars($doc['file_path']) ?>">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <a href="?delete_doc=<?= $doc['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this document?')">
                                            <i class="fas fa-trash"></i> Delete
                                        </a>
                                    </td>
                                </tr>
                                
                                <!-- Edit Document Modal -->
                                <div class="modal fade" id="editDocumentModal<?= $doc['id'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header bg-primary text-white">
                                                <h5 class="modal-title">Update Document</h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <form method="POST" enctype="multipart/form-data">
                                                <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label">Document Title</label>
                                                        <input type="text" class="form-control" name="edit_title" value="<?= htmlspecialchars($doc['title']) ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Replace PDF (Leave empty to keep current)</label>
                                                        <input type="file" class="form-control" name="edit_file" accept=".pdf">
                                                    </div>
                                                    <div class="alert alert-info">
                                                        <small>Current file: <?= htmlspecialchars($doc['file_path']) ?></small>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" name="update_document" class="btn btn-primary">Save Changes</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">No documents found.</div>
            <?php endif; ?>
        </div>
    </div>
    <!-- End Document Management Section -->

    <!-- Document Viewer Modal -->
    <style>
        /* Resizable Modal Styles */
        .modal-dialog.resizable {
            margin: 30px auto;
        }
        
        .modal-content {
            resize: both;
            overflow: auto;
            min-width: 600px;
            min-height: 400px;
            max-width: 95vw;
            max-height: 95vh;
        }
        
        .resize-handle {
            position: absolute;
            right: 0;
            bottom: 0;
            width: 20px;
            height: 20px;
            background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="%236c757d" viewBox="0 0 16 16"><path d="M13.5 3a.5.5 0 0 1 .5.5V6h-2.5a.5.5 0 0 1 0-1H13V3.5a.5.5 0 0 1 .5-.5zM3 3.5a.5.5 0 0 1 1 0v1.5h1.5a.5.5 0 0 1 0 1H4v1.5a.5.5 0 0 1-1 0v-4zm10 8a.5.5 0 0 1-1 0v-1.5h-1.5a.5.5 0 0 1 0-1H12V8a.5.5 0 0 1 1 0v3.5zM3 13.5a.5.5 0 0 0 1 0V12h1.5a.5.5 0 0 0 0-1H4V9.5a.5.5 0 0 0-1 0v4z"/></svg>') no-repeat bottom right;
            cursor: nwse-resize;
            z-index: 1060;
        }
        
        .modal-body {
            flex: 1;
            min-height: 200px;
            overflow: auto;
        }
        
        #documentViewerFrame {
            width: 100%;
            height: 100%;
            min-height: 300px;
            border: none;
        }
        
        .modal-header {
            cursor: move;
            user-select: none;
        }
    </style>
    
    <div class="modal fade" id="documentViewerModal" tabindex="-1" aria-labelledby="documentViewerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered resizable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="documentViewerModalLabel">Document Viewer</h5>
                    <div class="ms-auto d-flex align-items-center">
                        <button type="button" class="btn btn-sm btn-outline-light me-2" id="fullscreenBtn" title="Toggle Fullscreen">
                            <i class="fas fa-expand"></i>
                        </button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-0 d-flex flex-column">
                    <iframe id="documentViewerFrame"></iframe>
                </div>
                <div class="modal-footer">
                    <div class="me-auto">
                        <div class="btn-group" role="group">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomInBtn" title="Zoom In">
                                <i class="fas fa-search-plus"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomOutBtn" title="Zoom Out">
                                <i class="fas fa-search-minus"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomResetBtn" title="Reset Zoom">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
                <div class="resize-handle"></div>
            </div>
        </div>
    </div>

<script>
// Document Viewer Modal Functionality
document.addEventListener('DOMContentLoaded', function() {
    const documentViewerModal = new bootstrap.Modal(document.getElementById('documentViewerModal'));
    const documentViewerFrame = document.getElementById('documentViewerFrame');
    const documentViewerLabel = document.getElementById('documentViewerModalLabel');
    const modalContent = document.querySelector('#documentViewerModal .modal-content');
    const modalHeader = document.querySelector('#documentViewerModal .modal-header');
    const fullscreenBtn = document.getElementById('fullscreenBtn');
    const zoomInBtn = document.getElementById('zoomInBtn');
    const zoomOutBtn = document.getElementById('zoomOutBtn');
    const zoomResetBtn = document.getElementById('zoomResetBtn');
    
    let isDragging = false;
    let startX, startY, startWidth, startHeight, startLeft, startTop;
    let currentZoom = 1;
    const ZOOM_STEP = 0.1;
    
    // Handle document view buttons
    document.querySelectorAll('.view-document').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const docPath = this.getAttribute('data-doc-path');
            const docName = this.getAttribute('data-doc-name');
            
            // Reset zoom and position
            currentZoom = 1;
            updateZoom();
            
            // Set document viewer content
            documentViewerLabel.textContent = docName || 'Document Viewer';
            
            // Show the modal
            documentViewerModal.show();
            
            // Set the source after a small delay to ensure modal is shown
            setTimeout(() => {
                if (docPath.toLowerCase().endsWith('.pdf')) {
                    documentViewerFrame.src = docPath + '#toolbar=1&navpanes=1&scrollbar=1';
                } else {
                    documentViewerFrame.src = docPath;
                }
            }, 100);
            
            // Reset modal size and position
            resetModalPosition();
        });
    });
    
    // Reset modal position and size
    function resetModalPosition() {
        if (modalContent) {
            modalContent.style.width = '';
            modalContent.style.height = '';
            modalContent.style.transform = '';
            modalContent.style.left = '';
            modalContent.style.top = '';
            modalContent.style.position = '';
            modalContent.classList.remove('modal-fullscreen');
            fullscreenBtn.innerHTML = '<i class="fas fa-expand"></i>';
        }
    }
    
    // Update zoom level
    function updateZoom() {
        if (documentViewerFrame.contentDocument) {
            documentViewerFrame.contentDocument.body.style.zoom = currentZoom;
        } else if (documentViewerFrame.contentWindow.document) {
            documentViewerFrame.contentWindow.document.body.style.zoom = currentZoom;
        }
    }
    
    // Zoom in
    zoomInBtn?.addEventListener('click', () => {
        currentZoom += ZOOM_STEP;
        updateZoom();
    });
    
    // Zoom out
    zoomOutBtn?.addEventListener('click', () => {
        if (currentZoom > ZOOM_STEP) {
            currentZoom -= ZOOM_STEP;
            updateZoom();
        }
    });
    
    // Reset zoom
    zoomResetBtn?.addEventListener('click', () => {
        currentZoom = 1;
        updateZoom();
    });
    
    // Toggle fullscreen
    fullscreenBtn?.addEventListener('click', () => {
        if (modalContent.classList.contains('modal-fullscreen')) {
            modalContent.classList.remove('modal-fullscreen');
            fullscreenBtn.innerHTML = '<i class="fas fa-expand"></i>';
            resetModalPosition();
        } else {
            modalContent.classList.add('modal-fullscreen');
            modalContent.style.width = '95vw';
            modalContent.style.height = '95vh';
            fullscreenBtn.innerHTML = '<i class="fas fa-compress"></i>';
        }
    });
    
    // Make modal draggable
    modalHeader?.addEventListener('mousedown', (e) => {
        if (e.target.closest('button, a, input, select, textarea')) return;
        
        const modalDialog = modalContent.closest('.modal-dialog');
        const rect = modalContent.getBoundingClientRect();
        
        startX = e.clientX;
        startY = e.clientY;
        startLeft = parseInt(modalContent.style.left || '0', 10);
        startTop = parseInt(modalContent.style.top || '0', 10);
        
        isDragging = true;
        modalContent.style.cursor = 'grabbing';
        modalContent.style.position = 'absolute';
        
        // Ensure modal stays within viewport
        const maxLeft = window.innerWidth - rect.width - 20;
        const maxTop = window.innerHeight - rect.height - 20;
        
        function onMouseMove(e) {
            if (!isDragging) return;
            
            let newLeft = startLeft + e.clientX - startX;
            let newTop = startTop + e.clientY - startY;
            
            // Constrain to viewport
            newLeft = Math.max(20, Math.min(newLeft, maxLeft));
            newTop = Math.max(20, Math.min(newTop, maxTop));
            
            modalContent.style.left = `${newLeft}px`;
            modalContent.style.top = `${newTop}px`;
        }
        
        function onMouseUp() {
            isDragging = false;
            modalContent.style.cursor = '';
            document.removeEventListener('mousemove', onMouseMove);
            document.removeEventListener('mouseup', onMouseUp);
            
            // Re-enable text selection
            document.body.style.userSelect = '';
        }
        
        // Prevent text selection while dragging
        document.body.style.userSelect = 'none';
        
        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
    });
    
    // Handle resize
    const resizeHandle = document.querySelector('.resize-handle');
    if (resizeHandle) {
        resizeHandle.addEventListener('mousedown', initResize);
    }
    
    function initResize(e) {
        e.preventDefault();
        
        const startX = e.clientX;
        const startY = e.clientY;
        const startWidth = parseInt(document.defaultView.getComputedStyle(modalContent).width, 10);
        const startHeight = parseInt(document.defaultView.getComputedStyle(modalContent).height, 10);
        
        modalContent.style.position = 'absolute';
        modalContent.style.left = modalContent.offsetLeft + 'px';
        modalContent.style.top = modalContent.offsetTop + 'px';
        
        function onMouseMove(e) {
            const newWidth = startWidth + e.clientX - startX;
            const newHeight = startHeight + e.clientY - startY;
            
            if (newWidth > 400) {
                modalContent.style.width = newWidth + 'px';
            }
            
            if (newHeight > 300) {
                modalContent.style.height = newHeight + 'px';
            }
        }
        
        function onMouseUp() {
            document.removeEventListener('mousemove', onMouseMove);
            document.removeEventListener('mouseup', onMouseUp);
        }
        
        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
    }
    
    // Clean up when modal is closed
    document.getElementById('documentViewerModal')?.addEventListener('hidden.bs.modal', function () {
        documentViewerFrame.src = '';
        resetModalPosition();
    });
    
    // Handle keyboard shortcuts
    document.addEventListener('keydown', (e) => {
        if (!documentViewerModal._element.classList.contains('show')) return;
        
        // Close modal on Escape
        if (e.key === 'Escape') {
            if (modalContent.classList.contains('modal-fullscreen')) {
                modalContent.classList.remove('modal-fullscreen');
                resetModalPosition();
                e.preventDefault();
            } else {
                documentViewerModal.hide();
            }
        }
        
        // Zoom in/out with +/-
        if (e.key === '+' || e.key === '=') {
            currentZoom += ZOOM_STEP;
            updateZoom();
            e.preventDefault();
        } else if (e.key === '-' || e.key === '_') {
            if (currentZoom > ZOOM_STEP) {
                currentZoom -= ZOOM_STEP;
                updateZoom();
                e.preventDefault();
            }
        } else if (e.key === '0' && (e.ctrlKey || e.metaKey)) {
            // Reset zoom with Ctrl+0 or Cmd+0
            currentZoom = 1;
            updateZoom();
            e.preventDefault();
        } else if (e.key === 'f' || e.key === 'F') {
            // Toggle fullscreen with F key
            fullscreenBtn?.click();
            e.preventDefault();
        }
    });
});

  setTimeout(() => {
    const alert = document.querySelector('.alert-success');
    if (alert) {
      alert.classList.add('hide');
    }
  }, 4000); // hide after 4 seconds
</script>

<style>
    html, body {
  height: 100%;
  margin: 0;
  padding: 0;
  overflow: hidden; /* prevent page scroll */
}

.container-fluid {
  width: 100vw;
  height: 100vh;
  padding: 1.5rem 2rem;
  box-sizing: border-box;
  overflow-y: auto; /* scroll vertically inside container */
  overflow-x: hidden; /* no horizontal scroll */
  background: #ffffffdd;
  border-radius: 0; /* remove rounding for full screen */
  box-shadow: none; /* remove shadow for fullscreen */
  display: flex;
  flex-direction: column;
}

h2, h4 {
  flex-shrink: 0; /* keep headings fixed */
  user-select: none;
}

.table-responsive {
  flex-grow: 1; /* take remaining space */
  overflow-y: auto; /* vertical scroll for table */
  margin-top: 1rem;
}

/* Optional: reduce padding inside cells a bit for full screen */
td, th {
  padding: 0.4rem 0.6rem;
  font-size: 0.9rem;
}

/* Make logout button aligned top right, no float */
.btn-logout {
  align-self: flex-end;
  margin-bottom: 1rem;
}.logo-img {
    display: flex;
    justify-content: center;
    align-items: center;
    margin-bottom: 1.5rem;
}

.logo-img img {
    max-width: 120px; /* Adjust size as needed */
    height: auto;
    filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
}
#delete-alert {
    display: none;
}

#delete-alert.show-alert {
    display: block;
}

.btnn {
    color: gold;
    background-color: #0057a4;
    border-radius: 20px;
    box-shadow: 0 4px 14px rgb(55 65 81 / 0.4);
    font-weight: bold;
}

.btnn:hover {
    color: goldenrod;
     background-color: #0057a4;
    border-radius: 20px;
    background-color: #1e40af;
      box-shadow:
        0 8px 26px rgb(30 64 175 / 0.6);
      transform: translateY(-3px) scale(1.05);
      outline-offset: 3px;
      outline: 2px solid #1e40af;
}

.input {
    height: 48px;
            font-size: 1rem;
            border-radius: 0.625rem;
            border: 1.8px solid #ced4da;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            height: auto;
            background:rgb(16, 88, 72);
            color: goldenrod;
            font-weight: auto;
}
.input:focus {
     border-color: #4ea1ff;
            box-shadow: 0 0 8px #4ea1ff88;
            outline: none;

}
 .label {
            color: black;
            font-weight: bolder;
        }


/* Active Period Control - Matches Portal Toggle Form */
.apc-container {
    position: fixed;
    top: 20px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(30, 60, 114, 0.9);
    padding: 10px 15px;
    border-radius: 8px;
    color: goldenrod;
    z-index: 1000;
    min-width: 350px;
    text-align: center;
    background: rgba(30, 60, 114, 0.9);
        border-radius: 8px;
        padding: 12px;
        border: 1px solid goldenrod;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        backdrop-filter: blur(5px);
        transition: all 0.3s ease;
}

.apc-form {
    display: flex;
    align-items: center;
    gap: 10px;
    justify-content: center;
}

.apc-form .apc-label {
    color: goldenrod;
    font-weight: bold;
    margin: 0;
    white-space: nowrap;
    font-size: 0.9em;
}

.apc-form .apc-input {
    height: 36px;
        padding: 0 12px;
        border-radius: 6px;
        border: 1px solid rgba(218, 165, 32, 0.5);
        background-color: rgba(0, 0, 0, 0.2);
        color: goldenrod;
        font-weight: 500;
        min-width: 120px;
}

.apc-form .apc-btn {
    background: linear-gradient(to right, #1e3c72, #4ea1ff);
        color: goldenrod;
        border: none;
        padding: 0 16px;
        height: 36px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
}

.apc-form .apc-btn:hover {
    background: linear-gradient(to right, #172f5a, #3d8ae5);
        transform: translateY(-1px);
}
</style>

<script>
// Get current status from PHP
const currentStatus = "<?= $current_status ?>";

// Set the correct option as selected
document.addEventListener('DOMContentLoaded', () => {
    const select = document.querySelector('select[name="portal_status"]');
    if (select) {
        select.value = currentStatus;
    }
});
</script>
 <style>
    .rp-date-form {
        position: fixed;
        top: 20px;
        left: 20px; /* Changed from right to left */
        z-index: 1000;
        background: rgba(30, 60, 114, 0.9);
        border-radius: 8px;
        padding: 12px;
        border: 1px solid goldenrod;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        backdrop-filter: blur(5px);
        transition: all 0.3s ease;
    }

    .rp-date-form:hover {
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
    }

    .rp-date-form .portal-form {
        display: flex;
        gap: 10px;
        align-items: center;
    }

    .rp-date-form .label {
        color: goldenrod;
        font-weight: 600;
        margin-right: 8px;
        white-space: nowrap;
    }

    .rp-date-form .input {
        height: 36px;
        padding: 0 12px;
        border-radius: 6px;
        border: 1px solid rgba(218, 165, 32, 0.5);
        background-color: rgba(0, 0, 0, 0.2);
        color: goldenrod;
        font-weight: 500;
        min-width: 120px;
    }

    .rp-date-form .btnn {
        background: linear-gradient(to right, #1e3c72, #4ea1ff);
        color: goldenrod;
        border: none;
        padding: 0 16px;
        height: 36px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .rp-date-form .btnn:hover {
        background: linear-gradient(to right, #172f5a, #3d8ae5);
        transform: translateY(-1px);
    }

    @media (max-width: 768px) {
        .rp-date-form {
            top: 10px;
            left: 10px; /* Changed from right to left */
            padding: 8px;
        }
        
        .rp-date-form .portal-form {
            flex-direction: column;
            gap: 8px;
        }
        
        .rp-date-form .label {
            margin-right: 0;
            font-size: 14px;
        }
        
        .rp-date-form .input,
        .rp-date-form .btnn {
            width: 100%;
            height: 32px;
        }
    }
</style>





<!-- Add Document Modal -->
<div class="modal fade" id="addDocumentModal" tabindex="-1" aria-labelledby="addDocumentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="addDocumentModalLabel">
                    <i class="fas fa-file-pdf me-2"></i>Add New Document
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="new_title" class="form-label">Document Title</label>
                        <input type="text" class="form-control" id="new_title" name="new_title" required>
                        <div class="invalid-feedback">Please provide a document title.</div>
                    </div>
                    <div class="mb-3">
                        <label for="new_file" class="form-label">PDF File</label>
                        <input type="file" class="form-control" id="new_file" name="new_file" accept=".pdf" required>
                        <div class="invalid-feedback">Please select a PDF file to upload.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_document" class="btn btn-primary">Upload Document</button>
                </div>
            </form>
        </div>
    </div>
</div>





<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Get current status from PHP
const currentStatus = "<?= $current_status ?>";

// Set the correct option as selected
document.addEventListener('DOMContentLoaded', () => {
    const select = document.querySelector('select[name="portal_status"]');
    if (select) {
        select.value = currentStatus;
    }
    
    // Initialize portal status modal
    const portalStatusModal = document.getElementById('portalStatusModal');
    if (portalStatusModal) {
        portalStatusModal.addEventListener('show.bs.modal', loadPortalStatus);
    }
});

// Function to load portal status
function loadPortalStatus() {
    const content = document.getElementById('portalStatusContent');
    const loadingHtml = `
        <div class="text-center my-5">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2">Loading portal status...</p>
        </div>`;
    
    content.innerHTML = loadingHtml;
    
    // Add timestamp to prevent caching
    const timestamp = new Date().getTime();
    const url = `get_portal_status.php?t=${timestamp}`;
    
    console.log('Fetching from:', url); // Debug log
    
    fetch(url)
        .then(response => {
            console.log('Response status:', response.status); // Debug log
            if (!response.ok) {
                return response.text().then(text => {
                    console.error('Response not OK. Response text:', text); // Debug log
                    throw new Error(`HTTP error! Status: ${response.status}, Response: ${text}`);
                });
            }
            return response.json().catch(e => {
                console.error('Error parsing JSON:', e); // Debug log
                throw new Error('Failed to parse server response as JSON');
            });
        })
        .then(data => {
            console.log('Received data:', data); // Debug log
            if (data.error) {
                throw new Error(data.message || data.error);
            }
            if (data.data) {
                displayPortalStatus(data.data);
            } else {
                displayPortalStatus(data);
            }
        })
        .catch(error => {
            console.error('Error in loadPortalStatus:', error);
            const errorHtml = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <h5>Failed to load portal status</h5>
                    <p>${error.message || 'Unknown error occurred'}</p>
                    <button class="btn btn-sm btn-outline-secondary mt-2" onclick="loadPortalStatus()">
                        <i class="fas fa-sync-alt me-1"></i> Try Again
                    </button>
                    <details class="mt-3">
                        <summary class="small">Technical Details</summary>
                        <pre class="bg-dark text-light p-2 small mt-2" style="max-height: 200px; overflow: auto;">${JSON.stringify(error, null, 2)}</pre>
                    </details>
                </div>`;
            content.innerHTML = errorHtml;
        });
}

// Function to refresh portal status
function refreshPortalStatus() {
    loadPortalStatus();
}

// Function to display portal status
function displayPortalStatus(data) {
    const content = document.getElementById('portalStatusContent');
    
    // Format numbers with commas
    const formatNumber = num => num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    
    content.innerHTML = `
        <div class="container-fluid">
            <div class="row">
                <!-- Applications Summary -->
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-primary text-white">
                            <h6 class="mb-0"><i class="fas fa-file-alt me-2"></i>Applications</h6>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <tbody>
                                        <tr>
                                            <td><i class="fas fa-file-alt text-primary me-2"></i>Total Applications</td>
                                            <td class="text-end fw-bold">${formatNumber(data.total_applications)}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-clock text-warning me-2"></i>Pending</td>
                                            <td class="text-end fw-bold">${formatNumber(data.pending_applications)}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-check-circle text-success me-2"></i>Approved</td>
                                            <td class="text-end fw-bold">${formatNumber(data.approved_applications)}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-times-circle text-danger me-2"></i>Rejected</td>
                                            <td class="text-end fw-bold">${formatNumber(data.rejected_applications)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- System Info -->
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-info text-dark">
                            <h6 class="mb-0"><i class="fas fa-server me-2"></i>System Information</h6>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <tbody>
                                        <tr>
                                            <td><i class="fas fa-calendar-alt text-info me-2"></i>Active Period</td>
                                            <td class="text-end fw-bold">${data.active_period || 'Not set'}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-file-pdf text-danger me-2"></i>Total Documents</td>
                                            <td class="text-end fw-bold">${formatNumber(data.total_documents)}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-code-branch text-primary me-2"></i>PHP Version</td>
                                            <td class="text-end fw-bold">${data.php_version}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-database text-success me-2"></i>MySQL Version</td>
                                            <td class="text-end fw-bold">${data.mysql_version}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-clock text-secondary me-2"></i>Server Time</td>
                                            <td class="text-end fw-bold">${data.server_time}</td>
                                        </tr>
                                        <tr>
                                            <td><i class="fas fa-tachometer-alt text-warning me-2"></i>Server Load</td>
                                            <td class="text-end fw-bold">${data.server_load}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- System Status -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fas fa-check-circle me-2"></i>System Status</h6>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-md-3 mb-3">
                                    <div class="p-3 bg-light rounded">
                                        <i class="fas fa-database fa-2x text-primary mb-2"></i>
                                        <h6>Database</h6>
                                        <span class="badge bg-success">Operational</span>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="p-3 bg-light rounded">
                                        <i class="fas fa-server fa-2x text-primary mb-2"></i>
                                        <h6>Web Server</h6>
                                        <span class="badge bg-success">Operational</span>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="p-3 bg-light rounded">
                                        <i class="fas fa-file-upload fa-2x text-primary mb-2"></i>
                                        <h6>File Uploads</h6>
                                        <span class="badge bg-success">Operational</span>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="p-3 bg-light rounded">
                                        <i class="fas fa-envelope fa-2x text-primary mb-2"></i>
                                        <h6>Email Service</h6>
                                        <span class="badge bg-success">Operational</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <style>
            .modal-lg {
                max-width: 900px;
            }
            .card {
                border: none;
                box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
                margin-bottom: 1rem;
            }
            .card-header {
                border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            }
            .badge {
                font-size: 0.75rem;
                padding: 0.35em 0.65em;
            }
            .table-sm td {
                padding: 0.5rem;
            }
        </style>`;
}
</script>

</body>
</html>

<?php $conn->close(); ?>
<?php include '../includes/loading-spinner.php'; ?>