<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

function sendFirewallAlert($to, $subject, $messageBody) {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'otienobrian029@gmail.com'; // Replace with your Gmail
        $mail->Password   = 'dwuunoftzkodeome';        // Gmail App Password (not main password)
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;
        $mail->setFrom('otienobrian029@gmail.com', 'Firewall');
        $mail->addAddress($to);

        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body    = $messageBody;

        $mail->send();
    } catch (Exception $e) {
        error_log("Email failed: {$mail->ErrorInfo}");
    }
}
?>
