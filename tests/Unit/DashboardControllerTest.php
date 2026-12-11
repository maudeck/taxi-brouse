<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\DashboardController;
use App\Controller\ReservationController;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Utilise schema.sql et seed.sql, dont les dates sont relatives à aujourd'hui.
 */
class DashboardControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var array<string, mixed> */
    private $viewData = [];

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $root = dirname(__DIR__, 2);
        $this->db->exec((string) file_get_contents($root . '/schema.sql'));
        $this->db->exec((string) file_get_contents($root . '/seed.sql'));
    }

    public function testDefaultPeriodMatchesSeedData(): void
    {
        $this->dashboard();

        $this->assertSame(gmdate('Y-m-d', time() - 29 * 86400), $this->viewData['date_from']);
        $this->assertSame(gmdate('Y-m-d'), $this->viewData['date_to']);
        $this->assertSame(84000, $this->viewData['amount']);
        $this->assertSame(7, $this->viewData['reservations_today']);
        $this->assertSame(2, $this->viewData['pending']);
        $this->assertCount(30, $this->viewData['chart']['points']);
    }

    public function testTotalsMatchTheLinkedLists(): void
    {
        $this->dashboard();
        $dashboard = $this->viewData;

        foreach (
            [
                'reservations_today' => ['reservations_url', 'total'],
                'pending' => ['pending_url', 'total'],
                'amount' => ['amount_url', 'total_ariary'],
            ] as $figure => [$url, $listTotal]
        ) {
            parse_str((string) parse_url($dashboard[$url], PHP_URL_QUERY), $query);
            /** @var array<string, mixed> $query */
            $this->list($query);
            $this->assertSame($dashboard[$figure], $this->viewData[$listTotal], $figure);
        }
    }

    public function testPeriodIncludesBothBoundariesOnly(): void
    {
        $this->db->exec(
            "DELETE FROM lignes_reservation; DELETE FROM reservations;
             INSERT INTO reservations (id, client_id, cree_par_id, statut, created_at) VALUES
                (1, 1, 2, 'effectuee', '2026-03-09 23:59:59'),
                (2, 1, 2, 'effectuee', '2026-03-10 00:00:00'),
                (3, 1, 2, 'effectuee', '2026-03-12 23:59:59'),
                (4, 1, 2, 'effectuee', '2026-03-13 00:00:00'),
                (5, 1, 2, 'validee', '2026-03-11 12:00:00'),
                (6, 1, 2, 'annulee', '2026-03-11 12:00:00');
             INSERT INTO lignes_reservation (reservation_id, depart_id, nombre_places, prix_unitaire_ariary) VALUES
                (1, 4, 1, 1), (2, 4, 1, 10), (2, 1, 2, 10), (3, 4, 1, 100),
                (4, 4, 1, 1000), (5, 4, 1, 10000), (6, 4, 1, 100000);"
        );

        $this->dashboard(['date_from' => '2026-03-10', 'date_to' => '2026-03-12']);

        $this->assertSame(130, $this->viewData['amount']);
        $this->assertSame(['2026-03-10' => 30, '2026-03-12' => 100], $this->viewData['days']);
        $points = $this->viewData['chart']['points'];
        $this->assertSame([90.0, 395.0, 700.0], array_column($points, 'x'));
        $this->assertSame([144.5, 200.0, 15.0], array_column($points, 'y'));
    }

    public function testOnlyRemainingDeparturesOfTheDayAreCounted(): void
    {
        $this->db->exec("UPDATE departs SET date_depart = datetime('now', '-1 hour'),
                         date_arrivee_prevue = datetime('now', '+2 days')");
        $this->dashboard();
        $this->assertSame(0, $this->viewData['departures_today']);

        // Dernière seconde du jour : départs 1, 2, 3 et 6 ; le 4 est effectué, le 5 annulé.
        $this->db->exec("UPDATE departs SET date_depart = date('now') || ' 23:59:59',
                         date_arrivee_prevue = datetime('now', '+2 days')");
        $this->dashboard();
        $this->assertSame(4, $this->viewData['departures_today']);

        $this->db->exec("UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1");
        $this->dashboard();
        $this->assertSame(3, $this->viewData['departures_today']);
    }

    /**
     * @dataProvider invalidPeriods
     * @param array<string, mixed> $query
     */
    public function testInvalidPeriodFallsBackToDefault(array $query): void
    {
        $this->dashboard($query);

        $this->assertNotSame('', $this->viewData['period_error']);
        $this->assertSame(gmdate('Y-m-d'), $this->viewData['date_to']);
        $this->assertSame(84000, $this->viewData['amount']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public function invalidPeriods(): array
    {
        return [
            'inversée' => [['date_from' => '2026-03-12', 'date_to' => '2026-03-10']],
            'date inexistante' => [['date_from' => '2026-02-31', 'date_to' => '2026-03-10']],
            'fin absente' => [['date_from' => '2026-03-10']],
            'tableau' => [['date_from' => ['x'], 'date_to' => '2026-03-10']],
            'trop longue' => [['date_from' => '2020-01-01', 'date_to' => '2026-03-10']],
        ];
    }

    public function testEmptyPeriodAndSingleDay(): void
    {
        $this->dashboard(['date_from' => '2020-01-01', 'date_to' => '2020-01-01']);

        $this->assertSame('', $this->viewData['period_error']);
        $this->assertSame(0, $this->viewData['amount']);
        $this->assertSame([], $this->viewData['days']);
        $this->assertCount(1, $this->viewData['chart']['points']);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function dashboard(array $query = []): void
    {
        (new DashboardController(
            $this->app($query),
            $this->db,
            new Config(['app' => ['base_url' => '/']])
        ))->index();
    }

    /**
     * @param array<string, mixed> $query
     */
    private function list(array $query): void
    {
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $session->set('auth_user_id', 2);
        (new ReservationController(
            $this->app($query),
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']])
        ))->index();
    }

    /**
     * @param array<string, mixed> $query
     */
    private function app(array $query): Engine
    {
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->query = new Collection($query);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('render')->willReturnCallback(function (string $view, array $data): void {
            $this->viewData = $data;
        });

        return $app;
    }
}
