<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ClientControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec(
            'CREATE TABLE clients (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                telephone TEXT NOT NULL,
                email TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                deleted_at TEXT DEFAULT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE reservations (
                id INTEGER PRIMARY KEY,
                client_id INTEGER NOT NULL
            )'
        );
        $this->db->exec(
            "CREATE TABLE audit_log (
                id INTEGER PRIMARY KEY,
                actor_id INTEGER,
                action TEXT NOT NULL,
                target_type TEXT NOT NULL,
                target_id INTEGER,
                details TEXT NOT NULL DEFAULT '{}',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
    }

    public function testIndexPaginatesActiveClientsOnTheServer(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->db->runQuery(
                'INSERT INTO clients (nom, telephone) VALUES (?, ?)',
                ['Client ' . $i, '034000000' . $i]
            );
        }
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone, deleted_at) VALUES (?, ?, ?)',
            ['Client archivé', '0340000000', '2026-01-01']
        );

        $request = $this->request(['page' => '2']);
        $app = $this->app($request);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'clients/index',
                $this->callback(static function (array $data): bool {
                    return $data['total'] === 12
                        && $data['page'] === 2
                        && $data['last_page'] === 2
                        && count($data['clients']) === 2
                        && $data['clients'][0]['id'] === 2;
                })
            );

        $controller = $this->controller($app, $this->session());
        $controller->index();
    }

    public function testStoreRendersServerSideValidationErrorsWithoutInserting(): void
    {
        $request = $this->request([], [
            'csrf_token' => 'valid-token',
            'nom' => '',
            'telephone' => 'abc',
            'email' => 'not-an-email',
        ]);
        $app = $this->app($request);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'clients/create',
                $this->callback(static function (array $data): bool {
                    return isset(
                        $data['errors']['nom'],
                        $data['errors']['telephone'],
                        $data['errors']['email']
                    );
                })
            );

        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(422);
        $app->method('response')->willReturn($response);

        $controller = $this->controller($app, $this->session('valid-token'));
        $controller->store();

        $count = $this->db->fetchRow('SELECT COUNT(*) AS total FROM clients');
        $this->assertNotNull($count);
        $this->assertSame(0, (int) $count['total']);
    }

    public function testStoreCreatesClientAndRedirectsAfterPost(): void
    {
        $request = $this->request([], [
            'csrf_token' => 'valid-token',
            'nom' => '  Aina Rakoto  ',
            'telephone' => '034 00 00 01',
            'email' => '',
        ]);
        $app = $this->app($request);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/taxi/clients', 303);

        $session = $this->session('valid-token');

        $controller = $this->controller(
            $app,
            $session,
            new Config(['app' => ['base_url' => '/taxi']])
        );
        $controller->store();

        $client = $this->db->fetchRow('SELECT nom, telephone, email FROM clients');
        $this->assertNotNull($client);
        $this->assertSame('Aina Rakoto', $client['nom']);
        $this->assertSame('034 00 00 01', $client['telephone']);
        $this->assertNull($client['email']);
        $this->assertNotSame('valid-token', $session->get('clients_csrf_token'));
        $this->assertSame('Client créé avec succès.', $session->get('clients_flash_success'));
    }

    public function testIndexDisplaysAndConsumesSuccessFlash(): void
    {
        $session = $this->session();
        $session->set('clients_flash_success', 'Client créé avec succès.');
        $app = $this->app($this->request());
        $app->expects($this->once())
            ->method('render')
            ->with(
                'clients/index',
                $this->callback(static function (array $data): bool {
                    return $data['flash_success'] === 'Client créé avec succès.';
                })
            );

        $this->controller($app, $session)->index();
        $this->assertSame('', $session->get('clients_flash_success'));
    }

    public function testShowRendersClientDetail(): void
    {
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone, email) VALUES (?, ?, ?)',
            ['Aina Rakoto', '034 00 00 01', 'aina@example.com']
        );

        $app = $this->app($this->request());
        $app->expects($this->once())
            ->method('render')
            ->with(
                'clients/show',
                $this->callback(static function (array $data): bool {
                    return $data['client']['nom'] === 'Aina Rakoto';
                })
            );

        $this->controller($app, $this->session())->show(1);
    }

    public function testShowRenders404PageForMissingClient(): void
    {
        $app = $this->app($this->request());
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(404);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with('clients/not_found', []);

        $this->controller($app, $this->session())->show(999);
    }

    public function testUpdateValidatesAndPersistsClient(): void
    {
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone, email) VALUES (?, ?, ?)',
            ['Ancien nom', '0340000001', null]
        );

        $request = $this->request([], [
            'csrf_token' => 'valid-token',
            'nom' => ' Nouveau nom ',
            'telephone' => '034 00 00 02',
            'email' => 'nouveau@example.com',
        ]);
        $app = $this->app($request);
        $app->expects($this->once())->method('redirect')->with('/clients/1', 303);

        $this->controller($app, $this->session('valid-token'))->update(1);

        $client = $this->db->fetchRow(
            'SELECT nom, telephone, email FROM clients WHERE id = ?',
            [1]
        );
        $this->assertNotNull($client);
        $this->assertSame('Nouveau nom', $client['nom']);
        $this->assertSame('034 00 00 02', $client['telephone']);
        $this->assertSame('nouveau@example.com', $client['email']);
    }

    /**
     * @dataProvider rejectedUpdates
     * @param array<string, string> $override
     */
    public function testRejectedUpdateChangesNothingAndKeepsValues(
        array $override,
        int $status,
        string $field
    ): void {
        $this->db->runQuery('INSERT INTO clients (nom, telephone) VALUES (?, ?)', ['Ancien', '0340000001']);
        $app = $this->app($this->request([], $override + [
            'csrf_token' => 'valid-token',
            'nom' => 'Saisie',
            'telephone' => '0340000002',
            'email' => '',
        ]));
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with($status);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with(
            'clients/edit',
            $this->callback(static function (array $view) use ($field, $override): bool {
                return array_keys($view['errors']) === [$field]
                    && $view['values']['nom'] === ($override['nom'] ?? 'Saisie');
            })
        );

        $this->controller($app, $this->session())->update(1);

        $client = $this->db->fetchRow('SELECT nom, telephone FROM clients');
        $this->assertNotNull($client);
        $this->assertSame('Ancien', $client['nom']);
        $this->assertSame('0340000001', $client['telephone']);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: int, 2: string}>
     */
    public function rejectedUpdates(): array
    {
        return [
            'jeton faux' => [['csrf_token' => 'faux'], 403, 'form'],
            'nom vide' => [['nom' => ''], 422, 'nom'],
            'nom trop long' => [['nom' => str_repeat('a', 151)], 422, 'nom'],
            'téléphone' => [['telephone' => 'abc'], 422, 'telephone'],
            'e-mail' => [['email' => 'abc'], 422, 'email'],
        ];
    }

    public function testDeleteSoftDeletesClientAndRedirects(): void
    {
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone) VALUES (?, ?)',
            ['Aina Rakoto', '0340000001']
        );

        $request = $this->request([], ['csrf_token' => 'valid-token']);
        $app = $this->app($request);
        $app->expects($this->once())->method('redirect')->with('/corbeille', 303);
        $session = $this->session('valid-token');

        $this->controller($app, $session)->delete(1);

        $client = $this->db->fetchRow('SELECT deleted_at FROM clients WHERE id = ?', [1]);
        $this->assertNotNull($client);
        $this->assertNotNull($client['deleted_at']);
        $this->assertStringContainsString('Client archivé', (string) $session->get('trash_flash_success'));
    }

    public function testDeleteArchivesClientAndKeepsReservationHistory(): void
    {
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone) VALUES (?, ?)',
            ['Aina Rakoto', '0340000001']
        );
        $this->db->runQuery('INSERT INTO reservations (client_id) VALUES (?)', [1]);
        $reservationId = (int) $this->db->lastInsertId();

        $request = $this->request([], ['csrf_token' => 'valid-token']);
        $app = $this->app($request);
        $app->expects($this->once())->method('redirect')->with('/corbeille', 303);

        $this->controller($app, $this->session('valid-token'))->delete(1);

        $client = $this->db->fetchRow('SELECT deleted_at FROM clients WHERE id = ?', [1]);
        $this->assertNotNull($client);
        $this->assertNotNull($client['deleted_at']);
        $reservation = $this->db->fetchRow('SELECT id FROM reservations WHERE id = ?', [$reservationId]);
        $this->assertNotNull($reservation);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $data
     */
    private function request(array $query = [], array $data = []): Request
    {
        $request = $this->getMockBuilder(Request::class)
            ->disableOriginalConstructor()
            ->getMock();
        $request->query = new Collection($query);
        $request->data = new Collection($data);

        return $request;
    }

    /**
     * @return Engine&MockObject
     */
    private function app(Request $request): Engine
    {
        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function session(string $token = 'valid-token'): Session
    {
        $session = new Session([
            'start_session' => false,
            'test_mode' => true,
        ]);
        $session->set('clients_csrf_token', $token);

        return $session;
    }

    private function controller(
        Engine $app,
        Session $session,
        ?Config $config = null
    ): ClientController {
        return new ClientController(
            $app,
            $this->db,
            $session,
            $config ?? new Config(['app' => ['base_url' => '/']])
        );
    }
}
