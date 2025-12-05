<?php
session_start();
require_once __DIR__ . '/../logger.php';
app_log_request_start('update_status.php');

include '../db.php';
require_once __DIR__ . '/../includes/sms_sender.php';

// Load PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';
require 'stamp_pdf.php'; // PDF stamping logic


// ✅ Admin session check
if (!isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'unauthorized_access', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    header("Location: ../admin_login.php");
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
        // Fetch user & file info with phone number from users table
        $stmt = $conn->prepare("
            SELECT a.user_id, u.name, u.email, u.phone, a.document_path 
            FROM applications a 
            JOIN users u ON a.user_id = u.id 
            WHERE a.id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->bind_result($user_id, $applicant_name, $user_email, $phone, $document_path);
        $stmt->fetch();
        $stmt->close();
        
        // Log the retrieved data for debugging
        error_log("User data - ID: $user_id, Name: $applicant_name, Email: $user_email, Phone: $phone_number");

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

        // Build message
        $greeting = "Dear $applicant_name,\n\n";
        if ($status === 'approved') {
            $fullMessage = $greeting .
                "Your attachment application has been approved. Kindly report on $formatted_date. You are required to report with the following:\n\n" .
                "• 2 copies of National ID\n" .
                "• 4 copies of your NITA form (signed by institution)\n" .
                "• A copy of your Insurance Letter\n\n" .
                "Gordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD";
            
            // Create SMS version without bullet points
            $smsMessage = $greeting .
                "Your attachment application has been approved. Kindly report on $formatted_date. You are required to report with the following:\n\n" .
                "2 copies of National ID\n" .
                "4 copies of your NITA form (signed by institution)\n" .
                "A copy of your Insurance Letter\n\n" .
                "Gordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD";
        } else {
            $fullMessage = $greeting .
                "We regret to inform you that your attachment application was rejected.\n" .
                "For more information, please contact HR.\n\nSony Sugar Company LTD";
                
            // Create SMS version without bullet points
            $smsMessage = $fullMessage;
        }

        // Log the exact message that will be sent via SMS
        error_log("=== Original SMS Message ===\n" . $fullMessage);
        
        // Save message to DB
        $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $fullMessage);
        $stmt->execute();
        $stmt->close();
        
        // Send SMS notification
        error_log("Preparing to send SMS. Phone number: " . ($phone ?? 'Not provided') . ", Message length: " . strlen($smsMessage));
        error_log("SMS Message to be sent:\n" . $smsMessage);
        if (!empty($phone)) {
            try {
                // Format phone number if needed (ensure it's in 2547XXXXXXXX format)
                $formattedPhone = $phone;
                
                // Remove any spaces, dashes, or plus signs
                $formattedPhone = preg_replace('/[^0-9]/', '', $formattedPhone);
                
                // Convert 07 to 2547 if needed
                if (strlen($formattedPhone) == 10 && $formattedPhone[0] == '0') {
                    $formattedPhone = '254' . substr($formattedPhone, 1);
                }
                
                // Ensure it starts with 254
                if (strlen($formattedPhone) == 9) {
                    $formattedPhone = '254' . $formattedPhone;
                }
                
                error_log("Attempting to send SMS to formatted number: " . $formattedPhone);
                
                error_log("Creating SMSSender instance and sending SMS to: $formattedPhone");
                $smsSender = new SMSSender();
                $smsResult = $smsSender->sendSMS($formattedPhone, $smsMessage);
                error_log("SMS sending result: " . json_encode($smsResult));
                
                // Check if SMS was sent successfully
                $smsSuccess = is_array($smsResult) && 
                             (($smsResult['status_desc'] ?? '') === 'Sent' || 
                              ($smsResult['success'] ?? false) === true);
                
                // Log SMS sending attempt
                app_log_event('admin', 'sms_notification_sent', [
                    'admin_user' => $_SESSION['admin_user'],
                    'application_id' => $id,
                    'phone_number' => $formattedPhone,
                    'message' => $smsMessage,
                    'success' => $smsSuccess ? 1 : 0,
                    'raw_response' => json_encode($smsResult),
                    'error' => $smsResult['error'] ?? null
                ], $smsSuccess ? 'INFO' : 'ERROR');
                
                if ($smsResult === false) {
                    error_log("Failed to send SMS to $formattedPhone. Check error logs for details.");
                } else {
                    error_log("SMS sent successfully to $formattedPhone. Response: " . json_encode($smsResult));
                }
                
            } catch (Exception $e) {
                error_log("Exception while sending SMS: " . $e->getMessage());
                app_log_event('admin', 'sms_send_exception', [
                    'error' => $e->getMessage(),
                    'phone_number' => $phone
                ], 'ERROR');
            }
        } else {
            error_log("No phone number found for application ID: $id. User ID: $user_id, Email: $user_email, Name: $applicant_name");
        }

        // Stamp and prepare PDF (if approved)
        $attachmentPath = "";
        if ($status === 'approved' && !empty($document_path) && file_exists("../uploads/$document_path")) {
            $originalFile = "../uploads/$document_path";
            $stampedFile = "../uploads/stamped_" . time() . "_" . basename($document_path);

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
            $mail->Body = nl2br(htmlspecialchars($fullMessage));
            $mail->AltBody = $fullMessage;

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
header("Location: ../admin");
exit();
?>
