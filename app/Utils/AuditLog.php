<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

final class AuditLog
{
    /**
     * @param array<string, scalar|null> $details
     */
    public static function record(
        SimplePdo $db,
        ?int $actorId,
        string $action,
        string $targetType,
        ?int $targetId = null,
        array $details = []
    ): void {
        $encodedDetails = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $db->runQuery(
            'INSERT INTO audit_log (actor_id, action, target_type, target_id, details)
             VALUES (?, ?, ?, ?, ?)',
            [$actorId, $action, $targetType, $targetId, $encodedDetails]
        );
    }
}
