<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\DashboardController;
use App\Controller\DepartureController;
use App\Controller\ReservationController;
use App\Utils\AuditLogger;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class DashboardAlertsTest extends TestCase
{
    /** @var SimplePdo */
    private $db;
    /** @var Auth */
    private $auth;
    /** @var array<string, mixed> */
    private $data = [];
    /** @var string */
    private $view = '';

    protected function setUp(): void
    {
        // Seule l'horloge des requêtes préparées est figée ; le SQL s'exécute en SQLite.
        $this->db = new class('sqlite::memory:') extends SimplePdo {
            public function runQuery(string $sql, array $params = []): \PDOStatement
            {
                return parent::runQuery(str_replace('CURRENT_TIMESTAMP', "'2030-01-15 12:00:00'", $sql), $params);
            }
        };
        $root = dirname(__DIR__, 2);
        $this->db->exec((string) file_get_contents($root . '/schema.sql'));
        $this->db->exec((string) file_get_contents($root . '/seed.sql'));
        $this->db->exec('DELETE FROM lignes_reservation; DELETE FROM reservations; DELETE FROM departs');
    }

    /** @dataProvider fillingRates */
    public function testNearlyFullThresholdMatchesTheLinkedList(int $capacity, int $seats, int $expected): void
    {
        $this->departure(1, $capacity);
        $this->booking(1, $seats > 0 ? [1 => $seats] : []);
        $this->render('dashboard');
        $this->assertSame(80, $this->data['nearly_full_percent']);
        $this->assertSame($expected, $this->data['nearly_full']);
        $url = $this->data['nearly_full_url'];
        $this->assertSame('/taxi/departs?availability=nearly_full', $url);
        $this->follow($url, 'departures');
        $this->assertSame($expected, $this->data['total']);
        $this->assertCount($expected, $this->data['departures']);
        $this->assertSame('nearly_full', $this->data['filters']['availability']);
    }

    /** @return array<string, array{int, int, int}> */
    public function fillingRates(): array
    {
        return [
            'vide' => [10, 0, 0], 'sous le seuil' => [10, 7, 0],
            'exactement 80 %' => [10, 8, 1], 'complet' => [10, 10, 1],
            'surcapacité historique' => [10, 12, 1],
            '75 %' => [4, 3, 0], '80 % petite capacité' => [5, 4, 1],
            'pas d’arrondi vers 80 %' => [9, 7, 0], 'fraction au-dessus du seuil' => [9, 8, 1],
        ];
    }

    public function testOnlyNonCancelledSeatsCountIncludingSeveralReservations(): void
    {
        $this->departure(1);
        $this->booking(1, [1 => 3], 'en_attente');
        $this->booking(2, [1 => 3], 'validee');
        $this->booking(3, [1 => 1], 'effectuee');
        $this->booking(4, [1 => 5], 'annulee');
        $this->render('dashboard');
        $this->assertSame(0, $this->data['nearly_full']);

        $this->db->exec('UPDATE lignes_reservation SET nombre_places = 2 WHERE reservation_id = 3');
        $this->db->exec('UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->render('dashboard');
        $this->assertSame(1, $this->data['nearly_full']);
        $this->follow($this->data['nearly_full_url'], 'departures');
        $this->assertSame(8, (int) $this->data['departures'][0]['places_reservees']);
        $this->assertSame(2, (int) $this->data['departures'][0]['places_disponibles']);
    }

    public function testNearlyFullExcludesPastCancelledCompletedAndArchivedDeparturesAndRoutes(): void
    {
        for ($id = 1; $id <= 6; $id++) {
            $this->departure($id);
            $this->booking($id, [$id => 8]);
        }
        $this->db->exec("UPDATE departs SET date_depart = '2030-01-15 11:59:59' WHERE id = 2;
                         UPDATE departs SET statut = 'annule' WHERE id = 3;
                         UPDATE departs SET statut = 'effectue' WHERE id = 4;
                         UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 5;
                         UPDATE departs SET trajet_id = 2 WHERE id = 6;
                         UPDATE trajets SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2");
        $this->render('dashboard');
        $this->assertSame(1, $this->data['nearly_full']);
        $this->follow($this->data['nearly_full_url'], 'departures');
        $this->assertSame([1], array_map('intval', array_column($this->data['departures'], 'id')));
    }

    /** @dataProvider lateReservations */
    public function testLatePendingRuleMatchesTheLinkedList(string $when, string $status, string $departureStatus, int $expected): void
    {
        $this->departure(1, 10, $when);
        $this->db->runQuery('UPDATE departs SET statut = ? WHERE id = 1', [$departureStatus]);
        $this->booking(1, [1 => 1], $status);
        $this->render('dashboard');
        $this->assertSame($expected, $this->data['late_pending']);
        $this->follow($this->data['late_pending_url'], 'reservations');
        $this->assertSame($expected, $this->data['total']);
        $this->assertCount($expected, $this->data['reservations']);
        $this->assertSame('late_pending', $this->data['filters']['attention']);
    }

    /** @return array<string, array{string, string, string, int}> */
    public function lateReservations(): array
    {
        return [
            'à venir' => ['+1 day', 'en_attente', 'programme', 0],
            'heure exacte' => ['+0 seconds', 'en_attente', 'programme', 0],
            'une seconde de retard' => ['-1 second', 'en_attente', 'programme', 1],
            'départ effectué' => ['-1 day', 'en_attente', 'effectue', 1],
            'départ annulé' => ['-1 day', 'en_attente', 'annule', 0],
            'réservation validée' => ['-1 day', 'validee', 'programme', 0],
            'réservation effectuée' => ['-1 day', 'effectuee', 'programme', 0],
            'réservation annulée' => ['-1 day', 'annulee', 'programme', 0],
        ];
    }

    public function testDepartureAtTheCurrentSecondStillMatchesTheUpcomingList(): void
    {
        $this->departure(1, 10, '+0 seconds');
        $this->booking(1, [1 => 8]);
        $this->render('dashboard');
        $this->assertSame(1, $this->data['nearly_full']);
        $this->assertSame(0, $this->data['late_pending']);
    }

    public function testLateReservationWithSeveralLinesIsCountedOnceAndArchivedHistoryRemainsVisible(): void
    {
        $this->departure(1, 10, '-1 day');
        $this->departure(2, 10, '-2 days');
        $this->departure(3);
        $this->booking(1, [1 => 1, 2 => 1, 3 => 1]);
        $this->booking(2, []);
        $this->db->exec('UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id IN (1, 2);
                         UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1;
                         UPDATE trajets SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1');
        $this->render('dashboard');
        $this->assertSame(1, $this->data['late_pending']);
        $this->follow($this->data['late_pending_url'], 'reservations');
        $this->assertSame(1, $this->data['total']);
        $this->assertSame(3, (int) $this->data['reservations'][0]['nombre_lignes']);
        $this->assertSame(3000, $this->data['total_ariary']);
    }

    public function testAlertsAreIndependentOfTheChartPeriodAndDoNotWriteAnything(): void
    {
        $this->departure(1);
        $this->departure(2, 10, '-1 day');
        $this->booking(1, [1 => 8, 2 => 1]);
        $before = $this->db->fetchAll('SELECT * FROM reservations');
        $this->render('dashboard', ['date_from' => '2020-01-01', 'date_to' => '2020-01-01']);
        $this->assertSame(0, $this->data['amount']);
        $this->assertSame(1, $this->data['nearly_full']);
        $this->assertSame(1, $this->data['late_pending']);
        $this->assertEquals($before, $this->db->fetchAll('SELECT * FROM reservations'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM historique_statuts_reservation'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    public function testNearlyFullPaginationPreservesCombinedFiltersAndTheFormSelection(): void
    {
        for ($id = 1; $id <= 12; $id++) {
            $this->departure($id);
            $this->booking($id, [$id => 8]);
        }
        $query = ['availability' => 'nearly_full', 'q' => 'Antsirabe',
            'date_from' => '2030-01-16', 'date_to' => '2030-01-16', 'sort' => 'price', 'direction' => 'desc'];
        $this->render('departures', $query);
        $this->assertSame(12, $this->data['total']);
        $this->assertCount(10, $this->data['departures']);
        parse_str((string) parse_url($this->data['next_url'], PHP_URL_QUERY), $next);
        /** @var array<string, mixed> $next */
        $this->assertEquals($query + ['page' => '2'], $next);
        $this->render('departures', $next);
        $this->assertSame(12, $this->data['total']);
        $this->assertCount(2, $this->data['departures']);
        $this->assertStringContainsString('value="nearly_full" selected', $this->html());
        $this->assertStringContainsString('80 % (complets inclus)', $this->html());
    }

    public function testLatePendingPaginationPreservesCombinedFiltersAndContradictoryStatusGivesNoResults(): void
    {
        $this->departure(1, 100, '-1 day');
        for ($id = 1; $id <= 12; $id++) {
            $this->booking($id, [1 => 1]);
        }
        $query = ['attention' => 'late_pending', 'q' => 'Antsirabe', 'status' => 'en_attente',
            'date_from' => '2030-01-15', 'date_to' => '2030-01-15', 'sort' => 'total', 'direction' => 'asc'];
        $this->render('reservations', $query);
        $this->assertSame(12, $this->data['total']);
        $this->assertSame(12000, $this->data['total_ariary']);
        parse_str((string) parse_url($this->data['next_url'], PHP_URL_QUERY), $next);
        /** @var array<string, mixed> $next */
        $this->assertEquals($query + ['page' => '2'], $next);
        $this->render('reservations', $next);
        $this->assertCount(2, $this->data['reservations']);
        $this->assertStringContainsString('value="late_pending" selected', $this->html());
        $this->render('reservations', ['attention' => 'late_pending', 'status' => 'validee']);
        $this->assertSame(0, $this->data['total']);
        $this->assertSame(0, $this->data['total_ariary']);
    }

    public function testCustomerFilterStillEnforcesOwnership(): void
    {
        $this->departure(1, 10, '-1 day');
        $this->booking(1, [1 => 1], 'en_attente', 1);
        $this->booking(2, [1 => 1], 'en_attente', 2);
        $this->db->exec('UPDATE clients SET utilisateur_id = 3 WHERE id = 1;
                         UPDATE clients SET utilisateur_id = 4 WHERE id = 2');
        $this->render('reservations', ['attention' => 'late_pending'], 3);
        $this->assertSame(1, $this->data['total']);
        $this->assertSame([1], array_map('intval', array_column($this->data['reservations'], 'id')));
    }

    /** @dataProvider malformedFilters
     * @param mixed $value
     */
    public function testMalformedAlertFiltersCannotInjectSql($value): void
    {
        $this->departure(1);
        $this->booking(1, [1 => 1]);
        $this->render('departures', ['availability' => $value]);
        $this->assertSame('', $this->data['filters']['availability']);
        $this->assertSame(1, $this->data['total']);
        $this->render('reservations', ['attention' => $value]);
        $this->assertSame('', $this->data['filters']['attention']);
        $this->assertSame(1, $this->data['total']);
    }

    /** @return array<string, array{mixed}> */
    public function malformedFilters(): array
    {
        return ['inconnue' => ['all'], 'tableau' => [['late_pending']],
            'injection' => ["late_pending' OR 1=1 --"]];
    }

    public function testAlertRenderingHasIconsTextLinksAndAnHonestEmptyState(): void
    {
        $this->render('dashboard');
        $this->assertStringContainsString('Aucune alerte pour le moment.', $this->html());
        $this->departure(1);
        $this->departure(2, 10, '-1 day');
        $this->booking(1, [1 => 8, 2 => 1]);
        $this->render('dashboard');
        $html = $this->html();
        $this->assertStringContainsString('aria-hidden="true">⚠', $html);
        $this->assertStringContainsString('aria-hidden="true">⏱', $html);
        $this->assertStringContainsString('1 départ(s) presque complet(s) ou complet(s)', $html);
        $this->assertStringContainsString('1 réservation(s) en attente à traiter', $html);
        $this->assertStringContainsString('href="/taxi/departs?availability=nearly_full"', $html);
        $this->assertStringContainsString('href="/taxi/reservations?attention=late_pending"', $html);
        $this->assertStringNotContainsString('Aucune alerte pour le moment.', $html);
    }

    private function departure(int $id, int $capacity = 10, string $when = '+1 day'): void
    {
        $this->db->runQuery(
            'INSERT INTO departs (id, trajet_id, vehicule_id, chauffeur_id, date_depart,
                date_arrivee_prevue, prix_place_ariary, capacite)
             VALUES (?, 1, 1, 1, datetime(CURRENT_TIMESTAMP, ?), datetime(CURRENT_TIMESTAMP, ?, \'+1 hour\'), 1000, ?)',
            [$id, $when, $when, $capacity]
        );
    }

    /** @param array<int, int> $lines */
    private function booking(int $id, array $lines, string $status = 'en_attente', int $clientId = 1): void
    {
        $this->db->runQuery('INSERT INTO reservations (id, client_id, cree_par_id, statut, created_at) VALUES (?, ?, 2, ?, CURRENT_TIMESTAMP)', [$id, $clientId, $status]);
        foreach ($lines as $departureId => $seats) {
            $this->db->runQuery(
                'INSERT INTO lignes_reservation (reservation_id, depart_id, nombre_places, prix_unitaire_ariary) VALUES (?, ?, ?, 1000)',
                [$id, $departureId, $seats]
            );
        }
    }

    private function follow(string $url, string $target): void
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        /** @var array<string, mixed> $query */
        $this->render($target, $query);
    }

    /** @param array<string, mixed> $query */
    private function render(string $target, array $query = [], int $actor = 2): void
    {
        $this->data = [];
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_user_id', $actor);
        $this->auth = new Auth($this->db, $session);
        $config = new Config(['app' => ['base_url' => '/taxi']]);
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->query = new Collection($query);
        $app = $this->getMockBuilder(Engine::class)->disableOriginalConstructor()->addMethods(['request', 'render'])->getMock();
        $app->method('request')->willReturn($request);
        $app->method('render')->willReturnCallback(function (string $view, array $data): void {
            $this->view = $view;
            $this->data = $data;
        });
        if ($target === 'departures') {
            (new DepartureController($app, $this->db, $this->auth, $session, $config, new AuditLogger($this->db)))->index();
        } elseif ($target === 'reservations') {
            (new ReservationController($app, $this->db, $this->auth, $session, $config))->index();
        } else {
            (new DashboardController($app, $this->db, $config))->index();
        }
    }

    private function html(): string
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'));
        return $twig->render($this->view . '.twig', $this->data + [
            'base_url' => '/taxi/', 'auth' => $this->auth, 'csp_nonce' => 'test-nonce',
        ]);
    }
}
