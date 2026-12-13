<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ReservationController;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Comptes : 1 gestionnaire, 2 et 3 utilisateurs liés aux clients 1 et 2, 4 sans fiche.
 * Départs : 1 (30 000 Ar, 10 places), 2 (50 000 Ar, 5 places), 3 déjà passé.
 */
class ReservationControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var int Dernier code HTTP, 0 si aucun */
    private $status = 0;

    /** @var string Dernière vue affichée */
    private $view = '';

    /** @var array<string, mixed> */
    private $viewData = [];

    /** @var string Dernière redirection */
    private $redirect = '';

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->db->exec(
            "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role) VALUES
                (1, 'Gest', 'g@example.test', 'x', 'gestionnaire'),
                (2, 'Aina', 'a@example.test', 'x', 'utilisateur'),
                (3, 'Soa', 's@example.test', 'x', 'utilisateur'),
                (4, 'Neuf', 'n@example.test', 'x', 'utilisateur');
             INSERT INTO clients (id, utilisateur_id, nom, telephone) VALUES
                (1, 2, 'Aina', '0340000001'), (2, 3, 'Soa', '0340000002');
             INSERT INTO chauffeurs (id, nom, telephone, numero_permis) VALUES (1, 'Rado', '0320000001', 'P1');
             INSERT INTO vehicules (id, immatriculation, modele, nombre_places) VALUES (1, 'V1', 'Hiace', 15);
             INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES
                (1, 'Tana', 'Antsirabe', 240), (2, 'Antsirabe', 'Tana', 240);
             INSERT INTO departs (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                date_arrivee_prevue, prix_place_ariary, capacite) VALUES
                (1, 1, 1, 1, datetime('now', '+1 day'), datetime('now', '+2 days'), 30000, 10),
                (2, 2, 1, 1, datetime('now', '+3 days'), datetime('now', '+4 days'), 50000, 5),
                (3, 1, 1, 1, datetime('now', '-2 days'), datetime('now', '-1 day'), 30000, 10);"
        );
    }

    public function testStoreCreatesLinesAndPersistsSelectedSeatNumbers(): void
    {
        $this->controller(2, ['places' => ['1' => '2', '2' => '1']])->store();

        $this->assertSame('/reservations/1', $this->redirect);
        $this->assertSame([[1, 2, 30000], [2, 1, 50000]], $this->linesOf(1));
        $this->assertSame([1, 2], $this->seatNumbersOf(1, 1));
        $this->assertSame([1], $this->seatNumbersOf(1, 2));

        // Le tarif du départ change : le total de la réservation ne bouge pas.
        $this->db->exec('UPDATE departs SET prix_place_ariary = 99000');
        $this->controller(2)->show(1);
        $this->assertSame(110000, $this->viewData['total']);
        $this->assertSame('1, 2', $this->viewData['lines'][0]['sieges']);
    }

    /**
     * @dataProvider invalidPlaces
     * @param mixed $places
     */
    public function testStoreRejectsInvalidSeatSelectionsAndWritesNothing($places, string $field): void
    {
        $this->controller(2, ['places' => $places])->store();

        $this->assertSame(422, $this->status);
        $this->assertSame([$field], array_keys($this->viewData['errors']));
        $this->assertSame(0, $this->rowCount('reservations'));
        $this->assertSame(0, $this->rowCount('lignes_reservation'));
        $this->assertSame(0, $this->rowCount('sieges_reservation'));
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public function invalidPlaces(): array
    {
        return [
            'rien' => [['1' => '0', '2' => ''], 'seats'],
            'pas un tableau' => ['1', 'seats'],
            'négatif' => [['1' => '-1'], 'seats_1'],
            'décimal' => [['1' => '1.5'], 'seats_1'],
            'tableau imbriqué' => [['1' => ['1']], 'seats_1'],
            'trop de places' => [['1' => '11'], 'seats_1'],
            'deuxième ligne invalide' => [['1' => '1', '2' => '6'], 'seats_2'],
            'départ passé' => [['3' => '1'], 'seats'],
            'départ inconnu' => [['99' => '1'], 'seats'],
        ];
    }

    public function testCancelledSeatsBecomeFreeAgain(): void
    {
        $this->reserve(2, ['2' => '5']);
        $this->controller(3, ['places' => ['2' => '1']])->store();
        $this->assertSame(422, $this->status);

        $this->controller(2, ['statut' => 'annulee'])->changeStatus(1);
        $this->controller(3, ['places' => ['2' => '1']])->store();
        $this->assertSame(2, $this->rowCount('reservations'));
    }

    public function testStatusChangesAreRecordedInHistoryAndAuditLog(): void
    {
        $this->reserve(2, ['1' => '1']);
        $this->controller(1, ['statut' => 'validee'])->changeStatus(1);

        $history = $this->db->fetchRow(
            'SELECT old_status, new_status, changed_by_id
             FROM reservation_status_history WHERE reservation_id = 1'
        );
        $this->assertNotNull($history);
        $this->assertSame('en_attente', $history['old_status']);
        $this->assertSame('validee', $history['new_status']);
        $this->assertSame(1, (int) $history['changed_by_id']);

        $audit = $this->db->fetchRow(
            "SELECT action, details FROM audit_log
             WHERE action = 'reservation_status_changed' AND target_id = 1"
        );
        $this->assertNotNull($audit);
        $this->assertSame('reservation_status_changed', $audit['action']);
        $this->assertStringContainsString('"new_status":"validee"', (string) $audit['details']);

        $this->controller(1)->show(1);
        $this->assertCount(1, $this->viewData['status_history']);
        $this->assertSame('en_attente', $this->viewData['status_history'][0]['old_status']);
    }

    public function testAnotherReservationCannotClaimAnOccupiedSeat(): void
    {
        $this->controller(2, ['seats' => ['2' => ['4']]])->store();
        $this->controller(3, ['seats' => ['2' => ['4']]])->store();

        $this->assertSame(422, $this->status);
        $this->assertSame(['seats_2'], array_keys($this->viewData['errors']));
        $this->assertSame(1, $this->rowCount('reservations'));
        $this->assertSame([4], $this->seatNumbersOf(1, 2));
    }

    public function testCreateKeepsTheRequestedDepartureHighlighted(): void
    {
        $this->controller(2, [], ['depart_id' => '2'])->create();

        $this->assertSame(2, $this->viewData['preferred_departure_id']);
        $this->assertCount(1, $this->viewData['departures']);
        $this->assertSame(2, (int) $this->viewData['departures'][0]['id']);
    }

    public function testManagerReservationFormProvidesActiveClientsForAutocomplete(): void
    {
        $this->db->runQuery('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2');

        $this->controller(1)->create();

        $this->assertTrue($this->viewData['ask_client']);
        $this->assertCount(1, $this->viewData['clients']);
        $this->assertSame('Aina', (string) $this->viewData['clients'][0]['nom']);
    }

    public function testCreateWithoutDepartureOnlyOffersDepartureChoices(): void
    {
        $this->controller(2)->create();

        $this->assertNull($this->viewData['preferred_departure_id']);
        $this->assertCount(2, $this->viewData['departures']);
    }

    public function testEditKeepsOwnSeatsSelectedAndShowsThemAsUnavailableToOthers(): void
    {
        $this->controller(2, ['seats' => ['1' => ['8']]])->store();
        $this->controller(2)->edit(1);

        $this->assertSame([1 => [8]], $this->viewData['selected_seats']);
        $this->assertSame([], $this->viewData['occupied_seats'][1] ?? []);

        $this->controller(3)->create();
        $this->assertSame([8], $this->viewData['occupied_seats'][1]);
    }

    public function testUpdateReplacesSeatsWithoutChangingTheCopiedPrice(): void
    {
        $this->controller(2, ['seats' => ['1' => ['1', '2']]])->store();
        $this->db->exec('UPDATE departs SET prix_place_ariary = 99000');
        $this->controller(2, ['seats' => ['1' => ['6', '9', '10']]])->update(1);

        $this->assertSame([6, 9, 10], $this->seatNumbersOf(1, 1));
        $this->assertSame([[1, 3, 30000]], $this->linesOf(1));
    }

    public function testDuplicateSeatInOneSubmissionIsRejected(): void
    {
        $this->controller(2, ['seats' => ['1' => ['3', '3']]])->store();

        $this->assertSame(422, $this->status);
        $this->assertArrayHasKey('seats_1', $this->viewData['errors']);
        $this->assertSame(0, $this->rowCount('reservations'));
    }

    public function testCancellationReleasesSeatsForAnotherCustomer(): void
    {
        $this->controller(2, ['seats' => ['1' => ['7']]])->store();
        $this->controller(2, ['statut' => 'annulee'])->changeStatus(1);
        $this->controller(3, ['seats' => ['1' => ['7']]])->store();

        $this->assertSame(2, $this->rowCount('reservations'));
        $this->assertSame(1, $this->rowCount('sieges_reservation'));
        $this->assertSame(7, $this->seatNumbersOf(2, 1)[0]);
    }

    public function testUpdateRecalculatesTotalAndKeepsOldPrice(): void
    {
        $this->reserve(2, ['1' => '2', '2' => '1']);
        $this->db->exec('UPDATE departs SET prix_place_ariary = 99000');

        $this->controller(2, ['places' => ['1' => '10', '2' => '0']])->update(1);

        $this->assertSame([[1, 10, 30000]], $this->linesOf(1));
        $this->controller(2)->show(1);
        $this->assertSame(300000, $this->viewData['total']);
    }

    public function testUserCannotTouchSomeoneElsesReservation(): void
    {
        $this->reserve(2, ['1' => '2']);
        foreach (['show', 'edit', 'update', 'changeStatus'] as $action) {
            $this->controller(3, ['places' => ['1' => '9'], 'statut' => 'annulee'])->$action(1);
            $this->assertSame(403, $this->status, $action);
            $this->assertSame('errors/forbidden', $this->view, $action);
        }

        $this->assertSame([[1, 2, 30000]], $this->linesOf(1));
        $this->assertSame('en_attente', $this->statusOf(1));
        $this->controller(3)->index();
        $this->assertCount(0, $this->viewData['reservations']);
        $this->controller(1)->index();
        $this->assertCount(1, $this->viewData['reservations']);
    }

    public function testIndexCombinesTextStatusAndDateFiltersAndPreservesThemInPagination(): void
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');
        for ($index = 1; $index <= 12; $index++) {
            $this->db->runQuery(
                'INSERT INTO reservations (client_id, cree_par_id, statut, created_at)
                 VALUES (1, 1, \'validee\', ?)',
                [$today . ' 12:00:00']
            );
            $reservationId = (int) $this->db->lastInsertId();
            $this->db->runQuery(
                'INSERT INTO lignes_reservation
                    (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
                 VALUES (?, 1, 1, ?)',
                [$reservationId, 30000 + ($index * 1000)]
            );
        }
        $this->db->runQuery(
            'INSERT INTO reservations (client_id, cree_par_id, statut, created_at)
             VALUES (2, 1, \'en_attente\', ?)',
            [$today . ' 12:00:00']
        );
        $otherId = (int) $this->db->lastInsertId();
        $this->db->runQuery(
            'INSERT INTO lignes_reservation
                (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
             VALUES (?, 2, 1, 50000)',
            [$otherId]
        );

        $this->controller(1, [], [
            'page' => '2',
            'q' => 'Antsirabe',
            'status' => 'validee',
            'date_from' => $today,
            'date_to' => $today,
            'sort' => 'total',
            'direction' => 'asc',
        ])->index();

        $this->assertCount(2, $this->viewData['reservations']);
        $this->assertSame(2, $this->viewData['page']);
        $this->assertSame(2, $this->viewData['last_page']);
        $this->assertSame('validee', $this->viewData['filters']['status']);
        $this->assertSame(41000, (int) $this->viewData['reservations'][0]['total_ariary']);
        $this->assertSame(42000, (int) $this->viewData['reservations'][1]['total_ariary']);
        $this->assertSame('', $this->viewData['next_url']);
        parse_str((string) parse_url($this->viewData['previous_url'], PHP_URL_QUERY), $previous);
        $this->assertSame('1', $previous['page']);
        $this->assertSame('Antsirabe', $previous['q']);
        $this->assertSame('validee', $previous['status']);
        $this->assertSame($today, $previous['date_from']);
        $this->assertSame($today, $previous['date_to']);
        $this->assertSame('total', $previous['sort']);
        $this->assertSame('asc', $previous['direction']);
    }

    public function testIndexRejectsUnknownStatusAndSortAndReturnsAnEmptyFilteredList(): void
    {
        $this->controller(1, [], [
            'q' => 'client inexistant',
            'status' => 'all; DELETE FROM reservations',
            'sort' => 'r.id DESC; DROP TABLE reservations',
            'direction' => 'sideways',
        ])->index();

        $this->assertSame([], $this->viewData['reservations']);
        $this->assertSame('', $this->viewData['filters']['status']);
        $this->assertSame('id', $this->viewData['filters']['sort']);
        $this->assertSame('desc', $this->viewData['filters']['direction']);
        $table = $this->db->fetchRow(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'reservations'"
        );
        $this->assertNotNull($table);
    }

    public function testUnknownReservationRenders404(): void
    {
        $this->controller(2)->show(99);
        $this->assertSame(404, $this->status);
    }

    /**
     * @dataProvider statusChanges
     */
    public function testStatusChanges(
        int $userId,
        string $from,
        string $to,
        bool $allowed,
        bool $departed = false
    ): void
    {
        $this->reserve(2, ['1' => '1']);
        $this->db->runQuery('UPDATE reservations SET statut = ?', [$from]);
        if ($departed) {
            $this->db->exec('DELETE FROM sieges_reservation');
            $this->db->exec('UPDATE lignes_reservation SET depart_id = 3');
        }
        $this->controller($userId, ['statut' => $to])->changeStatus(1);

        $this->assertSame($allowed ? $to : $from, $this->statusOf(1));
        $this->assertSame($allowed ? 0 : 409, $this->status);
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string, 3: bool, 4?: bool}>
     */
    public function statusChanges(): array
    {
        return [
            'gestionnaire valide' => [1, 'en_attente', 'validee', true],
            'gestionnaire effectue après le départ' => [1, 'validee', 'effectuee', true, true],
            'gestionnaire effectue avant le départ' => [1, 'validee', 'effectuee', false],
            'gestionnaire valide après le départ' => [1, 'en_attente', 'validee', false, true],
            'gestionnaire annule après le départ' => [1, 'en_attente', 'annulee', true, true],
            'gestionnaire annule' => [1, 'validee', 'annulee', true],
            'gestionnaire saute une étape' => [1, 'en_attente', 'effectuee', false],
            'annulée est final' => [1, 'annulee', 'validee', false],
            'statut inconnu' => [1, 'en_attente', 'x', false],
            'utilisateur annule avant validation' => [2, 'en_attente', 'annulee', true],
            'utilisateur annule après validation' => [2, 'validee', 'annulee', false],
            'utilisateur ne valide pas' => [2, 'en_attente', 'validee', false],
        ];
    }

    public function testValidatedReservationIsNotEditable(): void
    {
        $this->reserve(2, ['1' => '1']);
        $this->db->exec("UPDATE reservations SET statut = 'validee'");
        $this->controller(2, ['places' => ['1' => '3']])->update(1);

        $this->assertSame(409, $this->status);
        $this->assertSame([[1, 1, 30000]], $this->linesOf(1));
    }

    public function testInvalidCsrfTokenIsRejected(): void
    {
        $this->reserve(2, ['1' => '1']);
        $bad = ['csrf_token' => 'faux', 'places' => ['1' => '3'], 'statut' => 'annulee'];
        $this->controller(2, $bad)->store();
        $this->assertSame(403, $this->status);
        $this->controller(2, $bad)->update(1);
        $this->controller(2, $bad)->changeStatus(1);

        $this->assertSame(1, $this->rowCount('reservations'));
        $this->assertSame([[1, 1, 30000]], $this->linesOf(1));
        $this->assertSame('en_attente', $this->statusOf(1));
    }

    public function testReservationWithPastDepartureIsNotEditable(): void
    {
        $this->reserve(2, ['1' => '1']);
        $this->db->exec('DELETE FROM sieges_reservation');
        $this->db->exec('UPDATE lignes_reservation SET depart_id = 3');
        $this->controller(2, ['places' => ['1' => '3']])->update(1);

        $this->assertSame(409, $this->status);
        $this->assertSame([[3, 1, 30000]], $this->linesOf(1));
    }

    public function testInvalidUpdateKeepsLinesAndSubmittedValues(): void
    {
        $this->reserve(2, ['1' => '2', '2' => '1']);
        $this->controller(2, ['places' => ['1' => '3', '2' => '99']])->update(1);

        $this->assertSame(422, $this->status);
        $this->assertSame(['seats_2'], array_keys($this->viewData['errors']));
        $this->assertSame([
            1 => ['1', '2', '3'],
            2 => array_map('strval', range(1, 99)),
        ], $this->viewData['selected_seats']);
        $this->assertSame([[1, 2, 30000], [2, 1, 50000]], $this->linesOf(1));
    }

    public function testSameFormCannotBeSentTwice(): void
    {
        $controller = $this->controller(2, ['places' => ['1' => '1']]);
        $controller->store();
        $controller->store();

        $this->assertSame(403, $this->status);
        $this->assertSame(1, $this->rowCount('reservations'));
    }

    public function testDeletedClientCannotReserve(): void
    {
        $this->db->exec("UPDATE clients SET deleted_at = '2026-01-01' WHERE id = 1");
        $this->controller(2, ['places' => ['1' => '1']])->store();
        $this->assertArrayHasKey('form', $this->viewData['errors']);

        $this->controller(1, ['places' => ['1' => '1'], 'client_id' => '1'])->store();
        $this->assertArrayHasKey('client_id', $this->viewData['errors']);
        $this->assertSame(0, $this->rowCount('reservations'));
    }

    public function testFirstReservationCreatesTheClientRecord(): void
    {
        $this->controller(4, ['places' => ['1' => '1'], 'telephone' => 'abc'])->store();
        $this->assertArrayHasKey('telephone', $this->viewData['errors']);

        $this->reserve(4, ['1' => '1'], ['telephone' => '0341234567']);
        $client = $this->db->fetchRow('SELECT nom, telephone FROM clients WHERE utilisateur_id = 4');
        $this->assertNotNull($client);
        $this->assertSame('Neuf', $client['nom']);
    }

    public function testManagerMustChooseAClientAndUserCannot(): void
    {
        $this->controller(1, ['places' => ['1' => '1']])->store();
        $this->assertArrayHasKey('client_id', $this->viewData['errors']);

        // Un utilisateur qui envoie client_id réserve quand même pour lui.
        $this->reserve(2, ['1' => '1'], ['client_id' => '2']);
        $row = $this->db->fetchRow('SELECT client_id FROM reservations WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row['client_id']);
    }

    /**
     * @param array<int|string, string> $places
     * @param array<string, string> $extra
     */
    private function reserve(int $userId, array $places, array $extra = []): void
    {
        $this->controller($userId, ['places' => $places] + $extra)->store();
        $this->assertNotSame('', $this->redirect);
        $this->redirect = '';
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $query
     */
    private function controller(int $userId, array $data = [], array $query = []): ReservationController
    {
        $this->status = 0;
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_user_id', $userId);
        $session->set('auth_csrf_token', 'valid-token');

        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        if (array_key_exists('places', $data) && !array_key_exists('seats', $data)) {
            $data['seats'] = $this->placeCountsToSeats($data['places']);
        }
        $request->data = new Collection($data + ['csrf_token' => 'valid-token']);
        $request->query = new Collection($query);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->method('status')->willReturnCallback(function (int $code) use ($response): Response {
            $this->status = $code;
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

        return new ReservationController(
            $app,
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    /**
     * @return array<int, array<int, int>>
     */
    private function linesOf(int $id): array
    {
        $lines = [];
        $rows = $this->db->fetchAll(
            'SELECT depart_id, nombre_places, prix_unitaire_ariary FROM lignes_reservation
             WHERE reservation_id = ? ORDER BY depart_id',
            [$id]
        );
        foreach ($rows as $row) {
            $lines[] = [(int) $row['depart_id'], (int) $row['nombre_places'], (int) $row['prix_unitaire_ariary']];
        }

        return $lines;
    }

    /**
     * Converts the old quantity-oriented test input into concrete seat numbers.
     *
     * @param mixed $submitted
     * @return mixed
     */
    private function placeCountsToSeats($submitted)
    {
        if (!is_array($submitted)) {
            return $submitted;
        }

        $seats = [];
        foreach ($submitted as $departId => $value) {
            if (is_string($value) && trim($value) === '') {
                continue;
            }
            if (is_string($value) && $value === '0') {
                continue;
            }

            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $seats[$departId] = array_map('strval', range(1, (int) $value));
            } else {
                $seats[$departId] = [$value];
            }
        }

        return $seats;
    }

    /**
     * @return array<int, int>
     */
    private function seatNumbersOf(int $reservationId, int $departureId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT numero_place FROM sieges_reservation
             WHERE reservation_id = ? AND depart_id = ?
             ORDER BY numero_place',
            [$reservationId, $departureId]
        );

        return array_map(static function ($row): int {
            return (int) $row['numero_place'];
        }, $rows);
    }

    private function statusOf(int $id): string
    {
        $row = $this->db->fetchRow('SELECT statut FROM reservations WHERE id = ?', [$id]);

        return $row === null ? '' : (string) $row['statut'];
    }

    private function rowCount(string $table): int
    {
        $row = $this->db->fetchRow('SELECT COUNT(*) AS total FROM ' . $table);

        return $row === null ? 0 : (int) $row['total'];
    }
}
