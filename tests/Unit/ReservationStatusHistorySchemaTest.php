<?php

declare(strict_types=1);

namespace Tests\Unit;

use flight\database\SimplePdo;
use PDOException;
use PHPUnit\Framework\TestCase;

class ReservationStatusHistorySchemaTest extends TestCase
{
    /** @dataProvider installations */
    public function testHistoryStartsEmptyAndReinstallationPreservesIt(string $installation): void
    {
        $db = $this->database($installation);
        $this->assertSame([], $db->fetchAll('SELECT * FROM historique_statuts_reservation'));
        $db->runQuery('INSERT INTO historique_statuts_reservation
            (reservation_id, ancien_statut, nouveau_statut, utilisateur_id) VALUES (1, ?, ?, 1)', ['en_attente', 'validee']);
        $before = $db->fetchAll('SELECT * FROM historique_statuts_reservation');

        $db->exec($this->sql('schema.sql'));
        $db->exec($this->sql('migrations/20261213010000_create_reservation_status_history.sql'));

        $this->assertEquals($before, $db->fetchAll('SELECT * FROM historique_statuts_reservation'));
        $this->assertCount(9, $db->fetchAll('SELECT id FROM reservations'));
        $this->assertCount(9, $db->fetchAll('SELECT id FROM lignes_reservation'));
        $this->assertSame([], $db->fetchAll('PRAGMA foreign_key_check'));
    }

    /** @dataProvider invalidTransitions */
    public function testInvalidTransitionOrReferenceIsRejected(
        string $installation,
        string $from,
        string $to,
        int $reservation,
        ?int $actor
    ): void {
        $db = $this->database($installation);
        try {
            $db->runQuery('INSERT INTO historique_statuts_reservation
                (reservation_id, ancien_statut, nouveau_statut, utilisateur_id) VALUES (?, ?, ?, ?)',
                [$reservation, $from, $to, $actor]);
            $this->fail('Un historique incohérent doit être refusé.');
        } catch (PDOException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
        $this->assertSame([], $db->fetchAll('SELECT * FROM historique_statuts_reservation'));
    }

    /** @dataProvider installations */
    public function testReferencedActorAndReservationArePreserved(string $installation): void
    {
        $db = $this->database($installation);
        $db->exec("INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash)
                    VALUES (99, 'Auteur historique', 'historique@example.test', 'hash');
                   INSERT INTO reservations (id, client_id, cree_par_id) VALUES (99, 1, 1);
                   INSERT INTO historique_statuts_reservation (reservation_id, ancien_statut, nouveau_statut, utilisateur_id)
                    VALUES (99, 'en_attente', 'annulee', 99)");
        $db->exec('UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 99');
        foreach (['utilisateurs', 'reservations'] as $table) {
            try {
                $db->runQuery('DELETE FROM ' . $table . ' WHERE id = 99');
                $this->fail('Une référence de l’historique doit être conservée.');
            } catch (PDOException $exception) {
                $this->assertSame('23000', (string) $exception->getCode());
            }
            $this->assertNotNull($db->fetchRow('SELECT id FROM ' . $table . ' WHERE id = 99'));
        }
        $this->assertCount(1, $db->fetchAll('SELECT * FROM historique_statuts_reservation'));
    }

    /** @return array<string, array{string}> */
    public function installations(): array
    {
        return ['base neuve' => ['schema'], 'base existante' => ['migration']];
    }

    /** @return array<string, array{string, string, string, int, ?int}> */
    public function invalidTransitions(): array
    {
        $cases = [
            'statut identique' => ['en_attente', 'en_attente', 1, 1],
            'étape sautée' => ['en_attente', 'effectuee', 1, 1],
            'retour en attente' => ['validee', 'en_attente', 1, 1],
            'annulation terminale' => ['annulee', 'validee', 1, 1],
            'effectuée terminale' => ['effectuee', 'annulee', 1, 1],
            'statut inconnu' => ['en_attente', 'inconnu', 1, 1],
            'réservation inconnue' => ['en_attente', 'validee', 999, 1],
            'auteur inconnu' => ['en_attente', 'validee', 1, 999],
            'auteur absent' => ['en_attente', 'validee', 1, null],
        ];
        $result = [];
        foreach (['schema', 'migration'] as $installation) {
            foreach ($cases as $name => $case) {
                $result[$installation . ' : ' . $name] = [$installation, $case[0], $case[1], $case[2], $case[3]];
            }
        }
        return $result;
    }

    private function database(string $installation): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec($this->sql('schema.sql'));
        $db->exec($this->sql('seed.sql'));
        if ($installation === 'migration') {
            $db->exec('DROP TABLE historique_statuts_reservation');
            $db->exec($this->sql('migrations/20261213010000_create_reservation_status_history.sql'));
        }
        return $db;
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
