<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditException;
use App\Utils\AuditLogger;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PDOException;
use DomainException;

/**
 * Base commune des écrans trajets, véhicules et chauffeurs :
 * liste, création, modification et archivage.
 *
 * Les noms de tables et de colonnes viennent des classes filles, jamais du client.
 */
abstract class ResourceController
{
    private const PAGE_SIZE = 10;
    private const AUDIT_TYPES = ['trajets' => 'trajet', 'vehicules' => 'vehicule', 'chauffeurs' => 'chauffeur'];

    /** @var SimplePdo */
    protected $db;

    /** @var Engine */
    private $app;

    /** @var Auth */
    private $auth;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    /** @var AuditLogger */
    private $audit;

    public function __construct(
        Engine $app,
        SimplePdo $db,
        Auth $auth,
        Session $session,
        Config $config,
        AuditLogger $audit
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->auth = $auth;
        $this->session = $session;
        $this->config = $config;
        $this->audit = $audit;
    }

    /** Nom de la table, aussi utilisé dans l'adresse. */
    abstract protected function table(): string;

    /** Colonne de la table departs qui désigne cet élément. */
    abstract protected function departureColumn(): string;

    /**
     * @return array{list: string, one: string, new: string, empty: string}
     */
    abstract protected function labels(): array;

    /**
     * Colonne => champ du formulaire.
     *
     * @return array<string, array{label: string, type: string, max: int}>
     */
    abstract protected function fields(): array;

    /** Expression SQL qui nomme un élément. */
    abstract protected function nameSql(): string;

    /**
     * Règles propres à l'élément, une fois les champs remplis correctement.
     *
     * @param array<string, string> $values
     * @param int|null $id identifiant en modification, null en création
     * @return array<string, string>
     */
    abstract protected function validate(array $values, ?int $id): array;

    /**
     * Champ et message en cas de doublon.
     *
     * @return array<string, string>
     */
    abstract protected function duplicateError(): array;

    /**
     * Colonnes toujours enregistrées en majuscules.
     *
     * @return array<int, string>
     */
    protected function uppercaseFields(): array
    {
        return [];
    }

    public function index(): void
    {
        $count = $this->db->fetchRow('SELECT COUNT(*) AS total FROM ' . $this->table() . ' WHERE deleted_at IS NULL');
        $total = $count === null ? 0 : (int) $count['total'];
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $requested = filter_var($this->app->request()->query['page'], FILTER_VALIDATE_INT);
        $page = min(max(1, is_int($requested) ? $requested : 1), $lastPage);

        $message = $this->session->get($this->flashKey());
        $this->session->set($this->flashKey(), '');
        $this->app->render('resources/index', $this->viewData() + [
            'items' => $this->db->fetchAll(
                'SELECT *, ' . $this->nameSql() . ' AS name FROM ' . $this->table() . '
                 WHERE deleted_at IS NULL ORDER BY name, id LIMIT ? OFFSET ?',
                [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE]
            ),
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'flash_success' => is_string($message) ? $message : '',
        ]);
    }

    public function create(): void
    {
        $this->renderForm(null, array_fill_keys(array_keys($this->fields()), ''), []);
    }

    public function store(): void
    {
        $this->save(null);
    }

    /**
     * @param string|int $id
     */
    public function edit($id): void
    {
        $item = $this->find($id);
        if ($item === null) {
            return;
        }
        $values = [];
        foreach (array_keys($this->fields()) as $name) {
            $values[$name] = (string) $item[$name];
        }
        $this->renderForm((int) $item['id'], $values, []);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $item = $this->find($id);
        if ($item !== null) {
            $this->save((int) $item['id']);
        }
    }

    /**
     * @param string|int $id
     */
    public function archiveConfirm($id): void
    {
        $item = $this->find($id);
        if ($item !== null) {
            $this->renderArchive($item);
        }
    }

