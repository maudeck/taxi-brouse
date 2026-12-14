<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use PDOException;

/** Écriture d'événements définis par le serveur, sans contenu de formulaire. */
class AuditLogger
{
    public const LOGIN_FAILED = 'auth.login_failed';
    public const PERMANENTLY_DELETED = 'entity.permanently_deleted';
    public const ARCHIVED = 'entity.archived';
    public const RESTORED = 'entity.restored';
    public const ROLE_CHANGED = 'account.role_changed';

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** Aucun acteur n'est authentifié ; ne pas identifier le compte essayé. */
    public function loginFailed(): void
    {
        $this->append(self::LOGIN_FAILED, null, null, null);
    }

    /** À appeler dans la transaction de suppression, avec l'acteur authentifié. */
    public function permanentlyDeleted(string $type, int $targetId, int $actorId): void
    {
        $this->append(self::PERMANENTLY_DELETED, $actorId, $type, $targetId);
    }

    /** À appeler dans la transaction d'archivage, avec l'acteur authentifié. */
    public function archived(string $type, int $targetId, int $actorId): void
    {
        $this->append(self::ARCHIVED, $actorId, $type, $targetId);
    }

    /** À appeler dans la transaction de restauration, avec l'acteur authentifié. */
    public function restored(string $type, int $targetId, int $actorId): void
    {
        $this->append(self::RESTORED, $actorId, $type, $targetId);
    }

    /** À appeler dans la transaction de changement de rôle. */
    public function roleChanged(int $targetId, int $actorId): void
    {
        $this->append(self::ROLE_CHANGED, $actorId, 'utilisateur', $targetId);
    }

    private function append(string $action, ?int $actorId, ?string $type, ?int $targetId): void
    {
        try {
            $this->db->runQuery(
                'INSERT INTO journal_actions (action, utilisateur_id, entite_type, entite_id) VALUES (?, ?, ?, ?)',
                [$action, $actorId, $type, $targetId]
            );
        } catch (PDOException $exception) {
            throw new AuditException('Le journal est indisponible.', 0, $exception);
        }
    }
}
