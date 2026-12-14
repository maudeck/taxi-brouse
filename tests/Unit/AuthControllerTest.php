<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Utils\Auth;
use App\Utils\AuditLogger;
use App\Utils\Config;
use App\Utils\EmailSender;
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

    /** @var EmailSender&MockObject */
    private $emailSender;

    /** @var string */
    private $sentMessage = '';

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
        $this->emailSender = $this->createMock(EmailSender::class);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->savePath . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir((string) $this->savePath);
    }

    public function testRegisterSendsVerificationAndDoesNotAuthenticateBeforeConfirmation(): void
    {
        $this->emailSender->expects($this->once())
            ->method('send')
            ->with(
                'aina@example.test',
                'Vérification de votre adresse e-mail',
                $this->stringContains('verifier-email?token='),
                $this->stringContains('verifier-email?token=')
            );
        $this->post(['role' => 'administrateur'] + $this->registration())->register();

        $row = $this->db->fetchRow('SELECT * FROM utilisateurs');
        $this->assertNotNull($row);
        $this->assertSame('utilisateur', $row['role']);
        $this->assertSame('aina@example.test', $row['email']);
        $this->assertNotSame('motdepasse1', $row['mot_de_passe_hash']);
        $this->assertTrue(password_verify('motdepasse1', (string) $row['mot_de_passe_hash']));
        $this->assertNull($this->auth->user());
        $status = $this->db->fetchRow('SELECT email_verified_at FROM account_email_status WHERE user_id = ?', [(int) $row['id']]);
        $this->assertNotNull($status);
        $this->assertNull($status['email_verified_at']);
        $this->assertSame(
            'Votre compte a été créé. Consultez votre boîte e-mail pour vérifier votre adresse avant de vous connecter.',
            $this->session->get('auth_flash_success')
        );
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
        $this->assertSame('Connexion réussie. Bienvenue.', $this->session->get('auth_flash_success'));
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
            $this->assertSame('Adresse e-mail ou mot de passe incorrect. Si votre adresse n’a pas été vérifiée, demandez un nouveau lien ci-dessous.', $this->viewData['errors']['form']);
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

    public function testLoginRejectsUnverifiedEmail(): void
    {
        $this->addUser('aina@example.test', 'utilisateur');
        $this->db->runQuery(
            'UPDATE account_email_status SET email_verified_at = NULL WHERE user_id = 1'
        );
        $this->post($this->credentials('motdepasse1'), 401, 'auth/login', 'form')->login();

        $this->assertNull($this->auth->user());
    }

    public function testPasswordResetTokenIsHashedAndCanOnlyBeUsedOnce(): void
    {
        $this->addUser('aina@example.test', 'utilisateur');
        $this->emailSender->expects($this->once())
            ->method('send')
            ->willReturnCallback(function ($email, $subject, $text): void {
                $this->assertSame('aina@example.test', $email);
                $this->assertSame('Réinitialisation de votre mot de passe', $subject);
                $this->assertStringContainsString('reinitialiser-mot-de-passe?token=', $text);
                $this->sentMessage = $text;
            });
        $this->requestReset(['csrf_token' => $this->auth->csrfToken(), 'email' => 'aina@example.test']);

        $row = $this->db->fetchRow('SELECT token_hash FROM password_reset_tokens WHERE user_id = 1');
        $this->assertNotNull($row);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', (string) $row['token_hash']);
        preg_match('/token=([a-f0-9]{64})/', $this->sentMessage, $matches);
        $token = $matches[1] ?? '';
        $this->assertSame(
            hash('sha256', $token),
            (string) $row['token_hash']
        );

        $this->post([
            'csrf_token' => $this->auth->csrfToken(),
            'token' => $token,
            'mot_de_passe' => 'nouveauMotDePasse2',
            'mot_de_passe_confirmation' => 'nouveauMotDePasse2',
        ])->resetPassword();
        $this->assertTrue(password_verify('nouveauMotDePasse2', $this->passwordHash(1)));

        $this->post([
            'csrf_token' => $this->auth->csrfToken(),
            'token' => $token,
            'mot_de_passe' => 'autreMotDePasse3',
            'mot_de_passe_confirmation' => 'autreMotDePasse3',
        ], 400, 'auth/reset_password', 'form')->resetPassword();
        $this->assertTrue(password_verify('nouveauMotDePasse2', $this->passwordHash(1)));
    }

    public function testPasswordResetRejectsExpiredToken(): void
    {
        $userId = $this->addUser('aina@example.test', 'utilisateur');
        $this->db->runQuery(
            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
            [$userId, hash('sha256', str_repeat('a', 64)), gmdate('Y-m-d H:i:s', time() - 10)]
        );
        $this->post([
            'csrf_token' => $this->auth->csrfToken(),
            'token' => str_repeat('a', 64),
            'mot_de_passe' => 'nouveauMotDePasse2',
            'mot_de_passe_confirmation' => 'nouveauMotDePasse2',
        ], 400, 'auth/reset_password', 'form')->resetPassword();

        $this->assertTrue(password_verify('motdepasse1', $this->passwordHash(1)));
    }

    public function testEmailVerificationActivatesAccountAndConsumesToken(): void
    {
        $userId = $this->addUser('aina@example.test', 'utilisateur');
        $this->auth->login($userId);
        $this->db->runQuery(
            'UPDATE account_email_status SET email_verified_at = NULL WHERE user_id = ?',
            [$userId]
        );
        $token = str_repeat('b', 64);
        $this->db->runQuery(
            'INSERT INTO email_verification_tokens (user_id, email, token_hash, expires_at)
             VALUES (?, ?, ?, ?)',
            [$userId, 'aina@example.test', hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600)]
        );

        $controller = $this->verificationController($token, 200);
        $controller->verifyEmail();

        $status = $this->db->fetchRow(
            'SELECT email_verified_at FROM account_email_status WHERE user_id = ?',
            [$userId]
        );
        $storedToken = $this->db->fetchRow(
            'SELECT used_at FROM email_verification_tokens WHERE user_id = ?',
            [$userId]
        );
        $this->assertNotNull($status);
        $this->assertNotNull($status['email_verified_at']);
        $this->assertNotNull($storedToken);
        $this->assertNotNull($storedToken['used_at']);
        $this->assertNotNull($this->auth->user());
    }

    public function testEmailVerificationChangesPendingAddressOnlyAfterConfirmation(): void
    {
        $userId = $this->addUser('aina@example.test', 'utilisateur');
        $this->db->runQuery(
            'UPDATE account_email_status SET pending_email = ? WHERE user_id = ?',
            ['aina.new@example.test', $userId]
        );
        $token = str_repeat('c', 64);
        $this->db->runQuery(
            'INSERT INTO email_verification_tokens (user_id, email, token_hash, expires_at)
             VALUES (?, ?, ?, ?)',
            [$userId, 'aina.new@example.test', hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600)]
        );

        $controller = $this->verificationController($token, 200);
        $controller->verifyEmail();

        $account = $this->db->fetchRow('SELECT email FROM utilisateurs WHERE id = ?', [$userId]);
        $status = $this->db->fetchRow(
            'SELECT pending_email, email_verified_at FROM account_email_status WHERE user_id = ?',
            [$userId]
        );
        $this->assertNotNull($account);
        $this->assertSame('aina.new@example.test', $account['email']);
        $this->assertNotNull($status);
        $this->assertNull($status['pending_email']);
        $this->assertNotNull($status['email_verified_at']);
    }

    public function testExpiredEmailVerificationTokenIsRejected(): void
    {
        $userId = $this->addUser('aina@example.test', 'utilisateur');
        $this->db->runQuery(
            'UPDATE account_email_status SET email_verified_at = NULL WHERE user_id = ?',
            [$userId]
        );
        $token = str_repeat('d', 64);
        $this->db->runQuery(
            'INSERT INTO email_verification_tokens (user_id, email, token_hash, expires_at)
             VALUES (?, ?, ?, ?)',
            [$userId, 'aina@example.test', hash('sha256', $token), gmdate('Y-m-d H:i:s', time() - 10)]
        );

        $controller = $this->verificationController($token, 400);
        $controller->verifyEmail();

        $status = $this->db->fetchRow(
            'SELECT email_verified_at FROM account_email_status WHERE user_id = ?',
            [$userId]
        );
        $this->assertNotNull($status);
        $this->assertNull($status['email_verified_at']);
    }

    public function testUnknownAndKnownPasswordResetRequestsShowSameMessage(): void
    {
        $this->addUser('aina@example.test', 'utilisateur');
        $this->emailSender->expects($this->once())->method('send');
        $messages = [];
        foreach (['aina@example.test', 'inconnu@example.test'] as $email) {
            $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
            $request->data = new Collection(['csrf_token' => 'valid-token', 'email' => $email]);
            $app = $this->passwordResetFormApp($request);
            $controller = new AuthController(
                $app,
                $this->db,
                $this->auth,
                $this->session,
                new Config(['app' => ['base_url' => '/', 'public_url' => 'https://example.test/']]),
                $this->emailSender,
                new AuditLogger($this->db)
            );
            $this->session->set('auth_csrf_token', 'valid-token');
            $controller->requestPasswordReset();
            $messages[] = 'Si cette adresse est associée à un compte, un lien de réinitialisation vient d’être envoyé.';
        }
        $this->assertSame($messages[0], $messages[1]);
    }

    public function testPasswordResetRequestsAreRateLimitedByAddress(): void
    {
        $this->addUser('aina@example.test', 'utilisateur');
        $this->emailSender->expects($this->once())->method('send');

        $this->requestReset(['csrf_token' => $this->auth->csrfToken(), 'email' => 'aina@example.test']);
        $this->requestReset(['csrf_token' => $this->auth->csrfToken(), 'email' => 'aina@example.test']);

        $tokens = $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM password_reset_tokens WHERE user_id = 1'
        );
        $this->assertNotNull($tokens);
        $this->assertSame(1, (int) $tokens['total']);
    }

    public function testLogoutClosesTheSession(): void
    {
        $this->auth->login($this->addUser('aina@example.test', 'utilisateur'));
        $this->post(['csrf_token' => $this->auth->csrfToken()])->logout();

        $this->assertNull($this->auth->user());
        $this->assertSame('Vous êtes déconnecté.', $this->session->get('auth_flash_success'));
    }

    public function testLogoutRequiresCsrfToken(): void
    {
        $this->auth->login($this->addUser('aina@example.test', 'utilisateur'));
        $this->post([], 403)->logout();

        $this->assertNotNull($this->auth->user());
        $this->assertSame(
            'La déconnexion n’a pas été effectuée. Rechargez la page et réessayez.',
            $this->session->get('auth_flash_error')
        );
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
            $app->expects($this->once())->method('redirect')->with($this->anything(), 303);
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
            $this->session,
            new Config(['app' => ['base_url' => '/']]),
            $this->emailSender,
            new AuditLogger($this->db)
        );
    }

    private function passwordResetFormApp(Request $request): Engine
    {
        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('render')->willReturnCallback(function (string $template, array $data): void {
            $this->assertSame('auth/forgot_password', $template);
            $this->assertSame(
                'Si cette adresse est associée à un compte, un lien de réinitialisation vient d’être envoyé.',
                $data['message']
            );
        });

        return $app;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function requestReset(array $data): void
    {
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->data = new Collection($data);
        $app = $this->passwordResetFormApp($request);
        $controller = new AuthController(
            $app,
            $this->db,
            $this->auth,
            $this->session,
            new Config(['app' => ['base_url' => '/', 'public_url' => 'https://example.test/']]),
            $this->emailSender,
            new AuditLogger($this->db)
        );
        $controller->requestPasswordReset();
    }

    private function passwordHash(int $userId): string
    {
        $row = $this->db->fetchRow(
            'SELECT mot_de_passe_hash FROM utilisateurs WHERE id = ?',
            [$userId]
        );
        if ($row === null) {
            self::fail('Le compte de test est absent.');
        }

        return (string) $row['mot_de_passe_hash'];
    }

    private function verificationController(string $token, int $expectedStatus): AuthController
    {
        $request = $this->getMockBuilder(Request::class)->disableOriginalConstructor()->getMock();
        $request->query = new Collection(['token' => $token]);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with($expectedStatus);
        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with(
            'auth/email_verification',
            $this->callback(static function (array $data) use ($expectedStatus): bool {
                return $data['verified'] === ($expectedStatus === 200);
            })
        );

        return new AuthController(
            $app,
            $this->db,
            $this->auth,
            $this->session,
            new Config(['app' => ['base_url' => '/']]),
            $this->emailSender,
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
        $this->assertSame('Adresse e-mail ou mot de passe incorrect. Si votre adresse n’a pas été vérifiée, demandez un nouveau lien ci-dessous.', $this->viewData['errors']['form']);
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
        $id = (int) $this->db->lastInsertId();
        $this->db->runQuery(
            'INSERT INTO account_email_status (user_id, email_verified_at) VALUES (?, ?)',
            [$id, gmdate('Y-m-d H:i:s')]
        );

        return $id;
    }

    private function countUsers(): int
    {
        $row = $this->db->fetchRow('SELECT COUNT(*) AS total FROM utilisateurs');

        return $row === null ? 0 : (int) $row['total'];
    }
}
