<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\AdminMiddleware;
use App\Middleware\AuthenticatedMiddleware;
use App\Middleware\ManagerMiddleware;
use App\Middleware\RoleMiddleware;
use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Response;
use flight\Session;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class RoleMiddlewareTest extends TestCase
{
    /**
     * @dataProvider cases
     * @param class-string<RoleMiddleware> $class
     * @param int|null $halt Code HTTP attendu, null si la route est autorisée
     */
    public function testAccessByRole(string $class, ?string $role, ?int $halt): void
    {
        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['halt', 'response'])
            ->getMock();
        $response = new Response();
        $app->method('response')->willReturn($response);
        if ($halt === null) {
            $app->expects($this->never())->method('halt');
        } else {
            $app->expects($this->once())->method('halt')->with($halt);
        }

        $middleware = new $class(
            $app,
            $this->auth($role),
            new Config(['app' => ['base_url' => '/']]),
            new Environment(new ArrayLoader(['errors/forbidden.twig' => 'refus']))
        );

        $this->assertSame($halt === null, $middleware->before([]));
        $this->assertSame($halt === 303 ? '/connexion' : null, $response->getHeader('Location'));
    }

    /**
     * @return array<string, array{0: class-string<RoleMiddleware>, 1: string|null, 2: int|null}>
     */
    public function cases(): array
    {
        return [
            'gestion : visiteur' => [ManagerMiddleware::class, null, 303],
            'gestion : utilisateur' => [ManagerMiddleware::class, 'utilisateur', 403],
            'gestion : gestionnaire' => [ManagerMiddleware::class, 'gestionnaire', null],
            'gestion : administrateur' => [ManagerMiddleware::class, 'administrateur', null],
            'administration : visiteur' => [AdminMiddleware::class, null, 303],
            'administration : utilisateur' => [AdminMiddleware::class, 'utilisateur', 403],
            'administration : gestionnaire' => [AdminMiddleware::class, 'gestionnaire', 403],
            'administration : administrateur' => [AdminMiddleware::class, 'administrateur', null],
            'connecté : visiteur' => [AuthenticatedMiddleware::class, null, 303],
            'connecté : utilisateur' => [AuthenticatedMiddleware::class, 'utilisateur', null],
            'connecté : administrateur' => [AuthenticatedMiddleware::class, 'administrateur', null],
        ];
    }

    public function testRoleChangeAppliesToAnOpenSession(): void
    {
        $db = $this->db('gestionnaire');
        $session = $this->session();
        (new Auth($db, $session))->login(1);

        $db->exec("UPDATE utilisateurs SET role = 'utilisateur'");
        $this->assertFalse((new Auth($db, $session))->isManager());

        $db->exec("UPDATE utilisateurs SET deleted_at = '2026-01-01'");
        $this->assertNull((new Auth($db, $session))->user());
    }

    private function auth(?string $role): Auth
    {
        $auth = new Auth($this->db($role ?? 'utilisateur'), $this->session());
        if ($role !== null) {
            $auth->login(1);
        }

        return $auth;
    }

    private function session(): Session
    {
        return new Session(['start_session' => false, 'test_mode' => true]);
    }

    private function db(string $role): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        $db->runQuery(
            'INSERT INTO utilisateurs (nom, email, mot_de_passe_hash, role) VALUES (?, ?, ?, ?)',
            ['Aina', 'a@example.test', 'hash', $role]
        );
        $db->runQuery(
            'INSERT INTO account_email_status (user_id, email_verified_at) VALUES (?, ?)',
            [1, gmdate('Y-m-d H:i:s')]
        );

        return $db;
    }
}
