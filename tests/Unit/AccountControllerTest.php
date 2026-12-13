<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AccountController;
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

/** Compte 1 : administrateur connecté ; 2 : utilisateur ; 3 : désactivé. */
class AccountControllerTest extends TestCase
{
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
            "INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role, deleted_at) VALUES
                (1, 'Admin', 'admin@example.test', 'x', 'administrateur', NULL),
                (2, 'Aina', 'aina@example.test', 'x', 'utilisateur', NULL),
                (3, 'Ancien', 'ancien@example.test', 'x', 'utilisateur', '2026-01-01')"
        );
    }

    public function testListShowsActiveAccountsOnly(): void
    {
        $this->controller()->index();
        $this->assertSame([1, 2], array_map('intval', array_column($this->viewData['accounts'], 'id')));
    }

    public function testRoleIsChanged(): void
    {
        $this->controller(['role' => 'gestionnaire'])->changeRole(2);

        $this->assertSame('gestionnaire', $this->account(2)['role']);
        $this->assertSame('/admin/comptes', $this->redirect);
    }

    public function testAccountIsDisabledWithoutBeingErased(): void
    {
        $this->controller()->disable(2);

        $this->assertNotNull($this->account(2)['deleted_at']);
        $this->assertSame('/admin/comptes', $this->redirect);
    }

    /**
     * @dataProvider refusals
     * @param array<string, mixed> $data
     */
    public function testRefusalChangesNothing(string $action, int $id, array $data, int $status): void
    {
        $before = $this->db->fetchAll('SELECT * FROM utilisateurs');
        $this->controller($data)->$action($id);

        $this->assertSame($status, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertEquals($before, $this->db->fetchAll('SELECT * FROM utilisateurs'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: array<string, mixed>, 3: int}>
     */
    public function refusals(): array
    {
        $role = ['role' => 'gestionnaire'];

        return [
            'son propre rôle' => ['changeRole', 1, $role, 403],
            'son propre compte' => ['disable', 1, [], 403],
            'rôle inconnu' => ['changeRole', 2, ['role' => 'chef'], 422],
            'rôle tableau' => ['changeRole', 2, ['role' => ['x']], 422],
            'rôle, jeton faux' => ['changeRole', 2, $role + ['csrf_token' => 'faux'], 403],
            'désactiver, jeton faux' => ['disable', 2, ['csrf_token' => 'faux'], 403],
            'compte inexistant' => ['changeRole', 99, $role, 404],
            'compte déjà désactivé' => ['disable', 3, [], 404],
        ];
    }

    private function account(int $id): Collection
    {
        $row = $this->db->fetchRow('SELECT role, deleted_at FROM utilisateurs WHERE id = ?', [$id]);
        $this->assertNotNull($row);

        return $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function controller(array $data = []): AccountController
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

        return new AccountController(
            $app,
            $this->db,
            new Auth($this->db, $session),
            $session,
            new Config(['app' => ['base_url' => '/']]),
            new AuditLogger($this->db)
        );
    }
}
