<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

// Collect form data
$to      = $_POST['to'] ?? '';
$subject = $_POST['subject'] ?? '';
$message = $_POST['message'] ?? '';

$mail = new PHPMailer(true);

try {
    // SMTP config for Mailjet
    $mail->isSMTP();
    $mail->Host       = 'in-v3.mailjet.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = '579c694ef6dcf17c9e423f6de4f037b2';     // Mailjet API Key
    $mail->Password   = '76174d7e7be936b7810f146baa012cd5';     // Mailjet Secret
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;

    // Sender and recipient
    $mail->setFrom('otienobrian029@gmail.com', 'Brian Onyango'); // Must be verified in Mailjet
    $mail->addAddress($to);

    // Email content
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = nl2br($message);
    $mail->AltBody = strip_tags($message);

    // Optional attachment
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['attachment']['tmp_name'];
        $fileName    = $_FILES['attachment']['name'];
        $fileSize    = $_FILES['attachment']['size'];

        // Reject files over 7MB
        if ($fileSize > 7 * 1024 * 1024) { // 7 MB
            throw new Exception("File too large. Maximum allowed size is 7 MB.");
        }

        // Attach file
        $mail->addAttachment($fileTmpPath, $fileName);
    }

    // Send the email
    $mail->send();
    echo "<h3 style='color:green;'>✅ Email sent successfully using Mailjet!</h3>";
} catch (Exception $e) {
    echo "<h3 style='color:red;'>❌ Error: {$mail->ErrorInfo}<br>{$e->getMessage()}</h3>";
}
?>