    /**
     * @param string|int $id
     */
    public function archive($id): void
    {
        $item = $this->find($id);
        if ($item === null) {
            return;
        }
        if (!$this->auth->isCsrfValid($this->app->request()->data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderArchive($item, 'Le formulaire a expiré. Veuillez réessayer.');
            return;
        }
        $user = $this->auth->user();
        if ($user === null || !$this->auth->isManager()) {
            $this->app->response()->status(403);
            $this->renderArchive($item, 'Vous n’avez pas les droits nécessaires pour archiver cet élément.');
            return;
        }
        try {
            $archived = $this->db->transaction(function () use ($item, $user): bool {
                $affected = $this->db->runQuery(
                    'UPDATE ' . $this->table() . ' SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL',
                    [(int) $item['id']]
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }
                $upcoming = $this->db->fetchRow(
                    'SELECT id FROM departs WHERE ' . $this->departureColumn() . " = ?
                     AND deleted_at IS NULL AND statut = 'programme' AND date_arrivee_prevue > CURRENT_TIMESTAMP LIMIT 1",
                    [(int) $item['id']]
                );
                if ($upcoming !== null) {
                    throw new DomainException('Archivage impossible : des départs programmés l’utilisent encore.');
                }
                $this->audit->archived(self::AUDIT_TYPES[$this->table()], (int) $item['id'], $user['id']);
                return true;
            });
        } catch (DomainException $exception) {
            $this->app->response()->status(409);
            $this->renderArchive($item, $exception->getMessage());
            return;
        } catch (AuditException | PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderArchive($item, 'L’archivage est indisponible. Aucun élément n’a été archivé. Veuillez réessayer.');
            return;
        }
        if (!$archived) {
            $this->app->response()->status(409);
            $this->renderArchive($item, 'Cet élément n’a pas pu être archivé. Actualisez la liste.');
            return;
        }
        $this->auth->rotateCsrfToken();
        $this->session->set('trash_flash_success', $item['name'] . ' est archivé.');
        $this->app->redirect($this->config->baseUrl() . 'corbeille', 303);
    }

    private function save(?int $id): void
    {
        $data = $this->app->request()->data;
        $values = [];
        foreach (array_keys($this->fields()) as $name) {
            $value = is_string($data[$name]) ? trim((string) preg_replace('/\s+/u', ' ', $data[$name])) : '';
            $values[$name] = in_array($name, $this->uppercaseFields(), true) ? strtoupper($value) : $value;
        }
        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm($id, $values, ['form' => 'Le formulaire a expiré. Veuillez réessayer.']);
            return;
        }
        $errors = $this->fieldErrors($values);
        if ($errors === []) {
            $errors = $this->validate($values, $id);
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm($id, $values, $errors);
            return;
        }

        $params = [];
        foreach ($this->fields() as $name => $field) {
            $params[] = $field['type'] === 'number' ? (int) $values[$name] : $values[$name];
        }
        $columns = array_keys($this->fields());
        try {
            if ($id === null) {
                $this->db->runQuery(
                    'INSERT INTO ' . $this->table() . ' (' . implode(', ', $columns) . ')
                     VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
                    $params
                );
            } else {
                $params[] = $id;
                $this->db->runQuery(
                    'UPDATE ' . $this->table() . ' SET ' . implode(' = ?, ', $columns) . ' = ?
                     WHERE id = ? AND deleted_at IS NULL',
                    $params
                );
            }
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $this->app->response()->status(422);
            $this->renderForm($id, $values, $this->duplicateError());
            return;
        }

        $this->auth->rotateCsrfToken();
        $this->session->set($this->flashKey(), $id === null ? 'Ajout enregistré.' : 'Modification enregistrée.');
        $this->app->redirect($this->config->baseUrl() . $this->table(), 303);
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function fieldErrors(array $values): array
    {
        $errors = [];
        foreach ($this->fields() as $name => $field) {
            $value = $values[$name];
            if ($value === '') {
                $errors[$name] = 'Ce champ est obligatoire.';
            } elseif ($field['type'] === 'number') {
                $number = filter_var($value, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => $field['max']],
                ]);
                if (!is_int($number)) {
                    $errors[$name] = 'Saisissez un nombre entier entre 1 et ' . $field['max'] . '.';
                }
            } elseif ((function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > $field['max']) {
                $errors[$name] = 'Ne dépassez pas ' . $field['max'] . ' caractères.';
            }
        }

        return $errors;
    }

    /**
     * Élément actif, ou null après avoir affiché la page 404.
     *
     * @param string|int $id
     */
    private function find($id): ?Collection
    {
        $idNumber = filter_var((string) $id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $item = is_int($idNumber) ? $this->db->fetchRow(
            'SELECT *, ' . $this->nameSql() . ' AS name FROM ' . $this->table() . '
             WHERE id = ? AND deleted_at IS NULL',
            [$idNumber]
        ) : null;
        if ($item === null) {
            $this->app->response()->status(404);
            $this->app->render('errors/not_found', []);
        }

        return $item;
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function renderForm(?int $id, array $values, array $errors): void
    {
        $this->app->render('resources/form', $this->viewData() + [
            'id' => $id,
            'values' => $values,
            'errors' => $errors,
            'csrf_token' => $this->auth->csrfToken(),
        ]);
    }

    private function renderArchive(Collection $item, string $error = ''): void
    {
        $this->app->render('resources/archive', $this->viewData() + [
            'item' => $item,
            'csrf_token' => $this->auth->csrfToken(),
            'flash_error' => $error,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        return ['path' => $this->table(), 'labels' => $this->labels(), 'fields' => $this->fields()];
    }

    private function flashKey(): string
    {
        return $this->table() . '_flash_success';
    }
}
