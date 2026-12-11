<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\DepartureController;
use App\Utils\Auth;
use App\Utils\Config;
use DateTimeImmutable;
use DateTimeZone;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DepartureControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec(
            'CREATE TABLE trajets (
                id INTEGER PRIMARY KEY,
                ville_depart TEXT NOT NULL,
                ville_arrivee TEXT NOT NULL,
                duree_minutes INTEGER NOT NULL,
                deleted_at TEXT DEFAULT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE vehicules (
                id INTEGER PRIMARY KEY,
                immatriculation TEXT NOT NULL,
                modele TEXT NOT NULL,
                nombre_places INTEGER NOT NULL,
                deleted_at TEXT DEFAULT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE chauffeurs (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                deleted_at TEXT DEFAULT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE departs (
                id INTEGER PRIMARY KEY,
                trajet_id INTEGER NOT NULL,
                vehicule_id INTEGER NOT NULL,
                chauffeur_id INTEGER NOT NULL,
                date_depart TEXT NOT NULL,
                date_arrivee_prevue TEXT NOT NULL,
                prix_place_ariary INTEGER NOT NULL,
                capacite INTEGER NOT NULL,
                statut TEXT NOT NULL DEFAULT \'programme\',
                deleted_at TEXT DEFAULT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE reservations (
                id INTEGER PRIMARY KEY,
                statut TEXT NOT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE lignes_reservation (
                id INTEGER PRIMARY KEY,
                reservation_id INTEGER NOT NULL,
                depart_id INTEGER NOT NULL,
                nombre_places INTEGER NOT NULL
            )'
        );
        $this->db->runQuery(
            'INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES (1, ?, ?, ?)',
            ['Antsirabe', 'Antananarivo', 240]
        );
        $this->db->runQuery(
            'INSERT INTO vehicules (id, immatriculation, modele, nombre_places) VALUES (1, ?, ?, ?)',
            ['DEMO-01', 'Toyota Hiace', 15]
        );
        $this->db->runQuery(
            'INSERT INTO chauffeurs (id, nom) VALUES (1, ?)',
            ['Rado']
        );
        $this->insertDeparture();
    }

    public function testIndexRendersAvailableUpcomingDepartures(): void
    {
        $this->reserve(2, 'validee');
        $app = $this->app();
        $app->expects($this->once())
            ->method('render')
            ->with(
                'departures/index',
                $this->callback(static function (array $data): bool {
                    return count($data['departures']) === 1
                        && (int) $data['departures'][0]['places_reservees'] === 2;
                })
            );

        $this->controller($app)->index();
    }

    public function testShowCalculatesAvailableSeats(): void
    {
        $this->reserve(3, 'en_attente');
        $app = $this->app();
        $app->expects($this->once())
            ->method('render')
            ->with(
                'departures/show',
                $this->callback(static function (array $data): bool {
                    return $data['places_disponibles'] === 12
                        && $data['departure']['ville_depart'] === 'Antsirabe';
                })
            );

        $this->controller($app)->show(1);
    }

    public function testShowRenders404ForUnknownDeparture(): void
    {
        $app = $this->app();
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(404);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with('departures/not_found', []);

        $this->controller($app)->show(404);
    }

    public function testStoreRejectsCapacityAboveVehicleSeatCount(): void
    {
        $data = [
            'csrf_token' => 'valid-token',
            'trajet_id' => '1',
            'vehicule_id' => '1',
            'chauffeur_id' => '1',
            'date_depart' => $this->futureDate('+3 days'),
            'date_arrivee_prevue' => $this->futureDate('+3 days +4 hours'),
            'prix_place_ariary' => '30000',
            'capacite' => '20',
        ];
        $app = $this->app($data);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(422);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'departures/form',
                $this->callback(static function (array $viewData): bool {
                    return isset($viewData['errors']['capacite'])
                        && $viewData['values']['capacite'] === '20';
                })
            );

        $this->controller($app)->store();
        $count = $this->db->fetchRow('SELECT COUNT(*) AS total FROM departs');
        $this->assertNotNull($count);
        $this->assertSame(1, (int) $count['total']);
    }

    public function testStoreCreatesDepartureWithValidatedValues(): void
    {
        $data = [
            'csrf_token' => 'valid-token',
            'trajet_id' => '1',
            'vehicule_id' => '1',
            'chauffeur_id' => '1',
            'date_depart' => $this->futureDate('+4 days'),
            'date_arrivee_prevue' => $this->futureDate('+4 days +4 hours'),
            'prix_place_ariary' => '28000',
            'capacite' => '12',
        ];
        $app = $this->app($data);
        $app->expects($this->once())->method('redirect')->with('/departs/2', 303);

        $this->controller($app)->store();

        $departure = $this->db->fetchRow(
            'SELECT prix_place_ariary, capacite FROM departs WHERE id = ?',
            [2]
        );
        $this->assertNotNull($departure);
        $this->assertSame(28000, (int) $departure['prix_place_ariary']);
        $this->assertSame(12, (int) $departure['capacite']);
    }

    public function testUpdateChangesDepartureAfterValidation(): void
    {
        $data = [
            'csrf_token' => 'valid-token',
            'trajet_id' => '1',
            'vehicule_id' => '1',
            'chauffeur_id' => '1',
            'date_depart' => $this->futureDate('+2 days'),
            'date_arrivee_prevue' => $this->futureDate('+2 days +4 hours'),
            'prix_place_ariary' => '32000',
            'capacite' => '10',
        ];
        $app = $this->app($data);
        $app->expects($this->once())->method('redirect')->with('/departs/1', 303);

        $this->controller($app)->update(1);

        $departure = $this->db->fetchRow(
            'SELECT prix_place_ariary, capacite FROM departs WHERE id = ?',
            [1]
        );
        $this->assertNotNull($departure);
        $this->assertSame(32000, (int) $departure['prix_place_ariary']);
        $this->assertSame(10, (int) $departure['capacite']);
    }

    public function testUpdateRejectsCapacityBelowReservedSeats(): void
    {
        $this->reserve(3, 'validee');
        $app = $this->app([
            'csrf_token' => 'valid-token',
            'trajet_id' => '1',
            'vehicule_id' => '1',
            'chauffeur_id' => '1',
            'date_depart' => $this->futureDate('+2 days'),
            'date_arrivee_prevue' => $this->futureDate('+2 days +4 hours'),
            'prix_place_ariary' => '32000',
            'capacite' => '2',
        ]);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(422);
        $app->method('response')->willReturn($response);

        $this->controller($app)->update(1);

        $departure = $this->db->fetchRow('SELECT capacite FROM departs WHERE id = ?', [1]);
        $this->assertNotNull($departure);
        $this->assertSame(15, (int) $departure['capacite']);
    }

    private function reserve(int $seats, string $status): void
    {
        $this->db->runQuery('INSERT INTO reservations (statut) VALUES (?)', [$status]);
        $this->db->runQuery(
            'INSERT INTO lignes_reservation (reservation_id, depart_id, nombre_places) VALUES (?, 1, ?)',
            [(int) $this->db->lastInsertId(), $seats]
        );
    }

    private function insertDeparture(): void
    {
        $start = $this->futureDate('+2 days');
        $end = $this->futureDate('+2 days +4 hours');
        $this->db->runQuery(
            'INSERT INTO departs
                (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                 date_arrivee_prevue, prix_place_ariary, capacite)
             VALUES (1, 1, 1, 1, ?, ?, 30000, 15)',
            [
                str_replace('T', ' ', $start) . ':00',
                str_replace('T', ' ', $end) . ':00',
            ]
        );
    }

    private function futureDate(string $relative): string
    {
        return (new DateTimeImmutable($relative, new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i');
    }

    /**
     * @param array<string, mixed> $data
     * @return Engine&MockObject
     */
    private function app(array $data = []): Engine
    {
        $request = $this->getMockBuilder(Request::class)
            ->disableOriginalConstructor()
            ->getMock();
        $request->data = new Collection($data);
        $request->query = new Collection([]);

        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function controller(Engine $app): DepartureController
    {
        $session = new Session([
            'start_session' => false,
            'test_mode' => true,
        ]);
        $session->set('auth_csrf_token', 'valid-token');

        return new DepartureController(
            $app,
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']])
        );
    }
}
