<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('update_status.php');

include 'db.php';

// Load PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'stamp_pdf.php'; // PDF stamping logic


// ✅ Admin session check
if (!isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'unauthorized_access', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    header("Location: admin_login.php");
    exit();
}

// ✅ Handle approval/rejection
if (isset($_GET['id'], $_GET['status'])) {
    $id = intval($_GET['id']);
    $status = $_GET['status'];

    app_log_event('admin', 'status_update_attempt', [
        'admin_user' => $_SESSION['admin_user'],
        'application_id' => $id,
        'new_status' => $status
    ], 'INFO');

    if (in_array($status, ['approved', 'rejected'])) {
        // Fetch user & file info
        $stmt = $conn->prepare("
            SELECT a.user_id, u.name, u.email, a.document_path 
            FROM applications a 
            JOIN users u ON a.user_id = u.id 
            WHERE a.id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->bind_result($user_id, $applicant_name, $user_email, $document_path);
        $stmt->fetch();
        $stmt->close();

        // Update application status
        $stmt = $conn->prepare("UPDATE applications SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $id);
        $stmt->execute();
        $stmt->close();

        // Get reporting date
        $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
        $stmt->execute();
        $stmt->bind_result($reporting_date);
        $stmt->fetch();
        $stmt->close();
        $formatted_date = $reporting_date ? date("F j, Y", strtotime($reporting_date)) : "TBD";

        // Build email message
        $greeting = "Dear $applicant_name,\n\n";
        if ($status === 'approved') {
            $msg = $greeting .
                "Your attachment application has been approved. Kindly report on $formatted_date. You are required to report with the following:\n\n" .
                "• 2 copies of National ID\n" .
                "• 4 copies of your NITA form (signed by institution)\n" .
                "• A copy of your Insurance Letter\n\n" .
                "Gordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD";
        } else {
            $msg = $greeting .
                "We regret to inform you that your attachment application was rejected.\n" .
                "For more information, please contact HR.\n\nSony Sugar Company LTD";
        }

        // Save message to DB
        $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $msg);
        $stmt->execute();
        $stmt->close();

        // Stamp and prepare PDF (if approved)
        $attachmentPath = "";
        if ($status === 'approved' && !empty($document_path) && file_exists("uploads/$document_path")) {
            $originalFile = "uploads/$document_path";
            $stampedFile = "uploads/stamped_" . time() . "_" . basename($document_path);

            if (stampPDF($originalFile, $stampedFile)) {
                $attachmentPath = $stampedFile;
            }
        }

        // Send email with stamped PDF (if any)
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
            $mail->addAddress($user_email, $applicant_name);

            if (!empty($attachmentPath)) {
                $mail->addAttachment($attachmentPath, 'AttachmentApproval.pdf');
            }

            $mail->isHTML(true);
            $mail->Subject = 'Attachment Application ' . ucfirst($status);
            $mail->Body = nl2br(htmlspecialchars($msg));
            $mail->AltBody = $msg;

            $mail->send();

            // ✅ Delete stamped file after email sent
            if (!empty($attachmentPath) && file_exists($attachmentPath)) {
                unlink($attachmentPath);
            }

        } catch (Exception $e) {
            error_log("Email error: " . $mail->ErrorInfo);
            app_log_event('admin', 'email_send_failed', [
                'admin_user' => $_SESSION['admin_user'],
                'application_id' => $id,
                'user_email' => $user_email,
                'error' => $e->getMessage()
            ], 'ERROR');
        }

        // Log successful status update
        app_log_event('admin', 'status_update_success', [
            'admin_user' => $_SESSION['admin_user'],
            'application_id' => $id,
            'new_status' => $status,
            'user_email' => $user_email
        ], 'INFO');
    }
}

app_log_request_end('success');

// Redirect to dashboard
header("Location: admin_dashboard.php");
exit();
?>
