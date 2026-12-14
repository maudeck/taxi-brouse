<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\DepartureController;
use App\Utils\Auth;
use App\Utils\AuditLogger;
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
        $this->db->exec('CREATE TABLE account_email_status (user_id INTEGER PRIMARY KEY, email_verified_at TEXT)');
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
        $this->db->exec(
            "CREATE TABLE audit_log (
                id INTEGER PRIMARY KEY,
                actor_id INTEGER,
                action TEXT NOT NULL,
                target_type TEXT NOT NULL,
                target_id INTEGER,
                details TEXT NOT NULL DEFAULT '{}',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $this->db->runQuery(
            'INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES (1, ?, ?, ?)',
            ['Antsirabe', 'Antananarivo', 240]
        );
        $this->db->runQuery(
            'INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES (2, ?, ?, ?)',
            ['Antananarivo', 'Fianarantsoa', 360]
        );
        $this->db->runQuery(
            'INSERT INTO vehicules (id, immatriculation, modele, nombre_places) VALUES (1, ?, ?, ?)',
            ['DEMO-01', 'Toyota Hiace', 15]
        );
        $this->db->runQuery(
            'INSERT INTO chauffeurs (id, nom) VALUES (1, ?)',
            ['Rado']
        );
        $this->db->exec("CREATE TABLE utilisateurs (id INTEGER PRIMARY KEY, nom TEXT, email TEXT, role TEXT, deleted_at TEXT);
                         INSERT INTO utilisateurs (id, nom, email, role) VALUES (1, 'Gestion', 'g@example.test', 'gestionnaire')");
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/migrations/20261213000000_create_journal_actions.sql'));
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

    public function testIndexFiltersRouteDateAndAvailability(): void
    {
        $this->addUpcomingDeparture(2, 2, '+4 days', 42000, 2);
        $this->reserve(2, 'validee', 2);
        $app = $this->app([], [
            'q' => 'Fianarantsoa',
            'date_from' => (new DateTimeImmutable('+3 days'))->format('Y-m-d'),
            'date_to' => (new DateTimeImmutable('+5 days'))->format('Y-m-d'),
            'availability' => 'full',
            'sort' => 'price',
            'direction' => 'desc',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'departures/index',
                $this->callback(static function (array $data): bool {
                    return count($data['departures']) === 1
                        && (int) $data['departures'][0]['id'] === 2
                        && (int) $data['departures'][0]['places_disponibles'] === 0
                        && $data['filters']['availability'] === 'full';
                })
            );

        $this->controller($app)->index();
    }

    public function testIndexSortsByAnAllowlistedColumn(): void
    {
        $this->addUpcomingDeparture(2, 2, '+4 days', 42000, 2);
        $this->addUpcomingDeparture(3, 2, '+5 days', 12000, 2);
        $app = $this->app([], [
            'q' => 'Fianarantsoa',
            'sort' => 'price',
            'direction' => 'asc',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'departures/index',
                $this->callback(static function (array $data): bool {
                    return array_map(
                        static function ($departure): int {
                            return (int) $departure['id'];
                        },
                        $data['departures']
                    ) === [3, 2];
                })
            );

        $this->controller($app)->index();
    }

    public function testIndexPaginatesAndPreservesFiltersWithAllowlistedSort(): void
    {
        for ($id = 2; $id <= 1001; $id++) {
            $this->addUpcomingDeparture($id, 2, '+' . ($id + 1) . ' days', 42000, 2);
        }

        $app = $this->app([], [
            'page' => '2',
            'q' => 'Fianarantsoa',
            'date_from' => (new DateTimeImmutable('+2 days'))->format('Y-m-d'),
            'date_to' => (new DateTimeImmutable('+1100 days'))->format('Y-m-d'),
            'availability' => 'available',
            'sort' => 'd.date_depart DESC; DROP TABLE departs',
            'direction' => 'desc',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'departures/index',
                $this->callback(static function (array $data): bool {
                    parse_str((string) parse_url($data['previous_url'], PHP_URL_QUERY), $previous);
                    parse_str((string) parse_url($data['next_url'], PHP_URL_QUERY), $next);

                    return count($data['departures']) === 10
                        && $data['page'] === 2
                        && $data['last_page'] === 100
                        && $data['filters']['sort'] === 'date'
                        && $previous['page'] === '1'
                        && $next['page'] === '3'
                        && $next['q'] === 'Fianarantsoa'
                        && $next['date_from'] === $data['filters']['date_from']
                        && $next['date_to'] === $data['filters']['date_to']
                        && $next['availability'] === 'available'
                        && $next['sort'] === 'date'
                        && $next['direction'] === 'desc';
                })
            );

        $this->controller($app)->index();
        $table = $this->db->fetchRow(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'departs'"
        );
        $this->assertNotNull($table);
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

    /**
     * @dataProvider invalidFields
     */
    public function testStoreRejectsInvalidFieldAndKeepsValues(string $field, string $value): void
    {
        $data = [$field => $value] + $this->validForm();
        $app = $this->app($data);
        $app->method('response')->willReturn($this->responseExpecting(422));
        $app->expects($this->once())->method('render')->with(
            'departures/form',
            $this->callback(static function (array $view) use ($field, $value): bool {
                return array_keys($view['errors']) === [$field] && $view['values'][$field] === $value;
            })
        );

        $this->controller($app)->store();
        $this->assertSame(1, $this->departureCount());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public function invalidFields(): array
    {
        return [
            'trajet inconnu' => ['trajet_id', '99'],
            'véhicule vide' => ['vehicule_id', ''],
            'chauffeur inconnu' => ['chauffeur_id', '99'],
            'départ passé' => ['date_depart', '2020-01-01T06:00'],
            'date inexistante' => ['date_arrivee_prevue', '2030-02-31T06:00'],
            'arrivée avant départ' => ['date_arrivee_prevue', '2020-01-01T06:00'],
            'prix négatif' => ['prix_place_ariary', '-1'],
            'prix décimal' => ['prix_place_ariary', '10.5'],
            'prix trop grand' => ['prix_place_ariary', '10000001'],
            'prix énorme' => ['prix_place_ariary', str_repeat('9', 30)],
            'capacité nulle' => ['capacite', '0'],
        ];
    }

    public function testStoreRejectsInvalidCsrfToken(): void
    {
        $app = $this->app(['csrf_token' => 'faux'] + $this->validForm());
        $app->method('response')->willReturn($this->responseExpecting(403));
        $this->controller($app)->store();

        $this->assertSame(1, $this->departureCount());
    }

    /**
     * @dataProvider closedDepartures
     */
    public function testClosedDepartureCannotBeModified(string $sql): void
    {
        $this->db->exec($sql);
        $app = $this->app($this->validForm());
        $app->method('response')->willReturn($this->responseExpecting(409));
        $app->expects($this->once())->method('render')->with('departures/show');
        $app->expects($this->never())->method('redirect');

        $this->controller($app)->update(1);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function closedDepartures(): array
    {
        return [
            'passé' => ["UPDATE departs SET date_depart = '2020-01-01 06:00:00'"],
            'annulé' => ["UPDATE departs SET statut = 'annule'"],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validForm(): array
    {
        return [
            'csrf_token' => 'valid-token',
            'trajet_id' => '1',
            'vehicule_id' => '1',
            'chauffeur_id' => '1',
            'date_depart' => $this->futureDate('+20 days'),
            'date_arrivee_prevue' => $this->futureDate('+20 days +4 hours'),
            'prix_place_ariary' => '28000',
            'capacite' => '12',
        ];
    }

    private function responseExpecting(int $status): Response
    {
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with($status);

        return $response;
    }

    private function departureCount(): int
    {
        $row = $this->db->fetchRow('SELECT COUNT(*) AS total FROM departs');

        return $row === null ? 0 : (int) $row['total'];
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

    public function testDeleteRejectsDepartureWithActiveReservations(): void
    {
        $this->reserve(2, 'en_attente');
        $app = $this->app(['csrf_token' => 'valid-token']);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(409);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with(
            'departures/delete',
            $this->callback(static function (array $data): bool {
                return count($data['errors']) === 1;
            })
        );

        $this->controller($app)->delete(1);

        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = ?', [1]);
        $this->assertNotNull($departure);
        $this->assertNull($departure['deleted_at']);
    }

    public function testDeleteArchivesDepartureWithOnlyCancelledReservations(): void
    {
        $this->reserve(2, 'annulee');
        $app = $this->app(['csrf_token' => 'valid-token']);
        $app->expects($this->once())->method('redirect')->with('/corbeille', 303);
        $session = $this->session('valid-token');

        $this->controller($app, $session)->delete(1);

        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = ?', [1]);
        $reservationLine = $this->db->fetchRow(
            'SELECT id FROM lignes_reservation WHERE depart_id = ?',
            [1]
        );
        $this->assertNotNull($departure);
        $this->assertNotNull($departure['deleted_at']);
        $this->assertNotNull($reservationLine);
        $this->assertStringContainsString('Départ archivé', (string) $session->get('trash_flash_success'));
    }

    public function testDeleteArchivesDepartureWithCompletedReservationHistory(): void
    {
        $this->reserve(2, 'effectuee');
        $app = $this->app(['csrf_token' => 'valid-token']);
        $app->expects($this->once())->method('redirect')->with('/corbeille', 303);

        $this->controller($app)->delete(1);

        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = ?', [1]);
        $this->assertNotNull($departure);
        $this->assertNotNull($departure['deleted_at']);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM lignes_reservation WHERE depart_id = 1'));
    }

    private function reserve(int $seats, string $status, int $departureId = 1): void
    {
        $this->db->runQuery('INSERT INTO reservations (statut) VALUES (?)', [$status]);
        $this->db->runQuery(
            'INSERT INTO lignes_reservation (reservation_id, depart_id, nombre_places) VALUES (?, ?, ?)',
            [(int) $this->db->lastInsertId(), $departureId, $seats]
        );
    }

    private function addUpcomingDeparture(
        int $id,
        int $routeId,
        string $relativeDate,
        int $price,
        int $capacity
    ): void {
        $start = $this->futureDate($relativeDate);
        $end = (new DateTimeImmutable(str_replace('T', ' ', $start) . ':00 +4 hours'))
            ->format('Y-m-d\TH:i');
        $this->db->runQuery(
            'INSERT INTO departs
                (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                 date_arrivee_prevue, prix_place_ariary, capacite)
             VALUES (?, ?, 1, 1, ?, ?, ?, ?)',
            [
                $id,
                $routeId,
                str_replace('T', ' ', $start) . ':00',
                str_replace('T', ' ', $end) . ':00',
                $price,
                $capacity,
            ]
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
     * @param array<string, mixed> $query
     * @return Engine&MockObject
     */
    private function app(array $data = [], array $query = []): Engine
    {
        $request = $this->getMockBuilder(Request::class)
            ->disableOriginalConstructor()
            ->getMock();
        $request->data = new Collection($data);
        $request->query = new Collection($query);

        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function session(string $token = 'valid-token'): Session
    {
        $session = new Session([
            'start_session' => false,
            'test_mode' => true,
        ]);
        $session->set('auth_csrf_token', $token);
        $session->set('auth_user_id', 1);

        return $session;
    }

    private function controller(Engine $app, ?Session $session = null): DepartureController
    {
        $session = $session ?? $this->session();

        return new DepartureController(
            $app,
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']]),
            new AuditLogger($this->db)
        );
    }
}
