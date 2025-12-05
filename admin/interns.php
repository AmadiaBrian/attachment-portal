<?php
session_start();

// Include logging functionality
require_once '../logger.php';
app_log_request_start('interns.php');

// Include database connection
include '../db.php';

// Database connection helper function
function ensure_db_connection($conn) {
    if (!isset($GLOBALS['conn']) || !$GLOBALS['conn']->ping()) {
        // Close existing connection if it exists but is dead
        if (isset($GLOBALS['conn'])) {
            @$GLOBALS['conn']->close();
        }
        // Re-include the database connection
        include '../db.php';
    }
    return $GLOBALS['conn'];
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';
require 'stamp_pdf.php';

// Handle approve/reject/delete actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['application_id'])) {
    $action = $_POST['action'];
    $application_id = intval($_POST['application_id']);

    app_log_event('interns', 'action_attempt', [
        'action' => $action,
        'application_id' => $application_id,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);

    // Delete application and message
    if ($action === 'delete') {
        // Ensure database connection
        $conn = ensure_db_connection($conn);
        
        // First, get the file path before deleting the record
        $stmt = $conn->prepare("SELECT user_id, attachment_pdf FROM internship_applications WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $application_id);
            $stmt->execute();
            $stmt->bind_result($user_id, $attachment_pdf);
            $stmt->fetch();
            $stmt->close();
        }

        // Delete messages related to this specific application
        if (!empty($user_id)) {
            // Delete messages that contain application-related content
            $stmt = $conn->prepare("DELETE FROM messages WHERE user_id = ? AND (message LIKE '%internship application%' OR message LIKE '%approved%' OR message LIKE '%rejected%')");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
        }

        // Delete the application record
        $stmt = $conn->prepare("DELETE FROM internship_applications WHERE id = ?");
        $stmt->bind_param("i", $application_id);
        $stmt->execute();
        $stmt->close();

        // Delete the uploaded file if it exists
        if (!empty($attachment_pdf) && file_exists("../uploads/$attachment_pdf")) {
            unlink("../uploads/$attachment_pdf");
            app_log_event('interns', 'document_deleted', [
                'application_id' => $application_id,
                'file_path' => $attachment_pdf,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
        }

        app_log_event('interns', 'application_deleted', [
            'application_id' => $application_id,
            'user_id' => $user_id ?? null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'file_deleted' => !empty($attachment_pdf) ? 'yes' : 'no'
        ]);

        header("Location: interns.php");
        exit();
    }

    // Approve or Reject
    if (in_array($action, ['approve', 'reject'])) {
        $newStatus = ($action === 'approve') ? 'approved' : 'rejected';

        // Update application status
        $stmt = $conn->prepare("UPDATE internship_applications SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $newStatus, $application_id);
        $stmt->execute();
        $stmt->close();

        // Get user details including phone number
        $stmt = $conn->prepare("SELECT u.id, u.name, u.email, u.phone_number FROM internship_applications ia JOIN users u ON ia.user_id = u.id WHERE ia.id = ?");
        $stmt->bind_param("i", $application_id);
        $stmt->execute();
        $stmt->bind_result($user_id, $user_name, $user_email, $phone);
        $stmt->fetch();
        $stmt->close();
        
        // Log the retrieved user data
        error_log("User data - ID: $user_id, Name: $user_name, Email: $user_email, Phone: " . ($phone ?? 'Not provided'));

        // Reporting date
        $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
        $stmt->execute();
        $stmt->bind_result($reporting_date);
        $stmt->fetch();
        $stmt->close();

        $formatted_date = $reporting_date ? date("F j, Y", strtotime($reporting_date)) : "TBD";

        // Build detailed message for email/database
        $greeting = "Dear $user_name,\n\n";
        
        if ($newStatus === 'approved') {
            $fullMessage = $greeting .
                "Your internship application has been approved. Kindly report on $formatted_date. You are required to report with the following:\n\n" .
                "• 2 copies of National ID\n" .
                "• 4 copies of your NITA form (signed by institution)\n" .
                "• A copy of your Insurance Letter\n\n" .
                "We look forward to having you with us.\n\n" .
                "HR Department\nSony Sugar Company LTD";
            
            // Shorter version for SMS
            $smsMessage = "Dear $user_name, your internship application has been approved. Report on $formatted_date with: 2xID, 4xNITA forms, Insurance Letter. - Sony Sugar HR";
        } else {
            $fullMessage = $greeting .
                "We regret to inform you that your internship application was rejected.\n" .
                "For more information, please contact HR.\n\n" .
                "HR Department\nSony Sugar Company LTD";
                
            // Shorter version for SMS
            $smsMessage = "Dear $user_name, we regret to inform you that your internship application was rejected. Contact HR for more info. - Sony Sugar HR";
        }
        
        // Use the full message for email/database
        $msg = $fullMessage;

        // Save message
        $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $msg);
        $stmt->execute();
        $stmt->close();

        // Send SMS notification if phone number exists
        if (!empty($phone)) {
            try {
                // Include SMS Sender
                require_once __DIR__ . '/../includes/sms_sender.php';
                
                // Format phone number
                $formattedPhone = preg_replace('/[^0-9]/', '', $phone);
                
                // Convert 07 to 2547 if needed
                if (strlen($formattedPhone) == 10 && $formattedPhone[0] == '0') {
                    $formattedPhone = '254' . substr($formattedPhone, 1);
                }
                
                // Ensure it starts with 254
                if (strlen($formattedPhone) == 9) {
                    $formattedPhone = '254' . $formattedPhone;
                }
                
                // Log the SMS being sent
                error_log("Sending SMS to: " . $formattedPhone);
                error_log("SMS Content: " . $smsMessage);
                
                // Send SMS
                $smsSender = new SMSSender();
                $smsResult = $smsSender->sendSMS($formattedPhone, $smsMessage);
                
                // Log the result
                error_log("SMS Send Result: " . json_encode($smsResult));
                
                // Log SMS sending attempt
                app_log_event('interns', 'sms_notification_sent', [
                    'application_id' => $application_id,
                    'user_id' => $user_id,
                    'phone_number' => $formattedPhone,
                    'status' => $newStatus,
                    'success' => $smsResult ? 1 : 0,
                    'raw_response' => json_encode($smsResult)
                ], $smsResult ? 'INFO' : 'ERROR');
                
            } catch (Exception $e) {
                error_log("Error sending SMS: " . $e->getMessage());
                app_log_event('interns', 'sms_send_error', [
                    'error' => $e->getMessage(),
                    'application_id' => $application_id,
                    'user_id' => $user_id,
                    'phone' => $phone ?? 'not provided'
                ], 'ERROR');
            }
        } else {
            error_log("No phone number found for user ID: $user_id");
            app_log_event('interns', 'sms_not_sent_no_phone', [
                'application_id' => $application_id,
                'user_id' => $user_id
            ], 'WARNING');
        }

        app_log_event('interns', 'status_updated', [
            'application_id' => $application_id,
            'user_id' => $user_id,
            'user_name' => $user_name,
            'new_status' => $newStatus,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);

       // Stamp PDF if approved
$stampedFile = "";
if ($newStatus === 'approved') {
    $stmt = $conn->prepare("SELECT attachment_pdf FROM internship_applications WHERE id = ?");
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $stmt->bind_result($originalFile);
    $stmt->fetch();
    $stmt->close();

    if ($originalFile && file_exists("../uploads/$originalFile")) {
        $inputPath = "../uploads/$originalFile";
        $outputPath = "../uploads/stamped_" . time() . "_" . basename($originalFile);

        if (stampPDF($inputPath, $outputPath)) {
            $stampedFile = $outputPath;
            app_log_event('interns', 'pdf_stamped_success', [
                'application_id' => $application_id,
                'user_id' => $user_id,
                'original_path' => $inputPath,
                'stamped_path' => $stampedFile,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
        } else {
            app_log_event('interns', 'pdf_stamping_failed', [
                'application_id' => $application_id,
                'user_id' => $user_id,
                'input_path' => $inputPath,
                'output_path' => $outputPath,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'ERROR');
        }
    }
}

// Send Email
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = 'otienobrian029@gmail.com';  // Your Gmail
    $mail->Password = 'dwuunoftzkodeome';          // App Password
    $mail->SMTPSecure = 'tls';
    $mail->Port = 587;

    $mail->setFrom('otienobrian029@gmail.com', 'Sony Sugar HR');
    $mail->addAddress($user_email, $user_name);

    if (!empty($stampedFile)) {
        $mail->addAttachment($stampedFile, 'InternshipApproval.pdf');
    }

    $mail->isHTML(true);
    $mail->Subject = "Internship Application " . ucfirst($newStatus);
    $mail->Body    = nl2br(htmlspecialchars($msg));
    $mail->AltBody = $msg;

    $mail->send();

    // Delete stamped PDF after sending
    if (!empty($stampedFile) && file_exists($stampedFile)) {
        unlink($stampedFile);
    }

} catch (Exception $e) {
    error_log("Mailer Error: " . $mail->ErrorInfo);
    app_log_event('interns', 'email_send_failed', [
        'application_id' => $application_id,
        'user_id' => $user_id,
        'user_email' => $user_email,
        'error' => $e->getMessage()
    ], 'ERROR');
}


        header("Location: interns.php");
        exit();
    }
}

// Add new document
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_document'])) {
    $title = trim($_POST['new_title']);
    
    if (isset($_FILES['new_file']) && $_FILES['new_file']['error'] === 0) {
        $newFile = uniqid() . "_" . basename($_FILES['new_file']['name']);
        $target = "../uploads/" . $newFile;

        if (move_uploaded_file($_FILES['new_file']['tmp_name'], $target)) {
            $stmt = $conn->prepare("INSERT INTO general_forms (title, file_path) VALUES (?, ?)");
            $stmt->bind_param("ss", $title, $newFile);
            $stmt->execute();
            echo "<div class='alert alert-success'>Document added successfully.</div>";
        } else {
            echo "<div class='alert alert-danger'>Error uploading file.</div>";
        }
    } else {
        echo "<div class='alert alert-danger'>Please select a file to upload.</div>";
    }
}

// ===== Fetching internship data =====
$active_period = '';

// Ensure database connection
$conn = ensure_db_connection($conn);

// Fetch active period (changed from active_internship_period to active_attachment_period)
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active attachment period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// Fetch applications only from active period
$sql = "SELECT ia.id, ia.course, ia.department, ia.start_date, ia.end_date, ia.status, 
               ia.attachment_pdf, u.email, u.passport, ia.application_period, u.name
        FROM internship_applications ia
        JOIN users u ON ia.user_id = u.id
        WHERE ia.application_period = ?
        ORDER BY ia.start_date DESC";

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

// Fetch documents for statistics
$docs = $conn->query("SELECT * FROM general_forms ORDER BY uploaded_at DESC");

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

?>




<!DOCTYPE html>
<html lang="en">
<head>
    
    <meta charset="UTF-8" />
    <title>Admin - Internship Applications</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    
    <style>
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
        
        /* Color-coded status badges */
        .status-pending { background: linear-gradient(135deg, #ffc107, #ffb300); }
        .status-approved { background: linear-gradient(135deg, #28a745, #20c997); }
        .status-rejected { background: linear-gradient(135deg, #dc3545, #c82333); }
        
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
        
        /* Responsive design improvements */
        @media (max-width: 768px) {
            .admin-nav-btn {
                margin-bottom: 10px;
            }
            
            .stats-card {
                margin-bottom: 10px;
            }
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
        
        /* Card enhancements */
        .enhanced-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
        }
        
        .enhanced-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 25px rgba(0,0,0,0.12);
        }
    </style>
</head>
<body>
<div class="container py-4">
    <!-- Breadcrumb Navigation -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="../admin" class="text-decoration-none"><i class="fas fa-home me-1"></i>Admin Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page"><i class="fas fa-graduation-cap me-1"></i>Internship Management</li>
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
                            <i class="fas fa-graduation-cap me-2"></i>Internship Applications
                        </h1>
                        <p class="page-subtitle">Manage and review student internship applications</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="../admin" class="btn btn-outline-secondary btn-enhanced">
                            <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                        </a>
                        <a href="verified_list.php" class="btn btn-primary btn-enhanced">
                            <i class="fas fa-users me-1"></i>View Verified Applicants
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
                        <!-- Internship Management -->
                        <div class="col-md-3">
                            <a href="verified_list.php" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-users me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Verified Applicants</span>
                                <small class="text-muted">View approved students</small>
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
                        
                        <!-- Admin Dashboard -->
                        <div class="col-md-3">
                            <a href="../admin" class="btn btn-outline-success w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn">
                                <i class="fas fa-tachometer-alt me-2 mb-2" style="font-size: 1.5rem;"></i>
                                <span>Admin Dashboard</span>
                                <small class="text-muted">Main admin panel</small>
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
                                <div class="stats-number text-info"><?= $docs ? $docs->num_rows : 0 ?></div>
                                <div class="stats-label">Documents</div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="text-center p-3 stats-card">
                                <div class="stats-number text-secondary">Active</div>
                                <div class="stats-label">Period: <?= htmlspecialchars($active_period) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php
// Delete document
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $doc = $stmt->get_result()->fetch_assoc();

    if ($doc && file_exists("../uploads/" . $doc['file_path'])) {
        unlink("../uploads/" . $doc['file_path']);
    }

    $stmt = $conn->prepare("DELETE FROM general_forms WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    echo "<div class='alert alert-danger'>Document deleted.</div>";
}

// Update title or replace PDF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id'])) {
    $id = intval($_POST['edit_id']);
    $newTitle = trim($_POST['edit_title']);

    // Optional file replacement
    if (isset($_FILES['edit_file']) && $_FILES['edit_file']['error'] === 0) {
        $newFile = uniqid() . "_" . basename($_FILES['edit_file']['name']);
        $target = "../uploads/" . $newFile;

        if (move_uploaded_file($_FILES['edit_file']['tmp_name'], $target)) {
            // Delete old file
            $old = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
            $old->bind_param("i", $id);
            $old->execute();
            $oldFile = $old->get_result()->fetch_assoc();
            if ($oldFile && file_exists("../uploads/" . $oldFile['file_path'])) {
                unlink("../uploads/" . $oldFile['file_path']);
            }

            $stmt = $conn->prepare("UPDATE general_forms SET title = ?, file_path = ? WHERE id = ?");
            $stmt->bind_param("ssi", $newTitle, $newFile, $id);
        }
    } else {
        $stmt = $conn->prepare("UPDATE general_forms SET title = ? WHERE id = ?");
        $stmt->bind_param("si", $newTitle, $id);
    }

    $stmt->execute();
    echo "<div class='alert alert-success'>Document updated.</div>";
}

// Note: $docs variable is already fetched at the top of the file
?>

<!-- Add New Document Button -->
<div class="mb-4">
    <div class="row">
        <div class="col-md-3">
            <a href="#" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center py-3 admin-nav-btn" data-bs-toggle="modal" data-bs-target="#addDocumentModal">
                <i class="fas fa-file-pdf me-2 mb-2" style="font-size: 1.5rem;"></i>
                <span>Add New Document</span>
                <small class="text-muted">Upload PDF files</small>
            </a>
        </div>
    </div>
</div>

<!-- Document Management Table (No Download Column) -->
<table class="table table-bordered mt-4">
    <thead class="table-dark">
        <tr>
            <th>#</th>
            <th>Title</th>
            <th>Edit</th>
            <th>Delete</th>
        </tr>
    </thead>
    <tbody>
        <?php $i = 1; while ($row = $docs->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><?= htmlspecialchars($row['title']) ?></td>
                <td>
                    <form method="post" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                        <input type="hidden" name="edit_id" value="<?= $row['id'] ?>">
                        <input type="text" name="edit_title" class="form-control form-control-sm" value="<?= htmlspecialchars($row['title']) ?>" required>
                        <input type="file" name="edit_file" class="form-control form-control-sm" accept="application/pdf">
                        <button type="submit" class="btn btn-sm btn-warning">Update</button>
                    </form>
                </td>
                <td>
                    <a href="?delete=<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this document?')">Delete</a>
                </td>
            </tr>
        <?php endwhile; ?>
    </tbody>
    <style>
/* Match admin_dashboard "enhanced-table" look and behavior */
.fixed-header-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
}

.fixed-header-table thead th {
    background: linear-gradient(135deg, #343a40, #495057);
    color: #fff;
    border: none;
    padding: 15px 12px;
    font-weight: 600;
}

.fixed-header-table tbody tr {
    transition: all 0.2s ease;
}

.fixed-header-table tbody tr:hover {
    background-color: #f8f9fa;
    transform: scale(1.01);
}

.fixed-header-table td {
    padding: 12px;
    vertical-align: middle;
    border: 1px solid #dee2e6;
}

/* Scrollable body */
.table-body-scroll {
    max-height: 500px;
    overflow-y: auto;
    overflow-x: hidden;
    display: block;
    width: 100%;
    border: 1px solid #dee2e6;
    border-top: none;
}

.table-body-scroll table {
    width: 100%;
    table-layout: fixed;
    margin-bottom: 0;
    border-collapse: separate;
    border-spacing: 0;
}

/* Column width alignment similar to admin table */
.fixed-header-table th,
.table-body-scroll td {
    min-width: 120px;
    max-width: 220px;
    word-wrap: break-word;
}

/* Specific column widths */
/* 1: Row Number */
.fixed-header-table th:nth-child(1),
.table-body-scroll td:nth-child(1) {
    min-width: 80px;
    max-width: 100px;
    text-align: center;
}
/* 2: Email */
.fixed-header-table th:nth-child(2),
.table-body-scroll td:nth-child(2) {
    min-width: 200px;
    max-width: 260px;
}
/* 3: Passport */
.fixed-header-table th:nth-child(3),
.table-body-scroll td:nth-child(3) {
    min-width: 100px;
    max-width: 120px;
    text-align: center;
}
/* 4: Course */
.fixed-header-table th:nth-child(4),
.table-body-scroll td:nth-child(4) {
    min-width: 140px;
    max-width: 180px;
}
/* 5: Department */
.fixed-header-table th:nth-child(5),
.table-body-scroll td:nth-child(5) {
    min-width: 140px;
    max-width: 180px;
}
/* 6: Start Date */
.fixed-header-table th:nth-child(6),
.table-body-scroll td:nth-child(6) {
    min-width: 130px;
    max-width: 160px;
}
/* 7: End Date */
.fixed-header-table th:nth-child(7),
.table-body-scroll td:nth-child(7) {
    min-width: 130px;
    max-width: 160px;
}
/* 8: Status */
.fixed-header-table th:nth-child(8),
.table-body-scroll td:nth-child(8) {
    min-width: 110px;
    max-width: 130px;
    text-align: center;
}
/* 9: Document */
.fixed-header-table th:nth-child(9),
.table-body-scroll td:nth-child(9) {
    min-width: 130px;
    max-width: 160px;
    text-align: center;
}
/* 10: Actions */
.fixed-header-table th:nth-child(10) {
    width: 180px;
    min-width: 180px;
    max-width: 180px;
    text-align: center;
    padding: 12px 4px !important;
}
.table-body-scroll td:nth-child(10) {
    width: 180px;
    min-width: 180px;
    max-width: 180px;
    text-align: center;
    padding: 4px !important;
    overflow: visible;
}

/* Stack action buttons to avoid overlap, match admin sizing */
.table-body-scroll td:nth-child(10) form {
    display: block;
    margin: 2px 0;
}
.table-body-scroll td:nth-child(10) .btn {
    width: 100%;
    padding: 0.25rem 0.5rem;
    font-size: 0.85rem;
}

@media (max-width: 1200px) {
    .table-body-scroll td:nth-child(10) .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
    }
}
/* Passport image styling to match admin_dashboard */
.table-body-scroll td:nth-child(3) img {
    width: 60px;
    height: 60px;
    object-fit: cover;
    border-radius: 50% !important;
    box-shadow: 0 0 6px rgba(0,0,0,0.2);
}
    </style>

<h1 class="mb-4 text-center">Internship Applications</h1>

<!-- Table header -->
<table class="fixed-header-table">
    <thead>
        <tr>
            <th>#</th>
            <th>User Email</th>
            <th>Passport</th>
            <th>Course</th>
            <th>Department</th>
            <th>Start Date</th>
            <th>End Date</th>
            <th>Status</th>
            <th>Document</th>
            <th>Actions</th>
        </tr>
    </thead>
</table>

<!-- Scrollable table body -->
<div class="table-body-scroll">
    <table class="fixed-header-table">
        <tbody>
        <?php if ($result && $result->num_rows > 0): ?>
            <?php $i = 1; while($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= $i++ ?></td>
                    <td><?= htmlspecialchars($row['email']) ?></td>
                    <td>
                        <?php if (!empty($row['passport']) && file_exists("../uploads/passports/" . $row['passport'])): ?>
                            <img src="../uploads/passports/<?= htmlspecialchars($row['passport']) ?>" alt="Passport" width="60" height="60" style="border-radius: 6px; object-fit: cover;">
                        <?php else: ?>
                            <span class="text-muted">No Passport</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['course']) ?></td>
                    <td><?= htmlspecialchars($row['department']) ?></td>
                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['start_date']))) ?></td>
                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['end_date']))) ?></td>
                    <td>
                        <span class="badge 
                            <?= $row['status'] === 'approved' ? 'bg-success' : 
                                ($row['status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                            <?= ucfirst($row['status']) ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($row['attachment_pdf']) && file_exists(__DIR__ . "/../uploads/" . $row['attachment_pdf'])): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary view-document" 
                                data-doc-path="../uploads/<?= htmlspecialchars($row['attachment_pdf']) ?>">
                                <i class="fas fa-eye me-1"></i> View
                            </button>
                        <?php else: ?>
                            <span class="text-muted">No document</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['status'] === 'pending'): ?>
                        <form method="POST" style="display:inline-block;">
                            <input type="hidden" name="application_id" value="<?= $row['id'] ?>" />
                            <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                        </form>
                        <form method="POST" style="display:inline-block;">
                            <input type="hidden" name="application_id" value="<?= $row['id'] ?>" />
                            <button type="submit" name="action" value="reject" class="btn btn-sm btn-danger">Reject</button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this application?');">
                            <input type="hidden" name="application_id" value="<?= $row['id'] ?>" />
                            <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" class="text-center">No internship applications found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<script src="ajax-auto-reload.js"></script>

<div class="auto-reload" data-interval="10000" data-url="/my-dashboard-data">
    <h2>Live Metrics</h2>
    <p>Loading...</p>
</div>
</div>
<!-- Document Viewer Modal -->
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

<style>
/* Document Viewer Styles */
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Document Viewer Functionality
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
            const docName = 'Document';
            
            // Reset zoom and position
            currentZoom = 1;
            updateZoom();
            
            // Set document viewer content
            documentViewerLabel.textContent = docName;
            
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
        });
    });
    
    // Zoom functionality
    function updateZoom() {
        if (documentViewerFrame.contentDocument && documentViewerFrame.contentDocument.body) {
            documentViewerFrame.contentDocument.body.style.transform = `scale(${currentZoom})`;
            documentViewerFrame.contentDocument.body.style.transformOrigin = '0 0';
            documentViewerFrame.contentDocument.body.style.width = `${100/currentZoom}%`;
            documentViewerFrame.contentDocument.body.style.height = `${100/currentZoom}%`;
        }
    }
    
    zoomInBtn?.addEventListener('click', () => {
        currentZoom += ZOOM_STEP;
        updateZoom();
    });
    
    zoomOutBtn?.addEventListener('click', () => {
        if (currentZoom > ZOOM_STEP) {
            currentZoom -= ZOOM_STEP;
            updateZoom();
        }
    });
    
    zoomResetBtn?.addEventListener('click', () => {
        currentZoom = 1;
        updateZoom();
    });
    
    // Fullscreen functionality
    fullscreenBtn?.addEventListener('click', () => {
        if (!document.fullscreenElement) {
            modalContent.requestFullscreen().catch(err => {
                console.error(`Error attempting to enable fullscreen: ${err.message}`);
            });
        } else {
            document.exitFullscreen();
        }
    });
    
    // Make modal draggable
    modalHeader?.addEventListener('mousedown', (e) => {
        if (e.target.closest('button, a, input, select, textarea')) return;
        
        const modalDialog = modalContent.closest('.modal-dialog');
        const rect = modalContent.getBoundingClientRect();
        
        startX = e.clientX;
        startY = e.clientY;
        startLeft = parseInt(window.getComputedStyle(modalDialog).left, 10) || 0;
        startTop = parseInt(window.getComputedStyle(modalDialog).top, 10) || 0;
        
        isDragging = true;
        modalDialog.style.position = 'fixed';
        modalDialog.style.margin = '0';
        modalDialog.style.left = `${startLeft}px`;
        modalDialog.style.top = `${startTop}px`;
        
        e.preventDefault();
    });
    
    document.addEventListener('mousemove', (e) => {
        if (!isDragging) return;
        
        const modalDialog = modalContent.closest('.modal-dialog');
        const dx = e.clientX - startX;
        const dy = e.clientY - startY;
        
        modalDialog.style.left = `${startLeft + dx}px`;
        modalDialog.style.top = `${startTop + dy}px`;
    });
    
    document.addEventListener('mouseup', () => {
        isDragging = false;
    });
    
    // Make modal resizable
    const resizeHandle = document.querySelector('.resize-handle');
    resizeHandle?.addEventListener('mousedown', (e) => {
        e.preventDefault();
        e.stopPropagation();
        
        const modalDialog = modalContent.closest('.modal-dialog');
        const rect = modalDialog.getBoundingClientRect();
        
        startX = e.clientX;
        startY = e.clientY;
        startWidth = rect.width;
        startHeight = rect.height;
        
        document.addEventListener('mousemove', resize);
        document.addEventListener('mouseup', stopResize);
    });
    
    function resize(e) {
        const modalDialog = modalContent.closest('.modal-dialog');
        const newWidth = startWidth + (e.clientX - startX);
        const newHeight = startHeight + (e.clientY - startY);
        
        modalDialog.style.width = `${Math.max(300, newWidth)}px`;
        modalDialog.style.height = `${Math.max(200, newHeight)}px`;
    }
    
    function stopResize() {
        document.removeEventListener('mousemove', resize);
        document.removeEventListener('mouseup', stopResize);
    }
    
    // Reset modal position on close
    document.getElementById('documentViewerModal')?.addEventListener('hidden.bs.modal', function () {
        const modalDialog = modalContent.closest('.modal-dialog');
        modalDialog.style.position = '';
        modalDialog.style.margin = '';
        modalDialog.style.left = '';
        modalDialog.style.top = '';
        modalDialog.style.width = '';
        modalDialog.style.height = '';
        documentViewerFrame.src = '';
    });
});
</script>

