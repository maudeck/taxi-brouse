<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\TrashController;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class TrashControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var int */
    private $status = 0;

    /** @var string */
    private $view = '';

    /** @var array<string, mixed> */
    private $viewData = [];

    /** @var string */
    private $redirect = '';

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->db->exec(
            "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role) VALUES
                (1, 'Gestionnaire', 'manager@example.test', 'hash', 'gestionnaire'),
                (2, 'Administrateur', 'admin@example.test', 'hash', 'administrateur');
             INSERT INTO clients (id, nom, telephone) VALUES (1, 'Client historique', '0340000001');
             INSERT INTO chauffeurs (id, nom, telephone, numero_permis)
                VALUES (1, 'Chauffeur', '0320000001', 'PERMIS-1');
             INSERT INTO vehicules (id, immatriculation, modele, nombre_places)
                VALUES (1, 'BUS-1', 'Hiace', 15);
             INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes)
                VALUES (1, 'Tana', 'Antsirabe', 240);
             INSERT INTO departs
                (id, trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue,
                 prix_place_ariary, capacite)
                VALUES (1, 1, 1, 1, datetime('now', '+2 days'), datetime('now', '+2 days', '+4 hours'), 30000, 10);
             INSERT INTO reservations (id, client_id, cree_par_id, statut)
                VALUES (1, 1, 1, 'annulee');
             INSERT INTO lignes_reservation
                (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
                VALUES (1, 1, 2, 30000);"
        );
    }

    public function testManagerRestoresArchivedClientAndKeepsReservationHistory(): void
    {
        $this->db->exec("UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1");

        $this->controller(1)->restore('client', 1);

        $client = $this->db->fetchRow('SELECT deleted_at FROM clients WHERE id = 1');
        $reservation = $this->db->fetchRow('SELECT id FROM reservations WHERE client_id = 1');
        $this->assertNotNull($client);
        $this->assertNull($client['deleted_at']);
        $this->assertNotNull($reservation);
        $this->assertSame('/corbeille', $this->redirect);
    }

    public function testDepartureRestoreRequiresActiveLinkedEntities(): void
    {
        $this->db->exec(
            'UPDATE trajets SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;
             UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;'
        );

        $this->controller(1)->restore('depart', 1);
        $this->assertSame(409, $this->status);
        $this->assertStringContainsString('Restaurez d’abord le trajet', (string) $this->viewData['flash_error']);
        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = 1');
        $this->assertNotNull($departure);
        $this->assertNotNull($departure['deleted_at']);

        $this->controller(1)->restore('trajet', 1);
        $this->controller(1)->restore('depart', 1);
        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = 1');
        $this->assertNotNull($departure);
        $this->assertNull($departure['deleted_at']);
    }

    public function testDepartureRestoreRejectsAnOverlappingVehicleOrDriverAssignment(): void
    {
        $this->db->exec(
            "INSERT INTO departs
                (id, trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue,
                 prix_place_ariary, capacite)
             SELECT 2, trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue,
                    prix_place_ariary, capacite FROM departs WHERE id = 1;
             UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;"
        );

        $this->controller(1)->restore('depart', 1);

        $this->assertSame(409, $this->status);
        $this->assertStringContainsString('déjà affecté', (string) $this->viewData['flash_error']);
        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = 1');
        $this->assertNotNull($departure);
        $this->assertNotNull($departure['deleted_at']);
    }

    public function testTrashListsArchivedItemsAndDoesNotExposePermanentDeleteToManagers(): void
    {
        $this->db->exec(
            'UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;
             UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;'
        );
        $controller = $this->controller(1);

        $controller->index();

        $items = $this->viewData['items'];
        $this->assertCount(2, $items);
        $this->assertFalse($this->viewData['is_admin']);
        $this->assertSame(['client', 'depart'], array_column($items, 'type'));
    }

    public function testOnlyAdministratorSeesAndRestoresAccounts(): void
    {
        $this->db->exec("INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, deleted_at)
                         VALUES (3, 'Ancien', 'ancien@example.test', 'hash', CURRENT_TIMESTAMP)");

        $this->controller(1)->index();
        $this->assertSame([], $this->viewData['items']);
        $this->controller(1)->restore('utilisateur', 3);
        $this->assertSame(403, $this->status);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM utilisateurs WHERE id = 3 AND deleted_at IS NOT NULL'));

        $this->controller(2)->index();
        $this->assertCount(1, $this->viewData['items']);
        $this->controller(2)->restore('utilisateur', 3);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM utilisateurs WHERE id = 3 AND deleted_at IS NULL'));
    }

    public function testManagerCannotPermanentlyDeleteArchivedData(): void
    {
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->controller(1)->delete('client', 1);

        $this->assertSame(403, $this->status);
        $this->assertSame('errors/forbidden', $this->view);
        $client = $this->db->fetchRow('SELECT id FROM clients WHERE id = 1');
        $this->assertNotNull($client);
    }

    public function testAdministratorCannotPermanentlyDeleteClientWithReservationHistory(): void
    {
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->controller(2)->delete('client', 1);

        $this->assertSame(409, $this->status);
        $this->assertSame('trash/delete', $this->view);
        $this->assertStringContainsString('données liées', (string) $this->viewData['error']);
        $client = $this->db->fetchRow('SELECT id FROM clients WHERE id = 1');
        $reservation = $this->db->fetchRow('SELECT id FROM reservations WHERE id = 1');
        $this->assertNotNull($client);
        $this->assertNotNull($reservation);
    }

    public function testAdministratorCanPermanentlyDeleteUnreferencedArchivedClient(): void
    {
        $this->db->exec("INSERT INTO clients (id, nom, telephone, deleted_at)
                         VALUES (2, 'Client sans historique', '0340000002', CURRENT_TIMESTAMP)");

        $this->controller(2)->delete('client', 2);

        $client = $this->db->fetchRow('SELECT id FROM clients WHERE id = 2');
        $this->assertNull($client);
        $this->assertSame('/corbeille', $this->redirect);
    }

    public function testRestoreRejectsInvalidCsrfAndUnknownType(): void
    {
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->controller(1, 'invalid-token', 'valid-token')->restore('client', 1);
        $this->assertSame(403, $this->status);
        $client = $this->db->fetchRow('SELECT deleted_at FROM clients WHERE id = 1');
        $this->assertNotNull($client);
        $this->assertNotNull($client['deleted_at']);

        $this->status = 0;
        $this->controller(1)->restore('unknown', 1);
        $this->assertSame(404, $this->status);
    }

    private function controller(
        int $userId,
        string $sessionToken = 'valid-token',
        string $submittedToken = 'valid-token'
    ): TrashController
    {
        $this->status = 0;
        $this->view = '';
        $this->viewData = [];
        $this->redirect = '';
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_user_id', $userId);
        $session->set('auth_csrf_token', $sessionToken);
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->data = new Collection(['csrf_token' => $submittedToken]);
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
            $this->view = $view;
            $this->viewData = $data;
        });
        $app->method('redirect')->willReturnCallback(function (string $url): void {
            $this->redirect = $url;
        });

        return new TrashController(
            $app,
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

}
