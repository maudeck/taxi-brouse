<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ProfileController;
use App\Utils\Auth;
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

class ProfileControllerTest extends TestCase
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
    private $savePath;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $this->savePath = sys_get_temp_dir() . '/profile_test_' . bin2hex(random_bytes(6));
        $this->session = new Session([
            'start_session' => false,
            'test_mode' => true,
            'save_path' => $this->savePath,
        ]);
        $this->auth = new Auth($this->db, $this->session);
        $this->emailSender = $this->createMock(EmailSender::class);
        $this->auth->login($this->addUser('aina@example.test', Auth::ADMINISTRATEUR));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->savePath . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->savePath);
    }

    public function testIndexRendersCurrentProfileWithoutExposingRoleAsAnEditableValue(): void
    {
        $this->controller([], null, 'profile/index')->index();
    }

    public function testUpdateKeepsCurrentEmailUntilTheNewAddressIsVerified(): void
    {
        $this->emailSender->expects($this->once())
            ->method('send')
            ->with(
                'aina.r@example.test',
                'Confirmation de votre nouvelle adresse e-mail',
                $this->stringContains('verifier-email?token='),
                $this->stringContains('verifier-email?token=')
            );
        $this->controller([
            'csrf_token' => $this->auth->csrfToken(),
            'nom' => 'Aina R.',
            'email' => 'aina.r@example.test',
            'role' => Auth::UTILISATEUR,
        ])->update();

        $row = $this->db->fetchRow('SELECT nom, email, role FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertSame('Aina R.', $row['nom']);
        $this->assertSame('aina@example.test', $row['email']);
        $this->assertSame(Auth::ADMINISTRATEUR, $row['role']);
        $pending = $this->db->fetchRow('SELECT pending_email FROM account_email_status WHERE user_id = 1');
        $this->assertNotNull($pending);
        $this->assertSame('aina.r@example.test', $pending['pending_email']);
    }

    public function testUpdateRejectsAnEmailAlreadyOwnedByAnotherAccount(): void
    {
        $this->addUser('autre@example.test', Auth::UTILISATEUR);
        $this->controller([
            'csrf_token' => $this->auth->csrfToken(),
            'nom' => 'Aina modifiée',
            'email' => 'AUTRE@example.test',
        ], 422, 'profile/index', 'profile_errors', 'email')->update();

        $row = $this->db->fetchRow('SELECT nom, email FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertSame('Aina', $row['nom']);
        $this->assertSame('aina@example.test', $row['email']);
    }

    public function testUpdateRejectsAnInvalidCsrfToken(): void
    {
        $this->auth->csrfToken();
        $this->controller([
            'csrf_token' => 'invalid',
            'nom' => 'Aina modifiée',
            'email' => 'modifiee@example.test',
        ], 403, 'profile/index', 'profile_errors', 'form')->update();

        $row = $this->db->fetchRow('SELECT nom, email FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertSame('Aina', $row['nom']);
        $this->assertSame('aina@example.test', $row['email']);
    }

    public function testPasswordChangeRejectsAnInvalidCsrfToken(): void
    {
        $this->auth->csrfToken();
        $this->controller([
            'csrf_token' => 'invalid',
            'mot_de_passe_actuel' => 'motdepasse1',
            'nouveau_mot_de_passe' => 'nouveauMotDePasse2',
            'nouveau_mot_de_passe_confirmation' => 'nouveauMotDePasse2',
        ], 403, 'profile/index', 'password_errors', 'form')->updatePassword();

        $row = $this->db->fetchRow('SELECT mot_de_passe_hash FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertTrue(password_verify('motdepasse1', (string) $row['mot_de_passe_hash']));
    }

    public function testPasswordChangeRequiresCurrentPasswordAndIgnoresSubmittedRole(): void
    {
        $this->controller([
            'csrf_token' => $this->auth->csrfToken(),
            'mot_de_passe_actuel' => 'motdepasse1',
            'nouveau_mot_de_passe' => 'nouveauMotDePasse2',
            'nouveau_mot_de_passe_confirmation' => 'nouveauMotDePasse2',
            'role' => Auth::UTILISATEUR,
        ])->updatePassword();

        $row = $this->db->fetchRow('SELECT mot_de_passe_hash, role FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertSame(Auth::ADMINISTRATEUR, $row['role']);
        $this->assertTrue(password_verify('nouveauMotDePasse2', (string) $row['mot_de_passe_hash']));
        $this->assertFalse(password_verify('motdepasse1', (string) $row['mot_de_passe_hash']));
    }

    public function testPasswordChangeRejectsAnIncorrectCurrentPassword(): void
    {
        $this->controller([
            'csrf_token' => $this->auth->csrfToken(),
            'mot_de_passe_actuel' => 'incorrect',
            'nouveau_mot_de_passe' => 'nouveauMotDePasse2',
            'nouveau_mot_de_passe_confirmation' => 'nouveauMotDePasse2',
        ], 422, 'profile/index', 'password_errors', 'mot_de_passe_actuel')->updatePassword();

        $row = $this->db->fetchRow('SELECT mot_de_passe_hash FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertTrue(password_verify('motdepasse1', (string) $row['mot_de_passe_hash']));
    }

    public function testPasswordChangeRejectsShortOrMismatchedNewPassword(): void
    {
        $this->controller([
            'csrf_token' => $this->auth->csrfToken(),
            'mot_de_passe_actuel' => 'motdepasse1',
            'nouveau_mot_de_passe' => 'court',
            'nouveau_mot_de_passe_confirmation' => 'different',
        ], 422, 'profile/index', 'password_errors', 'nouveau_mot_de_passe')->updatePassword();

        $row = $this->db->fetchRow('SELECT mot_de_passe_hash FROM utilisateurs WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertTrue(password_verify('motdepasse1', (string) $row['mot_de_passe_hash']));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function controller(
        array $data,
        ?int $status = null,
        ?string $template = null,
        string $errorBucket = '',
        string $errorField = ''
    ): ProfileController {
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
            $app->expects($this->once())->method('redirect')->with('/profil', 303);
        } else {
            $app->expects($this->once())->method('render')->with(
                $template,
                $this->callback(static function (array $view) use ($errorBucket, $errorField): bool {
                    if ($errorBucket === '') {
                        return isset($view['csrf_token'])
                            && $view['values']['nom'] === 'Aina'
                            && !array_key_exists('role', $view['values']);
                    }

                    return isset($view[$errorBucket][$errorField]);
                })
            );
        }

        return new ProfileController(
            $app,
            $this->db,
            $this->auth,
            $this->session,
            new Config(['app' => ['base_url' => '/']]),
            $this->emailSender
        );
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
}
