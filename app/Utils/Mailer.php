<?php

declare(strict_types=1);

namespace App\Utils;

use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    public function envoyer(
        string $email,
        string $sujet,
        string $message
    ): void {
        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host = '127.0.0.1';
        $mail->Port = 1025;
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom('support@helpdesk.local', 'HelpDesk');
        $mail->addAddress($email);

        $mail->Subject = $sujet;
        $mail->Body = $message;

        $mail->send();
    }
}