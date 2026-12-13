<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/** Écriture d'événements définis par le serveur, sans contenu de formulaire. */
class AuditLogger
{
    public const LOGIN_FAILED = 'auth.login_failed';

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** Aucun acteur n'est authentifié ; ne pas identifier le compte essayé. */
    public function loginFailed(): void
    {
        $this->db->runQuery(
            'INSERT INTO journal_actions (action) VALUES (?)',
            [self::LOGIN_FAILED]
        );
    }
}
