<?php

declare(strict_types=1);

namespace Tests\Unit;

use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class ReservationSeatsMigrationTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->db->exec(
            "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash) VALUES
                (1, 'Client un', 'one@example.test', 'x'),
                (2, 'Client deux', 'two@example.test', 'x'),
                (3, 'Client annulé', 'cancelled@example.test', 'x');
             INSERT INTO clients (id, nom, telephone) VALUES
                (1, 'Client un', '0340000001'),
                (2, 'Client deux', '0340000002'),
                (3, 'Client annulé', '0340000003');
             INSERT INTO chauffeurs (id, nom, telephone, numero_permis)
                VALUES (1, 'Chauffeur', '0320000001', 'TEST-001');
             INSERT INTO vehicules (id, immatriculation, modele, nombre_places)
                VALUES (1, 'TEST-001', 'Minibus', 10);
             INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes)
                VALUES (1, 'Tana', 'Antsirabe', 240);
             INSERT INTO departs
                (id, trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue, prix_place_ariary, capacite)
                VALUES (1, 1, 1, 1, datetime('now', '+1 day'), datetime('now', '+2 days'), 30000, 10);
             INSERT INTO reservations (id, client_id, cree_par_id, statut) VALUES
                (1, 1, 1, 'en_attente'),
                (2, 2, 2, 'validee'),
                (3, 3, 3, 'annulee');
             INSERT INTO lignes_reservation
                (reservation_id, depart_id, nombre_places, prix_unitaire_ariary) VALUES
                (1, 1, 2, 30000),
                (2, 1, 1, 30000),
                (3, 1, 1, 30000);"
        );
    }

    public function testMigrationAssignsDistinctSeatsToActiveReservationsAndCanBeRerun(): void
    {
        $this->db->exec('DROP INDEX idx_sieges_reservation; DROP TABLE sieges_reservation');
        $migration = (string) file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261209000000_add_reservation_seats.sql'
        );
        $this->db->exec($migration);
        $this->db->exec($migration);

        $rows = $this->db->fetchAll(
            'SELECT reservation_id, depart_id, numero_place
             FROM sieges_reservation
             ORDER BY depart_id, numero_place'
        );
        $actual = [];
        foreach ($rows as $row) {
            $actual[] = [(int) $row['reservation_id'], (int) $row['depart_id'], (int) $row['numero_place']];
        }

        self::assertSame([[1, 1, 1], [1, 1, 2], [2, 1, 3]], $actual);
    }

    public function testSeatNumbersAreUniqueForEachDeparture(): void
    {
        $this->db->runQuery(
            'INSERT INTO sieges_reservation (reservation_id, depart_id, numero_place)
             VALUES (1, 1, 1)'
        );

        $this->expectException(\PDOException::class);
        $this->db->runQuery(
            'INSERT INTO sieges_reservation (reservation_id, depart_id, numero_place)
             VALUES (2, 1, 1)'
        );
    }

    public function testFreshDemoSeedIncludesSeatsAndLeavesCancelledReservationsUnassigned(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/seed.sql'));

        $activeSeats = $db->fetchRow('SELECT COUNT(*) AS total FROM sieges_reservation');
        $cancelledSeats = $db->fetchRow(
            'SELECT COUNT(*) AS total
             FROM sieges_reservation s
             INNER JOIN reservations r ON r.id = s.reservation_id
             WHERE r.statut = \'annulee\''
        );

        if ($activeSeats === null || $cancelledSeats === null) {
            self::fail('Les résultats de comptage des sièges sont absents.');
        }

        self::assertSame(17, (int) $activeSeats['total']);
        self::assertSame(0, (int) $cancelledSeats['total']);
    }
}
