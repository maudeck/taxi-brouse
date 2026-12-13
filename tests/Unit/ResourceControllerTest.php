<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\DriverController;
use App\Controller\ResourceController;
use App\Controller\RouteController;
use App\Controller\VehicleController;
use App\Utils\Auth;
use App\Utils\AuditLogger;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

/** Trajets, véhicules et chauffeurs. */
class ResourceControllerTest extends TestCase
{
    private const ROUTE = ['ville_depart' => 'Mahajanga', 'ville_arrivee' => 'Antsiranana', 'duree_minutes' => '900'];
    private const VEHICLE = ['immatriculation' => '1234 tab', 'modele' => 'Sprinter', 'nombre_places' => '18'];
    private const DRIVER = ['nom' => 'Rado', 'telephone' => '034 00 000 00', 'numero_permis' => 'p-9'];

    /** @var SimplePdo */
    private $db;

    /** @var int */
    private $status = 0;

    /** @var array<string, mixed> */
    private $viewData = [];

    /** @var string */
    private $redirect = '';

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->db->exec(
            "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role)
                VALUES (1, 'Gestion', 'g@example.test', 'x', 'gestionnaire');
             INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES (1, 'Tana', 'Toamasina', 480);
             INSERT INTO vehicules (id, immatriculation, modele, nombre_places) VALUES (1, 'AAA', 'Hiace', 15);
             INSERT INTO chauffeurs (id, nom, telephone, numero_permis) VALUES (1, 'Solo', '0320000000', 'P1');"
        );
    }

    /**
     * @return array<string, array{0: class-string<ResourceController>, 1: string, 2: array<string, string>}>
     */
    public function resources(): array
    {
        return [
            'trajets' => [RouteController::class, 'trajets', self::ROUTE],
            'véhicules' => [VehicleController::class, 'vehicules', self::VEHICLE],
            'chauffeurs' => [DriverController::class, 'chauffeurs', self::DRIVER],
        ];
    }

    /**
     * @dataProvider resources
     * @param class-string<ResourceController> $class
     * @param array<string, string> $data
     */
    public function testCreateEditListAndArchive(string $class, string $table, array $data): void
    {
        $this->controller($class, $data)->store();
        $this->assertSame('/' . $table, $this->redirect);
        $this->controller($class)->index();
        $this->assertSame(2, $this->viewData['total']);

        $this->controller($class, $data)->update(1);
        $this->assertSame(422, $this->status, 'Le doublon doit être refusé.');
        $data[array_keys($data)[0]] = 'Nouveau';
        $data[array_keys($data)[2]] = '77';
        $this->redirect = '';
        $this->controller($class, $data)->update(1);
        $this->assertSame('/' . $table, $this->redirect);

        $this->controller($class)->archive(1);
        $this->assertSame('/corbeille', $this->redirect);
        $row = $this->db->fetchRow("SELECT * FROM {$table} WHERE id = 1");
        $this->assertNotNull($row);
        $this->assertNotNull($row['deleted_at']);

        $this->controller($class)->edit(1);
        $this->assertSame(404, $this->status);
    }

    /**
     * @dataProvider resources
     * @param class-string<ResourceController> $class
     * @param array<string, string> $data
     */
    public function testBadTokenIsRefused(string $class, string $table, array $data): void
    {
        $before = $this->db->fetchAll("SELECT * FROM {$table}");
        foreach (['store' => [], 'update' => [1], 'archive' => [1]] as $action => $args) {
            $this->status = 0;
            $this->controller($class, ['csrf_token' => 'faux'] + $data)->$action(...$args);
            $this->assertSame(403, $this->status);
        }
        $this->assertEquals($before, $this->db->fetchAll("SELECT * FROM {$table}"));
    }

    /**
     * @dataProvider resources
     * @param class-string<ResourceController> $class
     */
    public function testCannotArchiveWhileDepartureIsPlanned(string $class): void
    {
        $this->addDeparture('2999-01-01');
        $this->controller($class)->archive(1);
        $this->assertSame(409, $this->status);
    }

    /**
     * @dataProvider resources
     * @param class-string<ResourceController> $class
     */
    public function testPastDepartureDoesNotBlockArchiving(string $class): void
    {
        $this->addDeparture('2020-01-01');
        $this->controller($class)->archive(1);
        $this->assertSame('/corbeille', $this->redirect);
    }

    public function testVehicleCannotShrinkBelowPlannedDeparture(): void
    {
        $this->addDeparture('2999-01-01');
        $this->controller(VehicleController::class, ['nombre_places' => '9'] + self::VEHICLE)->update(1);
        $this->assertSame(422, $this->status);
        $this->assertArrayHasKey('nombre_places', $this->viewData['errors']);
    }

    public function testPlateIsUppercased(): void
    {
        $this->controller(VehicleController::class, self::VEHICLE)->store();
        $this->assertNotNull($this->db->fetchRow("SELECT id FROM vehicules WHERE immatriculation = '1234 TAB' COLLATE BINARY"));
    }

    /**
     * @dataProvider invalidData
     * @param class-string<ResourceController> $class
     * @param array<string, mixed> $data
     */
    public function testInvalidDataIsRefused(string $class, array $data, string $field): void
    {
        $this->controller($class, $data)->store();
        $this->assertSame(422, $this->status);
        $this->assertArrayHasKey($field, $this->viewData['errors']);
    }

    /**
     * @return array<string, array{0: class-string<ResourceController>, 1: array<string, mixed>, 2: string}>
     */
    public function invalidData(): array
    {
        return [
            'même ville' => [RouteController::class, ['ville_arrivee' => 'MAHAJANGA'] + self::ROUTE, 'ville_arrivee'],
            'durée nulle' => [RouteController::class, ['duree_minutes' => '0'] + self::ROUTE, 'duree_minutes'],
            'tableau' => [RouteController::class, ['ville_depart' => ['x']] + self::ROUTE, 'ville_depart'],
            'places décimales' => [VehicleController::class, ['nombre_places' => '1.5'] + self::VEHICLE, 'nombre_places'],
            'modèle trop long' => [VehicleController::class, ['modele' => str_repeat('a', 101)] + self::VEHICLE, 'modele'],
            'téléphone' => [DriverController::class, ['telephone' => 'abc'] + self::DRIVER, 'telephone'],
            'permis vide' => [DriverController::class, ['numero_permis' => ' '] + self::DRIVER, 'numero_permis'],
        ];
    }

    private function addDeparture(string $day): void
    {
        $this->db->runQuery(
            'INSERT INTO departs (trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue,
                prix_place_ariary, capacite) VALUES (1, 1, 1, ?, ?, 1000, 10)',
            [$day . ' 06:00:00', $day . ' 12:00:00']
        );
    }

    /**
     * @param class-string<ResourceController> $class
     * @param array<string, mixed> $data
     */
    private function controller(string $class, array $data = []): ResourceController
    {
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_user_id', 1);
        $session->set('auth_csrf_token', 'valid-token');
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->data = new Collection($data + ['csrf_token' => 'valid-token']);
        $request->query = new Collection([]);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->method('status')->willReturnCallback(function (int $status) use ($response): Response {
            $this->status = $status;
            return $response;
        });
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->method('render')->willReturnCallback(function (string $view, array $data): void {
            $this->viewData = $data;
        });
        $app->method('redirect')->willReturnCallback(function (string $url): void {
            $this->redirect = $url;
        });

        return new $class(
            $app,
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']]),
            new AuditLogger($this->db)
        );
    }
}
