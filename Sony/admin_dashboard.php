<?php
session_start();
include 'db.php';
// Handle document upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_document'])) {
    $title = trim($_POST['new_title']);
    
    if (isset($_FILES['new_file']) && $_FILES['new_file']['error'] === 0) {
        $newFile = uniqid() . "_" . basename($_FILES['new_file']['name']);
        $target = "uploads/" . $newFile;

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
    header("Location: admin_login.php");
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
    header("Location: login.php?timeout=1");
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

// Update portal status if form is submitted
if (isset($_POST['toggle_portal'])) {
    $new_status = $_POST['portal_status'];
    $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'portal_status'");
    $stmt->bind_param("s", $new_status);
    $stmt->execute();
    $stmt->close();
    
    // Update current status for display
    $current_status = $new_status;
    
    // Log the portal status change
    app_log_event('admin', 'portal_status_changed', [
        'admin_user' => $_SESSION['admin_user'],
        'new_status' => $new_status,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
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
        $file_path = "uploads/" . $doc['file_path'];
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
        $target = "uploads/" . $newFile;
        
        if (move_uploaded_file($_FILES['edit_file']['tmp_name'], $target)) {
            // Get old file path to delete it
            $stmt = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
            $stmt->bind_param("i", $doc_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $old_doc = $result->fetch_assoc();
            
            if ($old_doc && file_exists("uploads/" . $old_doc['file_path'])) {
                unlink("uploads/" . $old_doc['file_path']);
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
        echo "<script>alert('Document updated successfully'); window.location.href='admin_dashboard.php';</script>";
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
        
        .admin-nav-btn {
            transition: all 0.3s ease;
            border-radius: 12px;
            border: 2px solid transparent;
            text-decoration: none;
            color: inherit;
        }
        
        .admin-nav-btn:hover {
            transform: scale(1.05);
            border-color: currentColor;
            text-decoration: none;
            color: inherit;
        }
        
        .admin-nav-btn i {
            transition: all 0.3s ease;
        }
        
        .admin-nav-btn:hover i {
            transform: scale(1.2);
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
                margin-bottom: 10px;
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
            z-index: 1000;
            background: rgba(30, 60, 114, 0.9);
            border-radius: 8px;
            padding: 12px;
            border: 1px solid goldenrod;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(5px);
            transition: all 0.3s ease;
        }

        .portal-status-container:hover {
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
        }

        .portal-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .portal-form .label {
            color: goldenrod;
            font-weight: 600;
            margin-right: 8px;
            white-space: nowrap;
        }

        .portal-form .input {
            height: 36px;
            padding: 0 12px;
            border-radius: 6px;
            border: 1px solid rgba(218, 165, 32, 0.5);
            background-color: rgba(0, 0, 0, 0.2);
            color: goldenrod;
            font-weight: 500;
            min-width: 120px;
        }

        .portal-form .btnn {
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

        .portal-form .btnn:hover {
            background: linear-gradient(to right, #172f5a, #3d8ae5);
            transform: translateY(-1px);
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
            .rp-date-form {
                top: 10px;
                padding: 8px;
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
        <img src="sony logo.png" alt="Logo">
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
                        <a href="logout.php" class="btn btn-outline-danger btn-enhanced">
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
                <div class="card-header bg-primary text-white">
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
                        <div class="col-md-4">
                            <div class="text-center p-3 stats-card">
                                <div class="d-flex justify-content-around align-items-center">
                                    <div>
                                        <div class="stats-number text-info">
                                            <?= $reporting_date === 'Not set' ? 'Not Set' : date('F j, Y', strtotime($reporting_date)) ?>
                                        </div>
                                        <div class="stats-label">Reporting Date</div>
                                    </div>
                                    <div class="vr"></div>
                                    <div>
                                        <div class="stats-number text-warning">
                                            <?= htmlspecialchars($active_period) ?: 'Not Set' ?>
                                        </div>
                                        <div class="stats-label">Active Period</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Portal Status Container -->
    <div class="portal-status-container">
        <!-- Portal status message -->
        <div style="color: white; font-weight: bold; margin-bottom: 8px;">
            <?php echo $current_status === 'open' ? '🔓 Portal is <span style="color: lime;">OPEN</span>' : '🔒 Portal is <span style="color: red;">CLOSED</span>'; ?>
        </div>

        <!-- Portal toggle form -->
        <form method="POST" class="portal-form">
            <label class="label">Portal Status:</label>
            <select class="input" name="portal_status">
                <option value="open" <?php if ($current_status === 'open') echo 'selected'; ?>>Open</option>
                <option value="closed" <?php if ($current_status === 'closed') echo 'selected'; ?>>Closed</option>
            </select>
            <button class="btnn" type="submit" name="toggle_portal">Save</button>
        </form>
    </div>

<!-- Active Period Control -->
<div class="apc-container">
    <form method="POST" class="apc-form">
        <label class="apc-label">Active Period:</label>
        <input type="text" class="apc-input" name="active_period" 
               placeholder="e.g., January 2024 - April 2024" 
               value="<?= htmlspecialchars($active_period) ?>">
        <button class="apc-btn" type="submit" name="update_period">Update</button>
    </form>
</div>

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
                                            <td><?= htmlspecialchars($app['start_date']) . ' to ' . htmlspecialchars($app['end_date']) ?></td>
                                            <td>
                                                <?php
                                                    $passportFile = $app['passport'];
                                                    $passportRelativePath = 'uploads/passports/' . $passportFile;
                                                    $passportAbsolutePath = __DIR__ . '/uploads/passports/' . $passportFile;

                                                    if (!empty($passportFile) && file_exists($passportAbsolutePath)):
                                                ?>
                                                    <img src="<?= htmlspecialchars($passportRelativePath) ?>" alt="Passport" 
                                                         style="width: 60px; height: 60px; object-fit: cover; border-radius: 50%; box-shadow: 0 0 6px rgba(0,0,0,0.2);" />
                                                <?php else: ?>
                                                    <span class="text-muted">No Image</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($app['document_path'])): ?>
                                                    <a href="uploads/<?= htmlspecialchars($app['document_path']) ?>" target="_blank" class="btn btn-outline-primary btn-sm" rel="noopener noreferrer">
                                                        View Document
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
        <div class="card-header bg-primary text-white">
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
                                        <a href="uploads/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="text-decoration-none">
                                            <i class="fas fa-file-pdf text-danger me-2"></i>
                                            <?= htmlspecialchars($doc['file_path']) ?>
                                        </a>
                                    </td>
                                    <td><?= date('M d, Y H:i', strtotime($doc['uploaded_at'])) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editDocumentModal<?= $doc['id'] ?>">
                                            <i class="fas fa-edit"></i> Update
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

<script>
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



<form method="POST" action="update_reporting_date.php" class="rp-date-form">
    <div class="portal-form">
        <label class="label" for="reporting_date">Set Reporting Date:</label>
        <input class="input" type="date" id="reporting_date" name="reporting_date" required>
        <button class="btnn" type="submit">Save Date</button>
    </div>
</form>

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
});
</script>

</body>
</html>

<?php $conn->close(); ?>
<?php include 'includes/loading-spinner.php'; ?>