</body>
</html>

<?php $conn->close(); ?>



<?php
include '../db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = isset($_POST['form_title']) ? trim($_POST['form_title']) : '';

    if (empty($title)) {
        $message = "⚠️ Please provide a title for the form.";
    } elseif (!isset($_FILES['medical_form']) || $_FILES['medical_form']['error'] !== 0) {
        $message = "⚠️ Please upload a valid PDF file.";
    } else {
        $targetDir = "../uploads/";
        $fileName = uniqid() . "_" . basename($_FILES["medical_form"]["name"]);
        $targetFile = $targetDir . $fileName;

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        if (move_uploaded_file($_FILES["medical_form"]["tmp_name"], $targetFile)) {
            $stmt = $conn->prepare("INSERT INTO general_forms (title, file_path) VALUES (?, ?)");
            $stmt->bind_param("ss", $title, $fileName);
            $stmt->execute();
            $message = "✅ PDF uploaded successfully.";
        } else {
            $message = "❌ Failed to upload file.";
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Upload Medical Form</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        body {
            padding: 2rem;
            position: relative;
        }
        .upload-button {
            position: absolute;
            top: 220px;
            right: 115px;
            z-index: 1050;
        }
        .btnn {
            width: 100%;
            color: gold;
            background-color: brown;
            border-radius: 29px;
              width: 100%;
            height: 48px;
            font-weight: 700;
            font-size: 1.125rem;
            border-radius: 0.75rem;
            background: linear-gradient(90deg, #1e3c72, #4ea1ff);
            border: none;
            transition: background 0.3s ease, transform 0.2s ease;
            box-shadow: 0 8px 20px rgb(78 161 255 / 0.5);
            user-select: none;
        }
        .btnn:hover {
            background: linear-gradient(90deg, #4ea1ff, #1e3c72);
            transform: scale(1.05);
            box-shadow: 0 12px 30px rgb(78 161 255 / 0.7);
            outline-offset: 3px;
            outline: 3px solid #1e3c72;
        }
        h5 {
             font-weight: 700;
            color: #1e3c72;
            margin-bottom: 1.75rem;
            text-align: center;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
            justify-content: center;
        }

        /* Form inputs */
        input.form-control {
            height: 48px;
            font-size: 1rem;
            border-radius: 0.625rem;
            border: 1.8px solid #ced4da;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        input.form-control:focus {
            border-color: #4ea1ff;
            box-shadow: 0 0 8px #4ea1ff88;
            outline: none;
        }

        .form-label {
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 1.75rem;
            text-align: center;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
            justify-content: center;
        }
        

    </style>
</head>
<body>



<!-- Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="uploadModalLabel">Upload General Form</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <?php if (isset($message)): ?>
                    <div class="alert alert-info p-2"><?= $message ?></div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="form_title" class="form-label">Form Title</label>
                        <input type="text" class="form-control" id="form_title" name="form_title" placeholder="e.g. Medical Form" required>
                    </div>

                    <div class="mb-3">
                        <label for="medical_form" class="form-label">Select PDF</label>
                        <input type="file" class="form-control" id="medical_form" name="medical_form" accept="application/pdf" required>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btnn btn-success">Upload</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
include '../db.php';

if (isset($_POST['set_periods'])) {
    $attachment = $_POST['active_attachment'];
    $internship = $_POST['active_internship'];

    $stmt1 = $conn->prepare("UPDATE settings SET setting_value=? WHERE setting_key='active_attachment_period'");
    $stmt1->bind_param("s", $attachment);
    $stmt1->execute();

    $stmt2 = $conn->prepare("UPDATE settings SET setting_value=? WHERE setting_key='active_internship_period'");
    $stmt2->bind_param("s", $internship);
    $stmt2->execute();

    echo "<div class='alert alert-success'>Periods updated successfully!</div>";
}
?>

<!-- Bootstrap 5 CSS & JS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Custom Button Position Using PX -->
<style>
    .top-right-btn {
        position: absolute;
        top: 125px;
        right: 120px;
        z-index: 1055;
    }
</style>

<!-- Trigger Button -->
<div class="top-right-btn">
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#periodModal">
        Set Active Periods
    </button>
</div>

<!-- Modal -->
<div class="modal fade" id="periodModal" tabindex="-1" aria-labelledby="periodModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="periodModalLabel">Set Active Periods</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="attachment" class="form-label">Attachment Period</label>
                        <input type="text" name="active_attachment" id="attachment" class="form-control" placeholder="e.g. June 2025" required>
                    </div>
                    <div class="mb-3">
                        <label for="internship" class="form-label">Internship Period</label>
                        <input type="text" name="active_internship" id="internship" class="form-control" placeholder="e.g. July 2025" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="set_periods" class="btn btn-success">Save Periods</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>


<script src="auto-reload.js"></script>

</body>
</html>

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
            <form method="post" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="new_title" class="form-label">Document Title</label>
                        <input type="text" class="form-control" id="new_title" name="new_title" required>
                    </div>
                    <div class="mb-3">
                        <label for="new_file" class="form-label">PDF File</label>
                        <input type="file" class="form-control" id="new_file" name="new_file" accept="application/pdf" required>
                        <div class="form-text">Only PDF files are accepted. Max size: 5MB</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Cancel
                    </button>
                    <button type="submit" name="add_document" class="btn btn-primary">
                        <i class="fas fa-upload me-1"></i>Upload Document
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php include '../includes/loading-spinner.php'; ?>
