<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\TrashController;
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

    /** @var Session */
    private $lastSession;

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
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));

        $this->controller(1)->restore('trajet', 1);
        $this->controller(1)->restore('depart', 1);
        $departure = $this->db->fetchRow('SELECT deleted_at FROM departs WHERE id = 1');
        $this->assertNotNull($departure);
        $this->assertNull($departure['deleted_at']);
        $this->assertCount(2, $this->db->fetchAll('SELECT * FROM journal_actions'));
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
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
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
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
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
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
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

    /** @dataProvider deletableEntities */
    public function testRestorationRecordsTrustedActorAndTargetWithoutSecrets(
        string $type,
        string $table,
        int $id,
        string $insert
    ): void {
        $this->db->exec($insert);
        if ($type === 'depart') {
            $this->db->exec('UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        }
        $actor = $type === 'utilisateur' ? 2 : 1;
        $this->controller($actor, 'valid-token', 'valid-token', [
            'action' => 'fausse.action', 'utilisateur_id' => 999, 'entite_type' => 'reservation',
            'entite_id' => 999, 'created_at' => '2000-01-01 00:00:00',
            'email' => 'secret@example.test', 'mot_de_passe' => 'secret-ne-pas-journaliser',
            'token' => 'jeton-ne-pas-journaliser',
        ])->restore($type, $id);

        $this->assertNotNull($this->db->fetchRow('SELECT id FROM ' . $table . ' WHERE id = ? AND deleted_at IS NULL', [$id]));
        $this->assertSame('/corbeille', $this->redirect);
        $this->assertSame('Élément restauré.', $this->lastSession->get('trash_flash_success'));
        $this->assertNotSame('valid-token', $this->lastSession->get('auth_csrf_token'));
        $events = $this->db->fetchAll('SELECT * FROM journal_actions');
        $this->assertCount(1, $events);
        $this->assertSame('entity.restored', $events[0]['action']);
        $this->assertSame($actor, (int) $events[0]['utilisateur_id']);
        $this->assertSame($type, $events[0]['entite_type']);
        $this->assertSame($id, (int) $events[0]['entite_id']);
        $this->assertNotSame('2000-01-01 00:00:00', $events[0]['created_at']);
        foreach (['secret@example.test', 'secret-ne-pas-journaliser', 'jeton-ne-pas-journaliser', 'valid-token'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) json_encode($events));
        }
        $this->assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
        $this->controller($actor)->restore($type, $id);
        $this->assertSame(404, $this->status);
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @dataProvider deletableEntities */
    public function testAuditFailureRollsBackEachRestorationAndAllowsRetry(
        string $type,
        string $table,
        int $id,
        string $insert
    ): void {
        $this->db->exec($insert);
        if ($type === 'depart') {
            $this->db->exec('UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        }
        $this->db->exec("CREATE TRIGGER reject_restore_audit BEFORE INSERT ON journal_actions
                         BEGIN SELECT RAISE(ABORT, 'erreur technique privée'); END");
        $actor = $type === 'utilisateur' ? 2 : 1;
        $controller = $this->controller($actor);
        $controller->restore($type, $id);

        $this->assertSame(503, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertFalse($this->db->inTransaction());
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM ' . $table . ' WHERE id = ? AND deleted_at IS NOT NULL', [$id]));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertSame('valid-token', $this->lastSession->get('auth_csrf_token'));
        $this->assertEmpty($this->lastSession->get('trash_flash_success'));
        $message = (string) $this->viewData['flash_error'];
        $this->assertStringContainsString('Aucun élément n’a été restauré', $message);
        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('erreur technique privée', $message);

        $this->db->exec('DROP TRIGGER reject_restore_audit');
        $controller->restore($type, $id);
        $this->assertSame('/corbeille', $this->redirect);
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM journal_actions'));
        $controller->restore($type, $id);
        $this->assertSame(404, $this->status);
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    public function testMissingJournalAlsoRollsBackRestoration(): void
    {
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1; DROP TABLE journal_actions');
        $this->controller(1)->restore('client', 1);
        $this->assertSame(503, $this->status);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 1 AND deleted_at IS NOT NULL'));
        $this->assertStringNotContainsString('journal_actions', (string) $this->viewData['flash_error']);
    }

    public function testRestorationAffectingNoRowWritesNoEvent(): void
    {
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->db->exec('CREATE TRIGGER ignore_restore BEFORE UPDATE ON clients BEGIN SELECT RAISE(IGNORE); END');
        $this->controller(1)->restore('client', 1);
        $this->assertSame(409, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 1 AND deleted_at IS NOT NULL'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @dataProvider refusedPermanentDeletions */
    public function testRefusedRestorationWritesNoEvent(string $type, int $id, string $token, int $status): void
    {
        $this->db->exec("INSERT INTO clients (id, nom, telephone, deleted_at)
                         VALUES (2, 'Client archivé', '0340000002', CURRENT_TIMESTAMP)");
        $this->controller(1, 'valid-token', $token)->restore($type, $id);
        $this->assertSame($status, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 2 AND deleted_at IS NOT NULL'));
    }

    public function testUnauthorizedActorsCannotRestoreOrWriteAnEvent(): void
    {
        $this->db->exec("UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;
                         INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role)
                         VALUES (3, 'Utilisateur', 'user@example.test', 'hash', 'utilisateur')");
        foreach ([3, 999] as $actor) {
            $this->controller($actor)->restore('client', 1);
            $this->assertSame(403, $this->status);
        }
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 1 AND deleted_at IS NOT NULL'));
    }

    public function testActorLosingRightsBeforeTheWriteCannotRestore(): void
    {
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->controller(1, 'valid-token', 'valid-token', [], function (): void {
            $this->db->exec("UPDATE utilisateurs SET role = 'utilisateur' WHERE id = 1");
        })->restore('client', 1);
        $this->assertSame(409, $this->status);
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 1 AND deleted_at IS NOT NULL'));
    }

    public function testDepartureDependenciesAreCheckedAfterAcquiringTheWriteLock(): void
    {
        $this->db->exec('UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->db->exec("CREATE TRIGGER archive_linked_route AFTER UPDATE OF deleted_at ON departs
                         WHEN NEW.deleted_at IS NULL
                         BEGIN UPDATE trajets SET deleted_at = CURRENT_TIMESTAMP WHERE id = NEW.trajet_id; END");
        $this->controller(1)->restore('depart', 1);
        $this->assertSame(409, $this->status);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM departs WHERE id = 1 AND deleted_at IS NOT NULL'));
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM trajets WHERE id = 1 AND deleted_at IS NULL'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    public function testDepartureRestoreRejectsInsufficientCapacityWithoutAnEvent(): void
    {
        $this->db->exec("UPDATE reservations SET statut = 'validee' WHERE id = 1;
                         UPDATE departs SET capacite = 1, deleted_at = CURRENT_TIMESTAMP WHERE id = 1");
        $this->controller(1)->restore('depart', 1);
        $this->assertSame(409, $this->status);
        $this->assertStringContainsString('capacité', (string) $this->viewData['flash_error']);
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM departs WHERE id = 1 AND deleted_at IS NOT NULL'));
    }

    /** @dataProvider deletableEntities */
    public function testPermanentDeletionRecordsActualActorAndTarget(
        string $type,
        string $table,
        int $id,
        string $insert
    ): void {
        $this->db->exec($insert);
        $this->controller(2, 'valid-token', 'valid-token', [
            'action' => 'fausse.action',
            'utilisateur_id' => 1,
            'entite_type' => 'client',
            'entite_id' => 999,
            'mot_de_passe' => 'secret-ne-pas-journaliser',
        ])->delete($type, $id);

        $this->assertNull($this->db->fetchRow('SELECT id FROM ' . $table . ' WHERE id = ?', [$id]));
        $this->assertSame('/corbeille', $this->redirect);
        $events = $this->db->fetchAll('SELECT * FROM journal_actions');
        $this->assertCount(1, $events);
        $this->assertSame('entity.permanently_deleted', $events[0]['action']);
        $this->assertSame(2, (int) $events[0]['utilisateur_id']);
        $this->assertSame($type, $events[0]['entite_type']);
        $this->assertSame($id, (int) $events[0]['entite_id']);
        $this->assertStringNotContainsString('secret-ne-pas-journaliser', (string) json_encode($events));
        $this->assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));

        // Rejouer le POST ne crée pas une deuxième suppression ni un deuxième événement.
        $this->controller(2)->delete($type, $id);
        $this->assertSame(404, $this->status);
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @return array<string, array{string, string, int, string}> */
    public function deletableEntities(): array
    {
        return [
            'client' => ['client', 'clients', 2,
                "INSERT INTO clients (id, nom, telephone, deleted_at)
                 VALUES (2, 'Client sans historique', '0340000002', CURRENT_TIMESTAMP)"],
            'trajet' => ['trajet', 'trajets', 2,
                "INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes, deleted_at)
                 VALUES (2, 'Tana', 'Toliara', 1200, CURRENT_TIMESTAMP)"],
            'depart' => ['depart', 'departs', 2,
                "INSERT INTO departs (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                    date_arrivee_prevue, prix_place_ariary, capacite, deleted_at)
                 SELECT 2, trajet_id, vehicule_id, chauffeur_id, date_depart,
                    date_arrivee_prevue, prix_place_ariary, capacite, CURRENT_TIMESTAMP FROM departs WHERE id = 1"],
            'vehicule' => ['vehicule', 'vehicules', 2,
                "INSERT INTO vehicules (id, immatriculation, modele, nombre_places, deleted_at)
                 VALUES (2, 'BUS-2', 'Hiace', 15, CURRENT_TIMESTAMP)"],
            'chauffeur' => ['chauffeur', 'chauffeurs', 2,
                "INSERT INTO chauffeurs (id, nom, telephone, numero_permis, deleted_at)
                 VALUES (2, 'Ancien chauffeur', '0320000002', 'PERMIS-2', CURRENT_TIMESTAMP)"],
            'compte' => ['utilisateur', 'utilisateurs', 3,
                "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, deleted_at)
                 VALUES (3, 'Ancien compte', 'ancien@example.test', 'hash', CURRENT_TIMESTAMP)"],
        ];
    }

    public function testAuditFailureRollsBackDeletionWithoutSuccessOrTechnicalDetails(): void
    {
        $this->db->exec('DROP TABLE journal_actions');
        $this->db->exec("INSERT INTO clients (id, nom, telephone, deleted_at)
                         VALUES (2, 'Client conservé', '0340000002', CURRENT_TIMESTAMP)");

        $this->controller(2)->delete('client', 2);

        $this->assertSame(503, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertFalse($this->db->inTransaction());
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 2 AND deleted_at IS NOT NULL'));
        $message = (string) $this->viewData['error'];
        $this->assertStringContainsString('Aucun élément n’a été supprimé', $message);
        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('journal_actions', $message);
    }

    public function testAuditConstraintFailureAlsoRollsBackDeletion(): void
    {
        $this->db->exec("INSERT INTO clients (id, nom, telephone, deleted_at)
                         VALUES (2, 'Client conservé', '0340000002', CURRENT_TIMESTAMP)");
        $this->db->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON journal_actions
                         BEGIN SELECT RAISE(ABORT, 'audit indisponible'); END");

        $this->controller(2)->delete('client', 2);

        $this->assertSame(503, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 2'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertStringNotContainsString('données liées', (string) $this->viewData['error']);
    }

    public function testAccountReferencedAsAnAuditActorCannotBePurged(): void
    {
        $this->db->exec("INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, deleted_at)
                         VALUES (3, 'Ancien acteur', 'acteur@example.test', 'hash', CURRENT_TIMESTAMP)");
        $this->db->exec("INSERT INTO journal_actions (action, utilisateur_id)
                         VALUES ('auth.login_failed', 3)");
        $before = $this->db->fetchAll('SELECT * FROM journal_actions');

        $this->controller(2)->delete('utilisateur', 3);

        $this->assertSame(409, $this->status);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM utilisateurs WHERE id = 3'));
        $this->assertEquals($before, $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertSame('', $this->redirect);
    }

    public function testNoEventIsWrittenWhenDeletionAffectsNoRow(): void
    {
        $this->db->exec("INSERT INTO clients (id, nom, telephone, deleted_at)
                         VALUES (2, 'Client conservé', '0340000002', CURRENT_TIMESTAMP)");
        $this->db->exec('CREATE TRIGGER ignore_delete BEFORE DELETE ON clients BEGIN SELECT RAISE(IGNORE); END');

        $this->controller(2)->delete('client', 2);

        $this->assertSame(409, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 2'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @dataProvider refusedPermanentDeletions */
    public function testRefusedPermanentDeletionDoesNotWriteAnEvent(
        string $type,
        int $id,
        string $token,
        int $status
    ): void {
        $this->db->exec("INSERT INTO clients (id, nom, telephone, deleted_at)
                         VALUES (2, 'Client conservé', '0340000002', CURRENT_TIMESTAMP)");

        $this->controller(2, 'valid-token', $token)->delete($type, $id);

        $this->assertSame($status, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertNotNull($this->db->fetchRow('SELECT id FROM clients WHERE id = 2'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @return array<string, array{string, int, string, int}> */
    public function refusedPermanentDeletions(): array
    {
        return [
            'CSRF invalide' => ['client', 2, 'faux', 403],
            'CSRF vide' => ['client', 2, '', 403],
            'type inconnu' => ['inconnu', 2, 'valid-token', 404],
            'identifiant inconnu' => ['client', 99, 'valid-token', 404],
            'identifiant invalide' => ['client', 0, 'valid-token', 404],
            'client non archivé' => ['client', 1, 'valid-token', 404],
        ];
    }

    /** @param array<string, mixed> $extraData */
    private function controller(
        int $userId,
        string $sessionToken = 'valid-token',
        string $submittedToken = 'valid-token',
        array $extraData = [],
        ?callable $beforeRequest = null
    ): TrashController
    {
        $this->status = 0;
        $this->view = '';
        $this->viewData = [];
        $this->redirect = '';
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $this->lastSession = $session;
        $session->set('auth_user_id', $userId);
        $session->set('auth_csrf_token', $sessionToken);
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->data = new Collection(['csrf_token' => $submittedToken] + $extraData);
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
        $app->method('request')->willReturnCallback(function () use ($request, &$beforeRequest): Request {
            if ($beforeRequest !== null) {
                $callback = $beforeRequest;
                $beforeRequest = null;
                $callback();
            }
            return $request;
        });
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
            new Config(['app' => ['base_url' => '/']]),
            new AuditLogger($this->db)
        );
    }

}
