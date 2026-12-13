<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AccountController;
use App\Controller\ClientController;
use App\Controller\DepartureController;
use App\Controller\DriverController;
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

/** Contrat commun des archivages et de la désactivation de compte. */
class ArchiveAuditTest extends TestCase
{
    private const TABLES = [
        'client' => 'clients', 'depart' => 'departs', 'trajet' => 'trajets',
        'vehicule' => 'vehicules', 'chauffeur' => 'chauffeurs', 'utilisateur' => 'utilisateurs',
    ];

    /** @var SimplePdo */
    private $db;
    /** @var int */
    private $status = 0;
    /** @var string */
    private $redirect = '';
    /** @var array<string, mixed> */
    private $viewData = [];

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/seed.sql'));
        $this->db->exec("INSERT INTO clients (id, nom, telephone) VALUES (100, 'Cible audit', '0341111111');
            INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash)
                VALUES (100, 'Compte cible', 'cible@example.test', 'hash');
            INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes)
                VALUES (100, 'Ville A', 'Ville B', 60);
            INSERT INTO vehicules (id, immatriculation, modele, nombre_places)
                VALUES (100, 'AUDIT-100', 'Hiace', 15);
            INSERT INTO chauffeurs (id, nom, telephone, numero_permis)
                VALUES (100, 'Chauffeur cible', '0321111111', 'AUDIT-100');
            INSERT INTO departs (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                date_arrivee_prevue, prix_place_ariary, capacite)
                VALUES (100, 1, 1, 1, datetime('now', '+10 days'), datetime('now', '+10 days', '+4 hours'), 1000, 10)");
    }

    /** @dataProvider targets */
    public function testSuccessfulArchiveRecordsOnlyTrustedMetadataAndCannotBeReplayed(string $type): void
    {
        $actor = $type === 'utilisateur' ? 1 : 2;
        $this->archive($type, $actor, [
            'action' => 'fausse.action', 'utilisateur_id' => 3,
            'entite_type' => 'reservation', 'entite_id' => 999,
            'mot_de_passe' => 'secret-non-journalise', 'created_at' => '2000-01-01 00:00:00',
        ]);

        $this->assertNotNull($this->target($type)['deleted_at']);
        $this->assertNotSame('', $this->redirect);
        $events = $this->db->fetchAll('SELECT * FROM journal_actions');
        $this->assertCount(1, $events);
        $this->assertSame('entity.archived', $events[0]['action']);
        $this->assertSame($actor, (int) $events[0]['utilisateur_id']);
        $this->assertSame($type, $events[0]['entite_type']);
        $this->assertSame(100, (int) $events[0]['entite_id']);
        $this->assertNotSame('2000-01-01 00:00:00', $events[0]['created_at']);
        foreach (['valid-token', 'secret-non-journalise', 'cible@example.test', '0341111111'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, (string) json_encode($events));
        }
        $this->assertCount(9, $this->db->fetchAll('SELECT id FROM reservations'));
        $this->assertCount(9, $this->db->fetchAll('SELECT id FROM lignes_reservation'));

        $this->archive($type, $actor);
        $this->assertSame(404, $this->status);
        $this->assertEquals($events, $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @dataProvider storageFailures */
    public function testAuditFailureRollsBackArchiveAndPreservesTheForm(string $type, string $failure): void
    {
        if ($failure === 'missing') {
            $this->db->exec('DROP TABLE journal_actions');
        } else {
            $this->db->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON journal_actions
                             BEGIN SELECT RAISE(ABORT, 'erreur audit interne'); END");
        }
        $session = $this->archive($type, $type === 'utilisateur' ? 1 : 2);

        $this->assertSame(503, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertNull($this->target($type)['deleted_at']);
        $this->assertFalse($this->db->inTransaction());
        $key = $type === 'client' ? 'clients_csrf_token' : 'auth_csrf_token';
        $this->assertSame('valid-token', $session->get($key));
        $this->assertEmpty($session->get('trash_flash_success'));
        $this->assertEmpty($session->get('account_flash_success'));
        $message = (string) json_encode($this->viewData);
        foreach (['SQLSTATE', 'journal_actions', 'erreur audit interne'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $message);
        }
        if ($failure !== 'missing') {
            $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        }
    }

    /** @dataProvider targets */
    public function testInvalidCsrfDoesNotArchiveOrRecordAnEvent(string $type): void
    {
        $this->archive($type, $type === 'utilisateur' ? 1 : 2, ['csrf_token' => 'faux']);
        $this->assertRefusedWithoutMutation($type, 403);
    }

    /** @dataProvider targets */
    public function testAnOrdinaryUserCannotArchiveOrForgeAnActor(string $type): void
    {
        $this->archive($type, 3, ['utilisateur_id' => 1]);
        $this->assertRefusedWithoutMutation($type, 403);
    }

    /** @dataProvider targets */
    public function testNoEventIsWrittenWhenNoRowIsArchived(string $type): void
    {
        $this->db->exec('CREATE TRIGGER ignore_archive BEFORE UPDATE OF deleted_at ON ' . self::TABLES[$type]
            . ' WHEN NEW.id = 100 BEGIN SELECT RAISE(IGNORE); END');
        $this->archive($type, $type === 'utilisateur' ? 1 : 2);
        $this->assertRefusedWithoutMutation($type, 409);
    }

    /** @dataProvider blockedTargets */
    public function testBusinessRulesStillBlockArchivingWithoutAnEvent(string $type): void
    {
        if ($type === 'depart') {
            $this->db->exec("INSERT INTO reservations (id, client_id, cree_par_id) VALUES (100, 100, 2);
                INSERT INTO lignes_reservation (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
                    VALUES (100, 100, 1, 1000)");
        } else {
            $column = ['trajet' => 'trajet_id', 'vehicule' => 'vehicule_id', 'chauffeur' => 'chauffeur_id'][$type];
            $this->db->exec('UPDATE departs SET ' . $column . ' = 100 WHERE id = 100');
        }
        $this->archive($type, 2);
        $this->assertRefusedWithoutMutation($type, 409);
    }

    /** @dataProvider blockedTargets */
    public function testDependenciesAreCheckedInsideTheArchiveTransaction(string $type): void
    {
        if ($type === 'depart') {
            $change = "INSERT INTO reservations (id, client_id, cree_par_id) VALUES (100, 100, 2);
                INSERT INTO lignes_reservation (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
                    VALUES (100, 100, 1, 1000);";
        } else {
            $column = ['trajet' => 'trajet_id', 'vehicule' => 'vehicule_id', 'chauffeur' => 'chauffeur_id'][$type];
            $change = 'UPDATE departs SET ' . $column . ' = 100 WHERE id = 100;';
        }
        // Simule une dépendance apparue au moment de l'écriture, après le chargement de la cible.
        $this->db->exec('CREATE TRIGGER new_dependency BEFORE UPDATE OF deleted_at ON ' . self::TABLES[$type]
            . ' WHEN NEW.id = 100 BEGIN ' . $change . ' END');

        $this->archive($type, 2);

        $this->assertRefusedWithoutMutation($type, 409);
        $this->assertFalse($this->db->inTransaction());
        $this->assertNull($this->db->fetchRow('SELECT id FROM reservations WHERE id = 100'));
        $this->assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    /** @return array<string, array{string}> */
    public function targets(): array
    {
        $cases = [];
        foreach (array_keys(self::TABLES) as $type) {
            $cases[$type] = [$type];
        }
        return $cases;
    }

    /** @return array<string, array{string, string}> */
    public function storageFailures(): array
    {
        $cases = [];
        foreach (array_keys(self::TABLES) as $type) {
            foreach (['missing', 'constraint'] as $failure) {
                $cases[$type . ' : ' . $failure] = [$type, $failure];
            }
        }
        return $cases;
    }

    /** @return array<string, array{string}> */
    public function blockedTargets(): array
    {
        return ['depart' => ['depart'], 'trajet' => ['trajet'], 'vehicule' => ['vehicule'], 'chauffeur' => ['chauffeur']];
    }

    private function assertRefusedWithoutMutation(string $type, int $status): void
    {
        $this->assertSame($status, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertNull($this->target($type)['deleted_at']);
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    private function target(string $type): Collection
    {
        $row = $this->db->fetchRow('SELECT * FROM ' . self::TABLES[$type] . ' WHERE id = 100');
        $this->assertNotNull($row);
        return $row;
    }

    /** @param array<string, mixed> $data */
    private function archive(string $type, int $actor, array $data = []): Session
    {
        $this->status = 0;
        $this->redirect = '';
        $this->viewData = [];
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_user_id', $actor);
        $session->set('clients_csrf_token', 'valid-token');
        $session->set('auth_csrf_token', 'valid-token');
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->data = new Collection($data + ['csrf_token' => 'valid-token']);
        $request->query = new Collection([]);
        $response = $this->getMockBuilder(Response::class)->disableOriginalConstructor()->onlyMethods(['status'])->getMock();
        $response->method('status')->willReturnCallback(function (int $status) use ($response): Response {
            $this->status = $status;
            return $response;
        });
        $app = $this->getMockBuilder(Engine::class)->disableOriginalConstructor()
            ->addMethods(['request', 'response', 'render', 'redirect'])->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->method('render')->willReturnCallback(function (string $view, array $viewData): void {
            $this->viewData = $viewData;
        });
        $app->method('redirect')->willReturnCallback(function (string $url): void {
            $this->redirect = $url;
        });
        $auth = new Auth($this->db, $session);
        $config = new Config(['app' => ['base_url' => '/']]);
        $audit = new AuditLogger($this->db);
        if ($type === 'client') {
            (new ClientController($app, $this->db, $session, $config, $auth, $audit))->delete(100);
        } elseif ($type === 'depart') {
            (new DepartureController($app, $this->db, $auth, $session, $config, $audit))->delete(100);
        } elseif ($type === 'utilisateur') {
            (new AccountController($app, $this->db, $auth, $session, $config, $audit))->disable(100);
        } else {
            $classes = ['trajet' => RouteController::class, 'vehicule' => VehicleController::class, 'chauffeur' => DriverController::class];
            $class = $classes[$type];
            (new $class($app, $this->db, $auth, $session, $config, $audit))->archive(100);
        }
        return $session;
    }
}
