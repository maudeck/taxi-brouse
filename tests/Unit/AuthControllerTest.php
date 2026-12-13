<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Utils\Auth;
use App\Utils\AuditLogger;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuthControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Auth */
    private $auth;

    /** @var string|null */
    private $savePath;

    /** @var array<string, mixed> */
    private $viewData = [];

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->savePath = sys_get_temp_dir() . '/auth_test_' . bin2hex(random_bytes(6));
        $this->session = new Session([
            'start_session' => false,
            'test_mode' => true,
            'save_path' => $this->savePath,
        ]);
        $this->auth = new Auth($this->db, $this->session);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->savePath . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir((string) $this->savePath);
    }

    public function testRegisterHashesPasswordAndIgnoresSubmittedRole(): void
    {
        $this->post(['role' => 'administrateur'] + $this->registration())->register();

        $row = $this->db->fetchRow('SELECT * FROM utilisateurs');
        $this->assertNotNull($row);
        $this->assertSame('utilisateur', $row['role']);
        $this->assertSame('aina@example.test', $row['email']);
        $this->assertNotSame('motdepasse1', $row['mot_de_passe_hash']);
        $this->assertTrue(password_verify('motdepasse1', (string) $row['mot_de_passe_hash']));
        $this->assertNotNull($this->auth->user());
    }

    /**
     * @dataProvider invalidRegistrations
     * @param array<string, mixed> $override
     */
    public function testRegisterRejectsInvalidData(array $override, string $field): void
    {
        $this->addUser('pris@example.test', 'utilisateur');
        $this->post(
            $override + $this->registration(),
            422,
            'auth/register',
            $field
        )->register();

        $this->assertSame(1, $this->countUsers());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public function invalidRegistrations(): array
    {
        return [
            'nom vide' => [['nom' => ' '], 'nom'],
            'nom tableau' => [['nom' => ['x']], 'nom'],
            'e-mail invalide' => [['email' => 'abc'], 'email'],
            'e-mail déjà pris' => [['email' => 'PRIS@example.test'], 'email'],
            'mot de passe court' => [['mot_de_passe' => 'court'], 'mot_de_passe'],
            'mot de passe trop long' => [['mot_de_passe' => str_repeat('a', 73)], 'mot_de_passe'],
            'confirmation' => [['mot_de_passe_confirmation' => 'autre'], 'mot_de_passe_confirmation'],
        ];
    }

    public function testRegisterRejectsInvalidCsrfToken(): void
    {
        $this->auth->csrfToken();
        $this->post(['csrf_token' => 'faux'] + $this->registration(), 403, 'auth/register', 'form')->register();

        $this->assertSame(0, $this->countUsers());
    }

    public function testLoginOpensANewSession(): void
    {
        $id = $this->addUser('aina@example.test', 'gestionnaire');
        $oldSessionId = $this->session->id();

        $this->post($this->credentials('motdepasse1'))->login();

        $user = $this->auth->user();
        $this->assertNotNull($user);
        $this->assertSame($id, $user['id']);
        $this->assertNotSame($oldSessionId, $this->session->id());
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $this->addUser('aina@example.test', 'utilisateur');
        $this->post($this->credentials('mauvais'), 401, 'auth/login', 'form')->login();

        $this->assertNull($this->auth->user());
        $this->assertAnonymousFailureRecorded();
    }

    public function testLoginRejectsDeletedAccount(): void
    {
        $this->addUser('aina@example.test', 'utilisateur');
        $this->db->exec("UPDATE utilisateurs SET deleted_at = '2026-01-01'");
        $this->post($this->credentials('motdepasse1'), 401, 'auth/login', 'form')->login();

        $this->assertNull($this->auth->user());
        $this->assertAnonymousFailureRecorded();
    }

    public function testUnknownAccountProducesTheSameFailureAndAnonymousEvent(): void
    {
        $this->post($this->credentials('mauvais'), 401, 'auth/login', 'form')->login();

        $this->assertNull($this->auth->user());
        $this->assertAnonymousFailureRecorded();
    }

    public function testLoginWithInvalidCsrfDoesNotCreateAnAuthenticationEvent(): void
    {
        $this->post(['csrf_token' => 'faux'] + $this->credentials('mauvais'), 403, 'auth/login', 'form')->login();

        $this->assertNull($this->auth->user());
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM journal_actions'));
    }

    public function testSubmittedAuditFieldsAndSecretsCannotEnterTheJournal(): void
    {
        $id = $this->addUser('aina@example.test', 'utilisateur');
        $password = bin2hex(random_bytes(16));
        $data = $this->credentials($password) + [
            'utilisateur_id' => $id,
            'action' => 'account.role_changed',
            'entite_type' => 'utilisateur',
            'entite_id' => $id,
            'created_at' => '2000-01-01 00:00:00',
            'cookie' => 'cookie-a-ne-pas-stocker',
        ];
        $this->post($data, 401, 'auth/login', 'form')->login();

        $this->assertAnonymousFailureRecorded();
        $event = $this->db->fetchRow('SELECT * FROM journal_actions');
        $this->assertNotNull($event);
        $this->assertNotSame($data['created_at'], $event['created_at']);
        $stored = (string) json_encode($event->getData());
        foreach ([$password, $data['csrf_token'], $data['email'], $data['cookie']] as $secret) {
            $this->assertStringNotContainsString((string) $secret, $stored);
        }
    }

    public function testEachFailedAttemptAppendsAnEventWithoutChangingThePreviousOne(): void
    {
        $this->post($this->credentials('mauvais'), 401, 'auth/login', 'form')->login();
        $before = $this->db->fetchRow('SELECT * FROM journal_actions ORDER BY id');
        $this->assertNotNull($before);

        $this->post($this->credentials('autre'), 401, 'auth/login', 'form')->login();

        $this->assertCount(2, $this->db->fetchAll('SELECT * FROM journal_actions'));
        $this->assertEquals($before, $this->db->fetchRow('SELECT * FROM journal_actions ORDER BY id'));
    }

    public function testUnavailableAuditStorageDoesNotExposeDetailsOrOpenASession(): void
    {
        $this->db->exec('DROP TABLE journal_actions');
        $log = tempnam(sys_get_temp_dir(), 'audit_error_');
        $this->assertNotFalse($log);
        $previousLog = ini_get('error_log');
        ini_set('error_log', $log);

        try {
            $this->post($this->credentials('mauvais'), 401, 'auth/login', 'form')->login();
            $this->assertNull($this->auth->user());
            $this->assertSame('Adresse e-mail ou mot de passe incorrect.', $this->viewData['errors']['form']);
            $message = (string) file_get_contents($log);
            $this->assertStringContainsString('Journal indisponible', $message);
            foreach (['SQLSTATE', 'journal_actions', 'aina@example.test', 'mauvais'] as $privateValue) {
                $this->assertStringNotContainsString($privateValue, $message);
            }
        } finally {
            ini_set('error_log', (string) $previousLog);
            unlink($log);
        }
    }

    public function testLogoutClosesTheSession(): void
    {
        $this->auth->login($this->addUser('aina@example.test', 'utilisateur'));
        $this->post(['csrf_token' => $this->auth->csrfToken()])->logout();

        $this->assertNull($this->auth->user());
        $this->assertSame([], $this->session->getAll());
    }

    public function testLogoutRequiresCsrfToken(): void
    {
        $this->auth->login($this->addUser('aina@example.test', 'utilisateur'));
        $this->post([])->logout();

        $this->assertNotNull($this->auth->user());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(
        array $data,
        ?int $status = null,
        ?string $template = null,
        string $errorField = ''
    ): AuthController {
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->data = new Collection($data);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($status === null ? $this->never() : $this->once())
            ->method('status')
            ->with($status);

        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        if ($template === null) {
            $app->expects($this->once())->method('redirect')->with('/', 303);
        } else {
            $app->expects($this->once())->method('render')->with(
                $template,
                $this->callback(function (array $view) use ($errorField): bool {
                    $this->viewData = $view;
                    return isset($view['errors'][$errorField])
                        && !isset($view['values']['mot_de_passe']);
                })
            );
        }

        return new AuthController(
            $app,
            $this->db,
            $this->auth,
            new Config(['app' => ['base_url' => '/']]),
            new AuditLogger($this->db)
        );
    }

    private function assertAnonymousFailureRecorded(): void
    {
        $rows = $this->db->fetchAll('SELECT * FROM journal_actions');
        $this->assertCount(1, $rows);
        $this->assertSame(AuditLogger::LOGIN_FAILED, $rows[0]['action']);
        $this->assertNull($rows[0]['utilisateur_id']);
        $this->assertNull($rows[0]['entite_type']);
        $this->assertNull($rows[0]['entite_id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $rows[0]['created_at']);
        $this->assertSame('Adresse e-mail ou mot de passe incorrect.', $this->viewData['errors']['form']);
    }

    /**
     * @return array<string, mixed>
     */
    private function registration(): array
    {
        return [
            'csrf_token' => $this->auth->csrfToken(),
            'nom' => 'Aina',
            'email' => 'Aina@example.test',
            'mot_de_passe' => 'motdepasse1',
            'mot_de_passe_confirmation' => 'motdepasse1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function credentials(string $password): array
    {
        return [
            'csrf_token' => $this->auth->csrfToken(),
            'email' => 'aina@example.test',
            'mot_de_passe' => $password,
        ];
    }

    private function addUser(string $email, string $role): int
    {
        $this->db->runQuery(
            'INSERT INTO utilisateurs (nom, email, mot_de_passe_hash, role) VALUES (?, ?, ?, ?)',
            ['Aina', $email, password_hash('motdepasse1', PASSWORD_BCRYPT, ['cost' => 4]), $role]
        );

        return (int) $this->db->lastInsertId();
    }

    private function countUsers(): int
    {
        $row = $this->db->fetchRow('SELECT COUNT(*) AS total FROM utilisateurs');

        return $row === null ? 0 : (int) $row['total'];
    }
}
