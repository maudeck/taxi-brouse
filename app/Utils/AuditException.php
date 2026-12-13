<?php

declare(strict_types=1);

namespace App\Utils;

/** Permet aux actions métier de distinguer une panne du journal de leurs conflits. */
class AuditException extends \RuntimeException
{
}
