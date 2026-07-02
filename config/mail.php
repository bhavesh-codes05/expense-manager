<?php
// Email configuration using PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . "/../vendor/PHPMailer/src/Exception.php";
require __DIR__ . "/../vendor/PHPMailer/src/PHPMailer.php";
require __DIR__ . "/../vendor/PHPMailer/src/SMTP.php";

function sendMail($email, $subject, $message) {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;

        // TODO: Replace with your Gmail + App Password
        $mail->Username   = 'enter your email here';
        $mail->Password   = 'set your app password here';

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('enter your email here', 'Expense Manager');
        $mail->addAddress($email);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;

        return $mail->send();
    } catch (Exception $e) {
        // You can log error: $e->getMessage()
        return false;
    }
}
?>
