<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuditController;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AuditControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;
    /** @var Auth */
    private $auth;
    /** @var int */
    private $status = 0;
    /** @var string */
    private $view = '';
    /** @var array<string, mixed> */
    private $data = [];

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $root = dirname(__DIR__, 2);
        $this->db->exec((string) file_get_contents($root . '/schema.sql'));
        $this->db->exec((string) file_get_contents($root . '/seed.sql'));
    }

    public function testEmptyJournalProvidesGuidanceAndAdministratorNavigation(): void
    {
        $this->index();

        $this->assertSame('audit/index', $this->view);
        $this->assertSame([], $this->data['events']);
        $this->assertSame(0, $this->data['total']);
        $this->assertSame(1, $this->data['page']);
        $this->assertSame(1, $this->data['last_page']);
        $html = $this->html();
        $this->assertStringContainsString('Le journal est vide.', $html);
        $this->assertStringContainsString('href="/taxi/admin/journal">Journal des actions</a>', $html);
        $this->assertStringNotContainsString('admin@example.test', $html);
    }

    /** @dataProvider forbiddenUsers */
    public function testNonAdministratorIsRefusedBeforeReadingTheJournal(?int $userId): void
    {
        $this->db->exec('DROP TABLE journal_actions');
        $this->index([], $userId);

        $this->assertSame(403, $this->status);
        $this->assertSame('errors/forbidden', $this->view);
        $this->assertSame([], $this->data);
        $this->assertStringNotContainsString('href="/taxi/admin/journal"', $this->html());
    }

    /** @return array<string, array{?int}> */
    public function forbiddenUsers(): array
    {
        return ['visiteur' => [null], 'gestionnaire' => [2], 'utilisateur' => [3]];
    }

    public function testPaginationIsStableAndLimitedOnTheServer(): void
    {
        for ($i = 0; $i < 35; $i++) {
            $this->event();
        }
        $before = $this->db->fetchAll('SELECT * FROM journal_actions');
        $this->index();
        $this->assertSame(35, $this->data['total']);
        $this->assertSame(2, $this->data['last_page']);
        $this->assertSame(range(35, 16), $this->ids());
        $this->assertSame('', $this->data['previous_url']);
        $this->assertSame('/taxi/admin/journal?page=2', $this->data['next_url']);

        $this->index(['page' => '2']);
        $this->assertSame(range(15, 1), $this->ids());
        $this->assertSame('/taxi/admin/journal?page=1', $this->data['previous_url']);
        $this->assertSame('', $this->data['next_url']);
        $this->assertEquals($before, $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    public function testNewestTimestampThenIdentifierDefinesTheOrder(): void
    {
        $this->event('entity.archived', 1, '2026-03-12 12:00:00');
        $this->event('entity.archived', 1, '2026-03-10 12:00:00');
        $this->event('entity.archived', 1, '2026-03-12 12:00:00');
        $this->index();

        $this->assertSame([3, 1, 2], $this->ids());
    }

    public function testCombinedFiltersMatchTheCountAndRemainInPaginationUrls(): void
    {
        for ($i = 0; $i < 23; $i++) {
            $this->event('account.role_changed', 1, '2026-03-10 12:00:00');
        }
        $this->event('entity.archived', 1, '2026-03-10 12:00:00');
        $this->event('account.role_changed', 2, '2026-03-10 12:00:00');
        $this->event('account.role_changed', 1, '2026-03-09 23:59:59');
        $this->event('account.role_changed', 1, '2026-03-12 00:00:00');
        $filters = ['action' => 'account.role_changed', 'user_id' => '1', 'date_from' => '2026-03-10', 'date_to' => '2026-03-11'];

        $this->index($filters);
        $this->assertSame(23, $this->data['total']);
        $this->assertSame(range(23, 4), $this->ids());
        parse_str((string) parse_url($this->data['next_url'], PHP_URL_QUERY), $next);
        $this->assertSame($filters + ['page' => '2'], $next);
        $this->index($next);
        $this->assertSame([3, 2, 1], $this->ids());
        parse_str((string) parse_url($this->data['previous_url'], PHP_URL_QUERY), $previous);
        $this->assertSame($filters + ['page' => '1'], $previous);
        $this->assertSame($filters, $this->data['filters']);
    }

    public function testDateRangeIncludesBothFullDaysInUtc(): void
    {
        foreach (['2026-03-09 23:59:59', '2026-03-10 00:00:00', '2026-03-11 23:59:59', '2026-03-12 00:00:00'] as $date) {
            $this->event('entity.archived', 1, $date);
        }
        $this->index(['date_from' => '2026-03-10', 'date_to' => '2026-03-11']);

        $this->assertSame([3, 2], $this->ids());
        $this->assertSame(2, $this->data['total']);
        $this->assertStringContainsString('11/03/2026 à 23:59:59', $this->html());
    }

    public function testAnonymousActionsCanBeFilteredWithoutIdentifyingAnAccount(): void
    {
        $this->event('auth.login_failed', null);
        $this->event();
        $this->index(['user_id' => 'anonymous']);

        $this->assertSame([1], $this->ids());
        $this->assertNull($this->data['events'][0]['utilisateur_id']);
        $this->assertStringContainsString('Non authentifié', $this->html());
    }

    public function testRestorationsHaveALabelAndCanBeFiltered(): void
    {
        $this->event('entity.restored', 2);
        $this->event('entity.archived', 2);
        $this->index(['action' => 'entity.restored', 'user_id' => '2']);
        $this->assertSame([1], $this->ids());
        $this->assertSame(1, $this->data['total']);
        $this->assertSame([], $this->data['errors']);
        $this->assertStringContainsString('value="entity.restored" selected', $this->html());
        $this->assertStringContainsString('Restauration / réactivation', $this->html());
    }

    public function testDeactivatedActorsAndTheirEventsRemainVisible(): void
    {
        $this->event('entity.archived', 2);
        $this->db->exec('UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2');
        $this->index(['user_id' => '2']);

        $this->assertSame([1], $this->ids());
        $this->assertNotNull($this->data['events'][0]['utilisateur_deleted_at']);
        $this->assertContains(2, array_map('intval', array_column($this->data['users'], 'id')));
        $this->assertStringContainsString('(désactivé)', $this->html());
    }

    public function testUnknownOrUnusedUserFilterShowsAnExplicitEmptyState(): void
    {
        $this->event();
        foreach (['4', '99999'] as $id) {
            $this->index(['user_id' => $id]);
            $this->assertSame(0, $this->data['total']);
            $this->assertSame([], $this->data['events']);
            $this->assertSame($id, $this->data['filters']['user_id']);
            $this->assertStringContainsString('Aucune action ne correspond à ces filtres.', $this->html());
            $this->assertStringContainsString('value="' . $id . '" selected', $this->html());
        }
    }

    /** @dataProvider invalidFilters
     * @param array<string, mixed> $filters
     */
    public function testInvalidFiltersDoNotReturnAnUnfilteredJournal(array $filters, string $field): void
    {
        $this->event();
        $this->index($filters);

        $this->assertSame(422, $this->status);
        $this->assertArrayHasKey($field, $this->data['errors']);
        $this->assertSame([], $this->data['events']);
        $this->assertSame(0, $this->data['total']);
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertStringContainsString('Corrigez les filtres', $this->html());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public function invalidFilters(): array
    {
        return [
            'action inconnue' => [['action' => 'inconnue'], 'action'],
            'injection action' => [['action' => "x' OR 1=1 --"], 'action'],
            'action tableau' => [['action' => ['entity.archived']], 'action'],
            'utilisateur tableau' => [['user_id' => ['1']], 'user_id'],
            'utilisateur négatif' => [['user_id' => '-1'], 'user_id'],
            'utilisateur nul' => [['user_id' => '0'], 'user_id'],
            'injection utilisateur' => [['user_id' => '1 OR 1=1'], 'user_id'],
            'date impossible' => [['date_from' => '2026-02-30'], 'date_from'],
            'format date' => [['date_to' => '13/12/2026'], 'date_to'],
            'date tableau' => [['date_from' => ['2026-12-13']], 'date_from'],
            'période inversée' => [['date_from' => '2026-12-14', 'date_to' => '2026-12-13'], 'date_to'],
        ];
    }

    /** @dataProvider pages
     * @param mixed $requested
     */
    public function testPageIsNormalizedAndClamped($requested, int $expected): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->event();
        }
        $this->index(['page' => $requested]);

        $this->assertSame($expected, $this->data['page']);
        $this->assertCount($expected === 1 ? 20 : 1, $this->data['events']);
    }

    /** @return array<string, array{mixed, int}> */
    public function pages(): array
    {
        return ['négative' => ['-3', 1], 'texte' => ['abc', 1], 'tableau' => [['2'], 1], 'trop grande' => ['999', 2]];
    }

    public function testDatabaseFailureDisplaysAGenericErrorInsteadOfAnEmptyJournal(): void
    {
        $this->db->exec('DROP TABLE journal_actions');
        $this->index();

        $this->assertSame(503, $this->status);
        $html = $this->html();
        $this->assertStringContainsString('momentanément indisponible', $html);
        $this->assertStringNotContainsString('SQLSTATE', $html);
        $this->assertStringNotContainsString('journal_actions', $html);
        $this->assertStringNotContainsString('Le journal est vide.', $html);
    }

    public function testRenderingEscapesNamesActionsAndFilterValuesAndExcludesAccountSecrets(): void
    {
        $this->db->runQuery('UPDATE utilisateurs SET nom = ? WHERE id = 2', ['<img src=x onerror=alert(1)>']);
        $this->event('<script>alert(1)</script>', 2);
        $this->index();

        $html = $this->html();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertArrayNotHasKey('mot_de_passe_hash', $this->data['events'][0]);
        $this->assertArrayNotHasKey('email', $this->data['events'][0]);

        $this->index(['date_from' => '"><script>alert(1)</script>']);
        $this->assertSame(422, $this->status);
        $this->assertStringNotContainsString('"><script>alert(1)</script>', $this->html());
    }

    /** @return array<int, int> */
    private function ids(): array
    {
        return array_map('intval', array_column($this->data['events'], 'id'));
    }

    private function event(string $action = 'entity.archived', ?int $actor = 1, string $date = '2026-12-13 12:00:00'): void
    {
        $anonymous = $action === 'auth.login_failed';
        $this->db->runQuery(
            'INSERT INTO journal_actions (action, utilisateur_id, entite_type, entite_id, created_at) VALUES (?, ?, ?, ?, ?)',
            [$action, $actor, $anonymous ? null : 'client', $anonymous ? null : 12, $date]
        );
    }

    /** @param array<string, mixed> $query */
    private function index(array $query = [], ?int $userId = 1): void
    {
        $this->status = 0;
        $this->data = [];
        $this->view = '';
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        if ($userId !== null) {
            $session->set('auth_user_id', $userId);
        }
        $this->auth = new Auth($this->db, $session);
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->query = new \flight\util\Collection($query);
        $response = $this->getMockBuilder(Response::class)->disableOriginalConstructor()->onlyMethods(['status'])->getMock();
        $response->method('status')->willReturnCallback(function (int $status) use ($response): Response {
            $this->status = $status;
            return $response;
        });
        $app = $this->getMockBuilder(Engine::class)->disableOriginalConstructor()
            ->addMethods(['request', 'response', 'render'])->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->method('render')->willReturnCallback(function (string $view, array $data): void {
            $this->view = $view;
            $this->data = $data;
        });
        (new AuditController($app, $this->db, $this->auth, new Config(['app' => ['base_url' => '/taxi']])))->index();
    }

    private function html(): string
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'));
        return $twig->render($this->view . '.twig', $this->data + [
            'base_url' => '/taxi/', 'auth' => $this->auth, 'csp_nonce' => 'test-nonce',
        ]);
    }
}
