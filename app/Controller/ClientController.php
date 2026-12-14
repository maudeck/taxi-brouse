<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditException;
use App\Utils\AuditLogger;
use App\Utils\Config;
use PDOException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;

class ClientController
{
    private const PAGE_SIZE = 10;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    /** @var Auth */
    private $auth;

    /** @var AuditLogger */
    private $audit;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        SimplePdo $db,
        Session $session,
        Config $config,
        Auth $auth,
        AuditLogger $audit
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->config = $config;
        $this->auth = $auth;
        $this->audit = $audit;
    }

    public function index(): void
    {
        $count = $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM clients WHERE deleted_at IS NULL'
        );
        $total = $count !== null ? (int) $count['total'] : 0;
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($this->pageNumber($this->app->request()->query['page']), $lastPage);
        $offset = ($page - 1) * self::PAGE_SIZE;

        $clients = $this->db->fetchAll(
            'SELECT id, nom, telephone, email, created_at
             FROM clients
             WHERE deleted_at IS NULL
             ORDER BY id DESC
             LIMIT ? OFFSET ?',
            [self::PAGE_SIZE, $offset]
        );

        $this->app->render('clients/index', [
            'clients' => $clients,
            'page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
            'flash_success' => $this->consumeSuccessFlash(),
        ]);
    }

    public function create(): void
    {
        $this->renderCreate([], [
            'nom' => '',
            'telephone' => '',
            'email' => '',
        ]);
    }

    public function store(): void
    {
        $data = $this->app->request()->data;
        $values = [
            'nom' => is_string($data['nom']) ? trim($data['nom']) : '',
            'telephone' => is_string($data['telephone']) ? trim($data['telephone']) : '',
            'email' => is_string($data['email']) ? trim($data['email']) : '',
        ];

        $submittedToken = $data['csrf_token'];
        $sessionToken = $this->session->get('clients_csrf_token');
        if (
            !is_string($submittedToken)
            || !is_string($sessionToken)
            || $sessionToken === ''
            || !hash_equals($sessionToken, $submittedToken)
        ) {
            $this->app->response()->status(403);
            $this->renderCreate(
                ['form' => 'Le formulaire a expiré. Veuillez réessayer.'],
                $values
            );
            return;
        }

        $errors = $this->validate($data, $values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderCreate($errors, $values);
            return;
        }

        $email = $values['email'] === '' ? null : $values['email'];
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone, email) VALUES (?, ?, ?)',
            [$values['nom'], $values['telephone'], $email]
        );

        $this->rotateCsrfToken();
        $this->session->set('clients_flash_success', 'Client créé avec succès.');
        $this->app->redirect($this->config->baseUrl() . 'clients', 303);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $client = $this->findActiveClient($id);
        if ($client === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->render('clients/show', [
            'client' => $client,
            'flash_success' => $this->consumeSuccessFlash(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function edit($id): void
    {
        $client = $this->findActiveClient($id);
        if ($client === null) {
            $this->renderNotFound();
            return;
        }

        $this->renderEdit($client, [], [
            'nom' => (string) $client['nom'],
            'telephone' => (string) $client['telephone'],
            'email' => $client['email'] === null ? '' : (string) $client['email'],
        ]);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $client = $this->findActiveClient($id);
        if ($client === null) {
            $this->renderNotFound();
            return;
        }

        $data = $this->app->request()->data;
        $values = [
            'nom' => is_string($data['nom']) ? trim($data['nom']) : '',
            'telephone' => is_string($data['telephone']) ? trim($data['telephone']) : '',
            'email' => is_string($data['email']) ? trim($data['email']) : '',
        ];

        $submittedToken = $data['csrf_token'];
        $sessionToken = $this->session->get('clients_csrf_token');
        if (
            !is_string($submittedToken)
            || !is_string($sessionToken)
            || $sessionToken === ''
            || !hash_equals($sessionToken, $submittedToken)
        ) {
            $this->app->response()->status(403);
            $this->renderEdit($client, ['form' => 'Le formulaire a expiré. Veuillez réessayer.'], $values);
            return;
        }

        $errors = $this->validate($data, $values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderEdit($client, $errors, $values);
            return;
        }

        $email = $values['email'] === '' ? null : $values['email'];
        $this->db->runQuery(
            'UPDATE clients SET nom = ?, telephone = ?, email = ? WHERE id = ? AND deleted_at IS NULL',
            [$values['nom'], $values['telephone'], $email, (int) $id]
        );

        $this->rotateCsrfToken();
        $this->session->set('clients_flash_success', 'Client modifié avec succès.');
        $this->app->redirect($this->config->baseUrl() . 'clients/' . (int) $id, 303);
    }

    /**
     * @param string|int $id
     */
    public function deleteConfirm($id): void
    {
        $client = $this->findActiveClient($id);
        if ($client === null) {
            $this->renderNotFound();
            return;
        }

        $this->renderDeleteConfirm($client, []);
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $client = $this->findActiveClient($id);
        if ($client === null) {
            $this->renderNotFound();
            return;
        }

        $data = $this->app->request()->data;
        $submittedToken = $data['csrf_token'];
        $sessionToken = $this->session->get('clients_csrf_token');
        if (
            !is_string($submittedToken)
            || !is_string($sessionToken)
            || $sessionToken === ''
            || !hash_equals($sessionToken, $submittedToken)
        ) {
            $this->app->response()->status(403);
            $this->renderDeleteConfirm($client, ['Le formulaire a expiré. Veuillez réessayer.']);
            return;
        }

        $user = $this->auth->user();
        if ($user === null || !$this->auth->isManager()) {
            $this->app->response()->status(403);
            $this->renderDeleteConfirm($client, ['Vous n’avez pas les droits nécessaires pour archiver ce client.']);
            return;
        }
        try {
            $archived = $this->db->transaction(function () use ($id, $user): bool {
                $affected = $this->db->runQuery(
                    'UPDATE clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL',
                    [(int) $id]
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }
                $this->audit->archived('client', (int) $id, $user['id']);
                return true;
            });
        } catch (AuditException | PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderDeleteConfirm($client, ['L’archivage est indisponible. Aucun élément n’a été archivé. Veuillez réessayer.']);
            return;
        }
        if (!$archived) {
            $this->app->response()->status(409);
            $this->renderDeleteConfirm($client, ['Cet élément n’a pas pu être archivé. Actualisez la liste.']);
            return;
        }

        $this->rotateCsrfToken();
        $this->session->set('trash_flash_success', 'Client archivé. Son historique de réservations est conservé.');
        $this->app->redirect($this->config->baseUrl() . 'corbeille', 303);
    }

    /**
     * @param string|int $id
     */
    private function findActiveClient($id): ?Collection
    {
        $idNumber = filter_var((string) $id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if (!is_int($idNumber)) {
            return null;
        }

        return $this->db->fetchRow(
            'SELECT id, nom, telephone, email, created_at
             FROM clients
             WHERE id = ? AND deleted_at IS NULL',
            [$idNumber]
        );
    }

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('clients/not_found', []);
    }

    /**
     * @param Collection $client
     * @param array<string, string> $errors
     * @param array{nom: string, telephone: string, email: string} $values
     */
    private function renderEdit(Collection $client, array $errors, array $values): void
    {
        $token = $this->ensureCsrfToken();
        $this->app->render('clients/edit', [
            'csrf_token' => $token,
            'client' => $client,
            'errors' => $errors,
            'values' => $values,
        ]);
    }

    /**
     * @param Collection $client
     * @param array<int, string> $errors
     */
    private function renderDeleteConfirm(Collection $client, array $errors): void
    {
        $token = $this->ensureCsrfToken();
        $this->app->render('clients/delete', [
            'csrf_token' => $token,
            'client' => $client,
            'errors' => $errors,
        ]);
    }

    private function ensureCsrfToken(): string
    {
        $token = $this->session->get('clients_csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('clients_csrf_token', $token);
        }
        return $token;
    }

    private function rotateCsrfToken(): void
    {
        $this->session->set('clients_csrf_token', bin2hex(random_bytes(32)));
    }

    private function consumeSuccessFlash(): string
    {
        $message = $this->session->get('clients_flash_success');
        $this->session->set('clients_flash_success', '');

        return is_string($message) ? $message : '';
    }

    /**
     * @param array<string, string> $errors
     * @param array{nom: string, telephone: string, email: string} $values
     */
    private function renderCreate(array $errors, array $values): void
    {
        $token = $this->session->get('clients_csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('clients_csrf_token', $token);
        }

        $this->app->render('clients/create', [
            'csrf_token' => $token,
            'errors' => $errors,
            'values' => $values,
        ]);
    }

    /**
     * @param array{nom: string, telephone: string, email: string} $values
     * @return array<string, string>
     */
    private function validate(Collection $data, array $values): array
    {
        $errors = [];

        if (!is_string($data['nom']) || $values['nom'] === '') {
            $errors['nom'] = 'Le nom est obligatoire.';
        } elseif ($this->length($values['nom']) > 150) {
            $errors['nom'] = 'Le nom ne doit pas dépasser 150 caractères.';
        }

        if (!is_string($data['telephone']) || $values['telephone'] === '') {
            $errors['telephone'] = 'Le téléphone est obligatoire.';
        } elseif (
            $this->length($values['telephone']) > 30
            || !preg_match('/^[0-9+(). -]+$/D', $values['telephone'])
            || strlen((string) preg_replace('/\D/', '', $values['telephone'])) < 5
            || strlen((string) preg_replace('/\D/', '', $values['telephone'])) > 15
        ) {
            $errors['telephone'] = 'Saisissez un numéro de téléphone valide.';
        }

        if (!is_string($data['email'])) {
            $errors['email'] = 'L’adresse e-mail est invalide.';
        } elseif (
            $values['email'] !== ''
            && (
                $this->length($values['email']) > 254
                || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false
            )
        ) {
            $errors['email'] = 'Saisissez une adresse e-mail valide.';
        }

        return $errors;
    }

    /**
     * @param mixed $value
     */
    private function pageNumber($value): int
    {
        if (is_int($value)) {
            return max(1, $value);
        }

        if (!is_string($value) || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return 1;
        }

        $page = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return is_int($page) ? $page : 1;
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}
