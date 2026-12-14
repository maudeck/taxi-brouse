<?php

declare(strict_types=1);

namespace App\Utils;

interface EmailSender
{
    public function send(string $to, string $subject, string $textBody, string $htmlBody): void;
}
