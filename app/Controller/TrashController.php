<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditException;
use App\Utils\AuditLogger;
use App\Utils\Config;
use DomainException;
use PDOException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;

/** Consultation et restauration des éléments archivés. */
class TrashController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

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

    public function index(): void
    {
        $this->renderIndex();
    }

    /**
     * @param string $type
     * @param string|int $id
     */
    public function restore($type, $id): void
    {
        if (!$this->auth->isManager()) {
            $this->forbidden();
            return;
        }
        $table = $this->tableForType((string) $type);
        // La gestion des comptes est réservée à l'administrateur.
        if ($table === 'utilisateurs' && !$this->isAdministrator()) {
            return;
        }
        $idNumber = $this->validId($id);
        if ($table === null || $idNumber === null || !$this->isArchived($table, $idNumber)) {
            $this->notFound();
            return;
        }

        if (!$this->auth->isCsrfValid($this->app->request()->data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderIndex('Le formulaire a expiré. Veuillez réessayer.');
            return;
        }

        $user = $this->auth->user();
        if ($user === null) {
            $this->forbidden();
            return;
        }
        $actorId = $user['id'];
        try {
            $restored = $this->db->transaction(function () use ($table, $type, $idNumber, $actorId): bool {
                $roles = $table === 'utilisateurs'
                    ? [Auth::ADMINISTRATEUR]
                    : [Auth::GESTIONNAIRE, Auth::ADMINISTRATEUR];
                $placeholders = implode(', ', array_fill(0, count($roles), '?'));
                $affected = $this->db->runQuery(
                    'UPDATE ' . $table . ' SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL
                     AND EXISTS (SELECT 1 FROM utilisateurs WHERE id = ? AND deleted_at IS NULL
                                 AND role IN (' . $placeholders . '))',
                    array_merge([$idNumber, $actorId], $roles)
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }

                // Vérifier les dépendances sous le verrou d'écriture, avant validation.
                if ($table === 'departs') {
                    $conflict = $this->departureRestoreConflict($idNumber);
                    if ($conflict !== null) {
                        throw new DomainException($conflict);
                    }
                }
                $this->audit->restored((string) $type, $idNumber, $actorId);
                return true;
            });
        } catch (DomainException $exception) {
            $this->app->response()->status(409);
            $this->renderIndex($exception->getMessage());
            return;
        } catch (AuditException | PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderIndex('La restauration est indisponible. Aucun élément n’a été restauré. Veuillez réessayer.');
            return;
        }
        if (!$restored) {
            $this->app->response()->status(409);
            $this->renderIndex('Cet élément n’a pas pu être restauré. Actualisez la corbeille.');
            return;
        }
        $this->auth->rotateCsrfToken();
        $this->session->set('trash_flash_success', 'Élément restauré.');
        $this->app->redirect($this->config->baseUrl() . 'corbeille', 303);
    }

    /**
     * @param string $type
     * @param string|int $id
     */
    public function deleteConfirm($type, $id): void
    {
        if (!$this->isAdministrator()) {
            return;
        }
        $table = $this->tableForType((string) $type);
        $idNumber = $this->validId($id);
        if ($table === null || $idNumber === null || !$this->isArchived($table, $idNumber)) {
            $this->notFound();
            return;
        }

        $this->app->render('trash/delete', [
            'item' => $this->archivedItem($table, $idNumber),
            'type' => (string) $type,
            'id' => $idNumber,
            'csrf_token' => $this->auth->csrfToken(),
            'error' => '',
        ]);
    }

    /**
     * @param string $type
     * @param string|int $id
     */
    public function delete($type, $id): void
    {
        if (!$this->isAdministrator()) {
            return;
        }
        $table = $this->tableForType((string) $type);
        $idNumber = $this->validId($id);
        if ($table === null || $idNumber === null || !$this->isArchived($table, $idNumber)) {
            $this->notFound();
            return;
        }
        if (!$this->auth->isCsrfValid($this->app->request()->data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderDeleteError($type, $idNumber, $table, 'Le formulaire a expiré. Veuillez réessayer.');
            return;
        }

        $user = $this->auth->user();
        if ($user === null) {
            $this->forbidden();
            return;
        }
        $actorId = $user['id'];
        try {
            $deleted = $this->db->transaction(function () use ($table, $type, $idNumber, $actorId): bool {
                $affected = $this->db->runQuery(
                    'DELETE FROM ' . $table . ' WHERE id = ? AND deleted_at IS NOT NULL',
                    [$idNumber]
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }

                $this->audit->permanentlyDeleted((string) $type, $idNumber, $actorId);
                return true;
            });
        } catch (AuditException | PDOException $exception) {
            $linkedData = $exception instanceof PDOException && (string) $exception->getCode() === '23000';
            $this->app->response()->status($linkedData ? 409 : 503);
            $this->renderDeleteError(
                $type,
                $idNumber,
                $table,
                $linkedData
                    ? 'La suppression définitive est impossible : des données liées doivent être conservées.'
                    : 'La suppression est indisponible. Aucun élément n’a été supprimé. Veuillez réessayer.'
            );
            return;
        }
        if (!$deleted) {
            $this->app->response()->status(409);
            $this->renderDeleteError(
                $type,
                $idNumber,
                $table,
                'Cet élément n’a pas pu être supprimé. Actualisez la corbeille.'
            );
            return;
        }

        $this->auth->rotateCsrfToken();
        $this->session->set('trash_flash_success', 'Élément supprimé définitivement.');
        $this->app->redirect($this->config->baseUrl() . 'corbeille', 303);
    }

    /**
     * @return array<int, array<string, mixed>|Collection>
     */
    private function archivedItems(): array
    {
        $accounts = $this->auth->hasRole([Auth::ADMINISTRATEUR])
            ? "UNION ALL
             SELECT 'utilisateur', id, nom || ' — ' || email, deleted_at
             FROM utilisateurs WHERE deleted_at IS NOT NULL"
            : '';

        return $this->db->fetchAll(
            "SELECT 'client' AS type, id, nom AS label, deleted_at FROM clients WHERE deleted_at IS NOT NULL
             UNION ALL
             SELECT 'trajet', id, ville_depart || ' → ' || ville_arrivee, deleted_at
             FROM trajets WHERE deleted_at IS NOT NULL
             UNION ALL
             SELECT 'depart', d.id, t.ville_depart || ' → ' || t.ville_arrivee || ' — ' || d.date_depart, d.deleted_at
             FROM departs d LEFT JOIN trajets t ON t.id = d.trajet_id
             WHERE d.deleted_at IS NOT NULL
             UNION ALL
             SELECT 'vehicule', id, immatriculation || ' — ' || modele, deleted_at
             FROM vehicules WHERE deleted_at IS NOT NULL
             UNION ALL
             SELECT 'chauffeur', id, nom, deleted_at FROM chauffeurs WHERE deleted_at IS NOT NULL
             {$accounts}
             ORDER BY deleted_at DESC, type ASC, id ASC"
        );
    }

    private function departureRestoreConflict(int $id): ?string
    {
        $departure = $this->db->fetchRow(
            'SELECT d.trajet_id, d.vehicule_id, d.chauffeur_id, d.date_depart, d.date_arrivee_prevue,
                    d.capacite, t.deleted_at AS trajet_deleted, v.deleted_at AS vehicule_deleted,
                    h.deleted_at AS chauffeur_deleted
             FROM departs d
             INNER JOIN trajets t ON t.id = d.trajet_id
             INNER JOIN vehicules v ON v.id = d.vehicule_id
             INNER JOIN chauffeurs h ON h.id = d.chauffeur_id
             WHERE d.id = ?',
            [$id]
        );
        if ($departure === null) {
            return 'Ce départ n’est plus disponible pour la restauration.';
        }
        if (
            $departure['trajet_deleted'] !== null
            || $departure['vehicule_deleted'] !== null
            || $departure['chauffeur_deleted'] !== null
        ) {
            return 'Restaurez d’abord le trajet, le véhicule et le chauffeur associés.';
        }

        $reserved = $this->db->fetchRow(
            "SELECT COALESCE(SUM(l.nombre_places), 0) AS total
             FROM lignes_reservation l
             INNER JOIN reservations r ON r.id = l.reservation_id
             WHERE l.depart_id = ? AND r.statut IN ('en_attente', 'validee', 'effectuee')",
            [$id]
        );
        if ($reserved !== null && (int) $reserved['total'] > (int) $departure['capacite']) {
            return 'La capacité du départ est inférieure aux places de ses réservations actives.';
        }

        $conflict = $this->db->fetchRow(
            "SELECT id FROM departs
             WHERE id <> ? AND deleted_at IS NULL AND statut = 'programme'
               AND (vehicule_id = ? OR chauffeur_id = ?)
               AND date_depart < ? AND date_arrivee_prevue > ?
             LIMIT 1",
            [
                $id,
                (int) $departure['vehicule_id'],
                (int) $departure['chauffeur_id'],
                $departure['date_arrivee_prevue'],
                $departure['date_depart'],
            ]
        );
        if ($conflict !== null) {
            return 'Le véhicule ou le chauffeur est déjà affecté à un autre départ sur cette période.';
        }

        return null;
    }

    private function archivedItem(string $table, int $id): ?Collection
    {
        $labels = [
            'clients' => 'nom',
            'trajets' => "ville_depart || ' → ' || ville_arrivee",
            'departs' => "CAST(id AS TEXT)",
            'vehicules' => "immatriculation || ' — ' || modele",
            'chauffeurs' => 'nom',
            'utilisateurs' => "nom || ' — ' || email",
        ];
        if (!isset($labels[$table])) {
            return null;
        }

        if ($table === 'departs') {
            return $this->db->fetchRow(
                "SELECT t.ville_depart || ' → ' || t.ville_arrivee || ' — ' || d.date_depart AS label,
                        d.deleted_at
                 FROM departs d LEFT JOIN trajets t ON t.id = d.trajet_id
                 WHERE d.id = ? AND d.deleted_at IS NOT NULL",
                [$id]
            );
        }

        return $this->db->fetchRow(
            'SELECT ' . $labels[$table] . ' AS label, deleted_at FROM ' . $table
                . ' WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        );
    }

    private function tableForType(string $type): ?string
    {
        $tables = [
            'client' => 'clients',
            'trajet' => 'trajets',
            'depart' => 'departs',
            'vehicule' => 'vehicules',
            'chauffeur' => 'chauffeurs',
            'utilisateur' => 'utilisateurs',
        ];

        return $tables[$type] ?? null;
    }

    private function isArchived(string $table, int $id): bool
    {
        return $this->db->fetchRow(
            'SELECT id FROM ' . $table . ' WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) !== null;
    }

    /**
     * @param string|int $id
     */
    private function validId($id): ?int
    {
        $validated = filter_var((string) $id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return is_int($validated) ? $validated : null;
    }

    private function isAdministrator(): bool
    {
        if (!$this->auth->hasRole([Auth::ADMINISTRATEUR])) {
            $this->forbidden();
            return false;
        }

        return true;
    }

    private function forbidden(): void
    {
        $this->app->response()->status(403);
        $this->app->render('errors/forbidden', []);
    }

    private function notFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/not_found', []);
    }

    private function renderDeleteError(string $type, int $id, string $table, string $error): void
    {
        $this->app->render('trash/delete', [
            'item' => $this->archivedItem($table, $id),
            'type' => $type,
            'id' => $id,
            'csrf_token' => $this->auth->csrfToken(),
            'error' => $error,
        ]);
    }

    private function renderIndex(string $flashError = ''): void
    {
        $message = $this->session->get('trash_flash_success');
        $this->session->set('trash_flash_success', '');
        $this->app->render('trash/index', [
            'items' => $this->archivedItems(),
            'csrf_token' => $this->auth->csrfToken(),
            'is_admin' => $this->auth->hasRole([Auth::ADMINISTRATEUR]),
            'flash_success' => is_string($message) ? $message : '',
            'flash_error' => $flashError,
        ]);
    }
}
