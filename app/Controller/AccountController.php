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

/**
 * Comptes et rôles, réservés à l'administrateur (voir AdminMiddleware).
 *
 * Un administrateur ne peut ni changer son rôle ni désactiver son compte :
 * il reste donc toujours au moins un administrateur.
 */
class AccountController
{
    private const PAGE_SIZE = 10;

    private const ROLE_LABELS = [
        Auth::UTILISATEUR => 'Utilisateur',
        Auth::GESTIONNAIRE => 'Gestionnaire',
        Auth::ADMINISTRATEUR => 'Administrateur',
    ];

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
     * @param string|int $id
     */
    public function changeRole($id): void
    {
        if (!$this->auth->hasRole([Auth::ADMINISTRATEUR])) {
            $this->app->response()->status(403);
            $this->app->render('errors/forbidden', []);
            return;
        }
        $account = $this->findOther($id);
        if ($account === null) {
            return;
        }
        $data = $this->app->request()->data;
        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderIndex('Le formulaire a expiré. Veuillez réessayer.');
            return;
        }
        $role = $data['role'];
        if (!is_string($role) || !isset(self::ROLE_LABELS[$role])) {
            $this->app->response()->status(422);
            $this->renderIndex('Choisissez un rôle valide.');
            return;
        }

        if ($role === $account['role']) {
            $this->redirectWith($account['nom'] . ' possède déjà le rôle ' . self::ROLE_LABELS[$role] . '.');
            return;
        }
        $actorId = $this->currentId();
        try {
            $changed = $this->db->transaction(function () use ($account, $role, $actorId): bool {
                $affected = $this->db->runQuery(
                    "UPDATE utilisateurs SET role = ?
                     WHERE id = ? AND role = ? AND deleted_at IS NULL
                       AND EXISTS (SELECT 1 FROM utilisateurs acteur
                                   WHERE acteur.id = ? AND acteur.role = 'administrateur'
                                     AND acteur.deleted_at IS NULL)",
                    [$role, (int) $account['id'], $account['role'], $actorId]
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }
                $this->audit->roleChanged((int) $account['id'], $actorId);
                return true;
            });
        } catch (AuditException | PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderIndex('Le changement de rôle est indisponible. Aucun rôle n’a été modifié. Veuillez réessayer.');
            return;
        }
        if (!$changed) {
            $this->app->response()->status(409);
            $this->renderIndex('Le compte ou vos droits ont été modifiés entre-temps. Actualisez la liste.');
            return;
        }
        $this->redirectWith($account['nom'] . ' a maintenant le rôle ' . self::ROLE_LABELS[$role] . '.');
    }

    /**
     * @param string|int $id
     */
    public function disableConfirm($id): void
    {
        $account = $this->findOther($id);
        if ($account !== null) {
            $this->renderDisable($account);
        }
    }

    /**
     * @param string|int $id
     */
    public function disable($id): void
    {
        $account = $this->findOther($id);
        if ($account === null) {
            return;
        }
        if (!$this->auth->isCsrfValid($this->app->request()->data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderDisable($account, 'Le formulaire a expiré. Veuillez réessayer.');
            return;
        }

        if (!$this->auth->hasRole([Auth::ADMINISTRATEUR])) {
            $this->app->response()->status(403);
            $this->renderDisable($account, 'Vous n’avez pas les droits nécessaires pour désactiver ce compte.');
            return;
        }
        $actorId = $this->currentId();
        try {
            $archived = $this->db->transaction(function () use ($account, $actorId): bool {
                $affected = $this->db->runQuery(
                    'UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL',
                    [(int) $account['id']]
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }
                $this->audit->archived('utilisateur', (int) $account['id'], $actorId);
                return true;
            });
        } catch (AuditException | PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderDisable($account, 'La désactivation est indisponible. Aucun compte n’a été désactivé. Veuillez réessayer.');
            return;
        }
        if (!$archived) {
            $this->app->response()->status(409);
            $this->renderDisable($account, 'Ce compte n’a pas pu être désactivé. Actualisez la liste.');
            return;
        }
        $this->redirectWith('Le compte de ' . $account['nom'] . ' est désactivé.');
    }

    /**
     * Compte actif d'une autre personne, ou null après avoir affiché l'erreur.
     *
     * @param string|int $id
     */
    private function findOther($id): ?Collection
    {
        $idNumber = filter_var((string) $id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $account = is_int($idNumber) ? $this->db->fetchRow(
            'SELECT id, nom, email, role FROM utilisateurs WHERE id = ? AND deleted_at IS NULL',
            [$idNumber]
        ) : null;
        if ($account === null) {
            $this->app->response()->status(404);
            $this->app->render('errors/not_found', []);
            return null;
        }
        if ((int) $account['id'] === $this->currentId()) {
            $this->app->response()->status(403);
            $this->renderIndex('Vous ne pouvez pas modifier votre propre compte ici.');
            return null;
        }

        return $account;
    }

    private function currentId(): int
    {
        $user = $this->auth->user();

        return $user === null ? 0 : $user['id'];
    }

    private function renderIndex(string $error = ''): void
    {
        $count = $this->db->fetchRow('SELECT COUNT(*) AS total FROM utilisateurs WHERE deleted_at IS NULL');
        $total = $count === null ? 0 : (int) $count['total'];
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $requested = filter_var($this->app->request()->query['page'], FILTER_VALIDATE_INT);
        $page = min(max(1, is_int($requested) ? $requested : 1), $lastPage);

        $message = $this->session->get('account_flash_success');
        $this->session->set('account_flash_success', '');
        $this->app->render('accounts/index', [
            'accounts' => $this->db->fetchAll(
                'SELECT id, nom, email, role FROM utilisateurs
                 WHERE deleted_at IS NULL ORDER BY nom, id LIMIT ? OFFSET ?',
                [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE]
            ),
            'roles' => self::ROLE_LABELS,
            'current_id' => $this->currentId(),
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'csrf_token' => $this->auth->csrfToken(),
            'flash_success' => is_string($message) ? $message : '',
            'flash_error' => $error,
        ]);
    }

    private function renderDisable(Collection $account, string $error = ''): void
    {
        $this->app->render('accounts/disable', [
            'account' => $account,
            'csrf_token' => $this->auth->csrfToken(),
            'flash_error' => $error,
        ]);
    }

    private function redirectWith(string $message): void
    {
        $this->auth->rotateCsrfToken();
        $this->session->set('account_flash_success', $message);
        $this->app->redirect($this->config->baseUrl() . 'admin/comptes', 303);
    }
}
