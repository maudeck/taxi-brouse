<?php

declare(strict_types=1);

namespace App\Utils;

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class SmtpMailer implements EmailSender
{
    /** @var Config */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    public function send(string $to, string $subject, string $textBody, string $htmlBody): void
    {
        $host = trim((string) $this->config->get('smtp.host', ''));
        $from = trim((string) $this->config->get('smtp.from_address', ''));
        if ($host === '' || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('SMTP_HOST et SMTP_FROM_ADDRESS doivent être configurés.');
        }

        $mailer = new PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = $host;
            $mailer->Port = (int) $this->config->get('smtp.port', 587);
            $mailer->Timeout = 10;
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;

            $encryption = strtolower((string) $this->config->get('smtp.encryption', 'tls'));
            if ($encryption === 'tls') {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($encryption === 'ssl') {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption !== 'none') {
                throw new RuntimeException('SMTP_ENCRYPTION doit être tls, ssl ou none.');
            }

            $username = (string) $this->config->get('smtp.username', '');
            $password = (string) $this->config->get('smtp.password', '');
            $mailer->SMTPAuth = $username !== '';
            if ($mailer->SMTPAuth) {
                $mailer->Username = $username;
                $mailer->Password = $password;
            }

            $mailer->setFrom($from, (string) $this->config->get('smtp.from_name', 'Soavadia'));
            $mailer->addAddress($to);
            $mailer->Subject = $subject;
            $mailer->Body = $htmlBody;
            $mailer->AltBody = $textBody;
            $mailer->isHTML(true);
            $mailer->send();
        } catch (MailException $exception) {
            throw new RuntimeException('L’envoi du courriel par SMTP a échoué.', 0, $exception);
        }
    }
}
