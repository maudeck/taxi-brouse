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

    /** @var Session */
    private $session;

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

    /** @dataProvider roleChanges */
    public function testRoleIsChanged(string $before, string $after): void
    {
        $this->db->runQuery('UPDATE utilisateurs SET role = ? WHERE id = 2', [$before]);
        $this->controller(['role' => $after])->changeRole(2);

        $this->assertSame($after, $this->account(2)['role']);
        $this->assertSame('/admin/comptes', $this->redirect);
        $event = $this->db->fetchRow('SELECT * FROM journal_actions');
        $this->assertNotNull($event);
        $this->assertSame('account.role_changed', $event['action']);
        $this->assertSame(1, (int) $event['utilisateur_id']);
        $this->assertSame('utilisateur', $event['entite_type']);
        $this->assertSame(2, (int) $event['entite_id']);
    }

    /** @return array<string, array{string, string}> */
    public function roleChanges(): array
    {
        $cases = [];
        foreach (['utilisateur', 'gestionnaire', 'administrateur'] as $before) {
            foreach (['utilisateur', 'gestionnaire', 'administrateur'] as $after) {
                if ($before !== $after) {
                    $cases[$before . ' vers ' . $after] = [$before, $after];
                }
            }
        }
        return $cases;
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
            'rôle, jeton absent' => ['changeRole', 2, $role + ['csrf_token' => null], 403],
            'désactiver, jeton faux' => ['disable', 2, ['csrf_token' => 'faux'], 403],
            'compte inexistant' => ['changeRole', 99, $role, 404],
            'compte déjà désactivé' => ['disable', 3, [], 404],
        ];
    }

    /** @dataProvider roles */
    public function testSubmittingTheExistingRoleDoesNotCreateAnEvent(string $role): void
    {
        $this->db->runQuery('UPDATE utilisateurs SET role = ? WHERE id = 2', [$role]);
        $this->controller(['role' => $role])->changeRole(2);

        $this->assertSame($role, $this->account(2)['role']);
        $this->assertSame('/admin/comptes', $this->redirect);
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @return array<string, array{string}> */
    public function roles(): array
    {
        return [
            'utilisateur' => ['utilisateur'],
            'gestionnaire' => ['gestionnaire'],
            'administrateur' => ['administrateur'],
        ];
    }

    /** @dataProvider nonAdminRoles */
    public function testNonAdministratorCannotChangeRoles(string $role): void
    {
        $this->db->runQuery('UPDATE utilisateurs SET role = ? WHERE id = 2', [$role]);
        $before = $this->db->fetchAll('SELECT * FROM utilisateurs');
        $this->controller(['role' => 'gestionnaire'], 2)->changeRole(1);

        $this->assertSame(403, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertEquals($before, $this->db->fetchAll('SELECT * FROM utilisateurs'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @return array<string, array{string}> */
    public function nonAdminRoles(): array
    {
        return ['utilisateur' => ['utilisateur'], 'gestionnaire' => ['gestionnaire']];
    }

    public function testSubmittedAuditMetadataAndSecretsAreIgnored(): void
    {
        $this->controller([
            'role' => 'gestionnaire', 'action' => 'fausse.action',
            'utilisateur_id' => 2, 'entite_type' => 'client', 'entite_id' => 999,
            'created_at' => '2000-01-01 00:00:00', 'mot_de_passe' => 'secret-non-journalise',
            'email' => 'secret@example.test',
        ])->changeRole(2);

        $event = $this->db->fetchRow('SELECT * FROM journal_actions');
        $this->assertNotNull($event);
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertSame('account.role_changed', $event['action']);
        $this->assertSame(1, (int) $event['utilisateur_id']);
        $this->assertSame('utilisateur', $event['entite_type']);
        $this->assertSame(2, (int) $event['entite_id']);
        $this->assertNotSame('2000-01-01 00:00:00', $event['created_at']);
        foreach (['valid-token', 'secret-non-journalise', 'secret@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) json_encode($event));
        }
    }

    /** @dataProvider auditFailures */
    public function testAuditFailureRollsBackRoleChangeAndAllowsRetry(string $failure): void
    {
        if ($failure === 'missing') {
            $this->db->exec('DROP TABLE journal_actions');
        } else {
            $this->db->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON journal_actions
                             BEGIN SELECT RAISE(ABORT, 'erreur audit interne'); END");
        }
        $this->controller(['role' => 'gestionnaire'])->changeRole(2);

        $this->assertSame(503, $this->status);
        $this->assertSame('utilisateur', $this->account(2)['role']);
        $this->assertSame('', $this->redirect);
        $this->assertFalse($this->db->inTransaction());
        $this->assertSame('valid-token', $this->session->get('auth_csrf_token'));
        $this->assertEmpty($this->session->get('account_flash_success'));
        $this->assertStringContainsString('Aucun rôle n’a été modifié', (string) $this->viewData['flash_error']);
        foreach (['SQLSTATE', 'journal_actions', 'erreur audit interne'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, (string) $this->viewData['flash_error']);
        }
        if ($failure === 'missing') {
            $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/migrations/20261213000000_create_journal_actions.sql'));
        } else {
            $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
            $this->db->exec('DROP TRIGGER reject_audit');
        }
        $this->controller(['role' => 'gestionnaire'])->changeRole(2);
        $this->assertSame('gestionnaire', $this->account(2)['role']);
        $this->assertSame('/admin/comptes', $this->redirect);
        $beforeReplay = $this->db->fetchAll('SELECT * FROM journal_actions');
        $this->assertCount(1, $beforeReplay);
        $this->controller(['role' => 'gestionnaire'])->changeRole(2);
        $this->assertEquals($beforeReplay, $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @return array<string, array{string}> */
    public function auditFailures(): array
    {
        return ['table absente' => ['missing'], 'écriture refusée' => ['constraint']];
    }

    /** @dataProvider concurrentChanges */
    public function testStaleRequestDoesNotOverwriteAChangedAccountOrUseRevokedRights(string $sql): void
    {
        $afterOtherChange = [];
        $controller = $this->controller(['role' => 'gestionnaire'], 1, function () use ($sql, &$afterOtherChange): void {
            $this->db->exec($sql);
            $afterOtherChange = $this->db->fetchAll('SELECT * FROM utilisateurs');
        });
        $controller->changeRole(2);

        $this->assertSame(409, $this->status);
        $this->assertSame('', $this->redirect);
        $this->assertEquals($afterOtherChange, $this->db->fetchAll('SELECT * FROM utilisateurs'));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    /** @return array<string, array{string}> */
    public function concurrentChanges(): array
    {
        return [
            'rôle cible modifié' => ["UPDATE utilisateurs SET role = 'administrateur' WHERE id = 2"],
            'cible désactivée' => ['UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2'],
            'administrateur rétrogradé' => ["UPDATE utilisateurs SET role = 'gestionnaire' WHERE id = 1"],
            'administrateur désactivé' => ['UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP WHERE id = 1'],
        ];
    }

    public function testNoRoleEventIsRecordedWhenTheUpdateAffectsNoRow(): void
    {
        $this->db->exec('CREATE TRIGGER ignore_role BEFORE UPDATE OF role ON utilisateurs
                         WHEN NEW.id = 2 BEGIN SELECT RAISE(IGNORE); END');
        $this->controller(['role' => 'gestionnaire'])->changeRole(2);

        $this->assertSame(409, $this->status);
        $this->assertSame('utilisateur', $this->account(2)['role']);
        $this->assertSame('', $this->redirect);
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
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
    private function controller(array $data = [], int $userId = 1, ?callable $beforeRequest = null): AccountController
    {
        $this->status = 0;
        $this->redirect = '';
        $this->viewData = [];
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        $this->session = $session;
        $session->set('auth_user_id', $userId);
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
        $app->method('request')->willReturnCallback(static function () use ($request, &$beforeRequest): Request {
            if ($beforeRequest !== null) {
                $callback = $beforeRequest;
                $beforeRequest = null;
                $callback();
            }
            return $request;
        });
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
