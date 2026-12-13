<?php

declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;

class AuditLogSchemaTest extends TestCase
{
    /** @dataProvider installationPaths */
    public function testKnownAndAnonymousActorsCanBeRecorded(string $installation): void
    {
        $db = $this->database($installation);
        $db->exec("INSERT INTO journal_actions (action) VALUES ('auth.login_failed')");
        $db->exec("INSERT INTO journal_actions (action, utilisateur_id, entite_type, entite_id)
                   VALUES ('account.role_changed', 1, 'utilisateur', 2)");
        $db->exec('UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');

        $rows = $this->query($db, 'SELECT utilisateur_id, created_at FROM journal_actions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(2, $rows);
        $this->assertNull($rows[0]['utilisateur_id']);
        $this->assertSame(1, (int) $rows[1]['utilisateur_id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $rows[0]['created_at']);
        $this->assertSame(2, (int) $this->query($db, 'SELECT COUNT(*) FROM journal_actions')->fetchColumn());
    }

    /** @dataProvider installationPaths */
    public function testDeletingTheTargetPreservesItsAuditReference(string $installation): void
    {
        $db = $this->database($installation);
        $db->exec("INSERT INTO journal_actions (action, utilisateur_id, entite_type, entite_id)
                   VALUES ('client.deleted', 1, 'client', 12)");
        $db->exec('DELETE FROM clients WHERE id = 12');

        $this->assertSame(0, (int) $this->query($db, 'SELECT COUNT(*) FROM clients WHERE id = 12')->fetchColumn());
        $this->assertSame(12, (int) $this->query($db, 'SELECT entite_id FROM journal_actions')->fetchColumn());
        $this->assertSame([], $this->query($db, 'PRAGMA foreign_key_check')->fetchAll());
    }

    /** @dataProvider installationPaths */
    public function testRecordedActorCannotBePermanentlyDeleted(string $installation): void
    {
        $db = $this->database($installation);
        $db->exec("INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash)
                   SELECT 99, 'Acteur du journal', 'audit@example.test', mot_de_passe_hash
                   FROM utilisateurs WHERE id = 1");
        $db->exec("INSERT INTO journal_actions (action, utilisateur_id) VALUES ('auth.login_failed', 99)");

        try {
            $db->exec('DELETE FROM utilisateurs WHERE id = 99');
            $this->fail('Un acteur référencé dans le journal doit être conservé.');
        } catch (PDOException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }

        $this->assertSame(1, (int) $this->query($db, 'SELECT COUNT(*) FROM utilisateurs WHERE id = 99')->fetchColumn());
        $this->assertSame(99, (int) $this->query($db, 'SELECT utilisateur_id FROM journal_actions')->fetchColumn());
    }

    /** @dataProvider invalidEvents */
    public function testInvalidEventIsRejectedWithoutWriting(
        string $installation,
        string $action,
        ?int $actor,
        ?string $type,
        ?int $target
    ): void {
        $db = $this->database($installation);
        $statement = $db->prepare(
            'INSERT INTO journal_actions (action, utilisateur_id, entite_type, entite_id) VALUES (?, ?, ?, ?)'
        );

        try {
            $statement->execute([$action, $actor, $type, $target]);
            $this->fail('Un événement incohérent doit être refusé.');
        } catch (PDOException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }

        $this->assertSame(0, (int) $this->query($db, 'SELECT COUNT(*) FROM journal_actions')->fetchColumn());
    }

    /** @dataProvider installationPaths */
    public function testReapplyingSchemaAndMigrationPreservesEventsAndBusinessData(string $installation): void
    {
        $db = $this->database($installation);
        $db->exec("INSERT INTO journal_actions (action, utilisateur_id) VALUES ('auth.login_failed', 1)");
        $db->exec($this->sql('schema.sql'));
        $db->exec($this->sql('migrations/20261213000000_create_journal_actions.sql'));

        $this->assertSame(1, (int) $this->query($db, 'SELECT COUNT(*) FROM journal_actions')->fetchColumn());
        $this->assertSame(9, (int) $this->query($db, 'SELECT COUNT(*) FROM reservations')->fetchColumn());
        $this->assertSame(9, (int) $this->query($db, 'SELECT COUNT(*) FROM lignes_reservation')->fetchColumn());
        $this->assertSame(12, (int) $this->query($db, 'SELECT COUNT(*) FROM clients')->fetchColumn());
        $this->assertSame('ok', $this->query($db, 'PRAGMA integrity_check')->fetchColumn());
    }

    /** @return array<string, array{string}> */
    public function installationPaths(): array
    {
        return ['base neuve' => ['schema'], 'base existante' => ['migration']];
    }

    /** @return array<string, array{string, string, ?int, ?string, ?int}> */
    public function invalidEvents(): array
    {
        $cases = [
            'action vide' => ['', null, null, null],
            'action blanche' => ['   ', null, null, null],
            'action trop longue' => [str_repeat('a', 101), null, null, null],
            'acteur inexistant' => ['auth.login_failed', 999, null, null],
            'type sans cible' => ['client.deleted', 1, 'client', null],
            'cible sans type' => ['client.deleted', 1, null, 12],
            'type inconnu' => ['client.deleted', 1, 'inconnu', 12],
            'cible nulle' => ['client.deleted', 1, 'client', 0],
            'cible négative' => ['client.deleted', 1, 'client', -1],
        ];
        $result = [];
        foreach (['schema', 'migration'] as $installation) {
            foreach ($cases as $name => $values) {
                $result[$installation . ' : ' . $name] = [$installation, $values[0], $values[1], $values[2], $values[3]];
            }
        }

        return $result;
    }

    private function database(string $installation): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec($this->sql('schema.sql'));
        $db->exec($this->sql('seed.sql'));
        if ($installation === 'migration') {
            // Représente une base métier peuplée avant l'ajout du journal.
            $db->exec('DROP TABLE journal_actions');
            $db->exec($this->sql('migrations/20261213000000_create_journal_actions.sql'));
        }

        return $db;
    }

    private function query(PDO $db, string $sql): PDOStatement
    {
        $statement = $db->query($sql);
        if ($statement === false) {
            throw new \RuntimeException('La requête de contrôle a échoué.');
        }

        return $statement;
    }

    private function sql(string $path): string
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        if ($sql === false) {
            throw new \RuntimeException('Fichier SQL introuvable : ' . $path);
        }

        return $sql;
    }
}
