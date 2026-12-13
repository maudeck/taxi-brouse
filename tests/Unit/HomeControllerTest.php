<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\HomeController;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class HomeControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->db->exec(
            "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role) VALUES
                (1, 'Gestionnaire', 'gestionnaire@example.test', 'x', 'gestionnaire'),
                (2, 'Aina', 'aina@example.test', 'x', 'utilisateur'),
                (3, 'Soa', 'soa@example.test', 'x', 'utilisateur');
             INSERT INTO clients (id, utilisateur_id, nom, telephone) VALUES
                (1, 2, 'Aina', '0340000001'),
                (2, 3, 'Soa', '0340000002');
             INSERT INTO chauffeurs (id, nom, telephone, numero_permis)
                VALUES (1, 'Rado', '0320000001', 'P1');
             INSERT INTO vehicules (id, immatriculation, modele, nombre_places)
                VALUES (1, 'V1', 'Hiace', 15);
             INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES
                (1, 'Antananarivo', 'Antsirabe', 240),
                (2, 'Antsirabe', 'Antananarivo', 240);
             INSERT INTO departs (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                date_arrivee_prevue, prix_place_ariary, capacite) VALUES
                (1, 1, 1, 1, datetime('now', '+1 day'), datetime('now', '+2 days'), 30000, 10),
                (2, 2, 1, 1, datetime('now', '+3 days'), datetime('now', '+4 days'), 50000, 10);
             INSERT INTO reservations (id, client_id, cree_par_id, statut) VALUES
                (1, 1, 2, 'validee'),
                (2, 2, 3, 'en_attente');
             INSERT INTO lignes_reservation
                (id, reservation_id, depart_id, nombre_places, prix_unitaire_ariary) VALUES
                (1, 1, 1, 2, 30000),
                (2, 2, 2, 1, 50000);
             INSERT INTO sieges_reservation (depart_id, reservation_id, numero_place)
                VALUES (1, 1, 4), (1, 1, 5), (2, 2, 1);"
        );
    }

    public function testIndexShowsOnlyTheConnectedCustomersRecentReservations(): void
    {
        $data = $this->renderIndex(2);

        self::assertSame('You are gonna do great things!', $data['message']);
        self::assertSame('testing', $data['env']);
        self::assertTrue($data['debug']);
        self::assertSame('Connexion réussie.', $data['flash_success']);
        self::assertCount(1, $data['my_reservations']);
        self::assertSame(1, $data['my_reservations'][0]['id']);
        self::assertSame(60000, $data['my_reservations'][0]['total_ariary']);
        self::assertSame('Antananarivo → Antsirabe', $data['my_reservations'][0]['lines'][0]['route']);
        self::assertSame([4, 5], $data['my_reservations'][0]['lines'][0]['sieges']);
        self::assertSame('Validée', $data['reservation_status_labels']['validee']);
    }

    public function testIndexDoesNotLoadReservationsForGuestsOrManagers(): void
    {
        self::assertSame([], $this->renderIndex(null)['my_reservations']);
        self::assertSame([], $this->renderIndex(1)['my_reservations']);
    }

    /**
     * @return array<string, mixed>
     */
    private function renderIndex(?int $userId): array
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();
        $renderedData = [];
        $app->expects($this->once())
            ->method('render')
            ->with(
                'welcome',
                $this->callback(static function (array $data) use (&$renderedData): bool {
                    $renderedData = $data;
                    return isset($data['my_reservations'], $data['reservation_status_labels']);
                })
            );

        $config = new Config([
            'app' => [
                'env' => 'testing',
                'debug' => true,
            ],
        ]);
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_flash_success', 'Connexion réussie.');
        if ($userId !== null) {
            $session->set('auth_user_id', $userId);
        }

        $controller = new HomeController($app, $config, $session, $this->db, new Auth($this->db, $session));
        $controller->index();

        return $renderedData;
    }
}
