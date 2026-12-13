<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditLogger;
use App\Utils\Config;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\util\Collection;

/** Consultation en lecture seule du journal, réservée à l'administrateur. */
class AuditController
{
    private const PAGE_SIZE = 20;
    private const ACTION_LABELS = [
        AuditLogger::LOGIN_FAILED => 'Connexion échouée',
        AuditLogger::ARCHIVED => 'Archivage / désactivation',
        AuditLogger::RESTORED => 'Restauration / réactivation',
        AuditLogger::PERMANENTLY_DELETED => 'Suppression définitive',
        AuditLogger::ROLE_CHANGED => 'Changement de rôle',
    ];
    private const ENTITY_LABELS = [
        'utilisateur' => 'Compte', 'client' => 'Client', 'depart' => 'Départ',
        'trajet' => 'Trajet', 'vehicule' => 'Véhicule', 'chauffeur' => 'Chauffeur', 'reservation' => 'Réservation',
    ];

    /** @var Engine */
    private $app;
    /** @var SimplePdo */
    private $db;
    /** @var Auth */
    private $auth;
    /** @var Config */
    private $config;

    public function __construct(Engine $app, SimplePdo $db, Auth $auth, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->auth = $auth;
        $this->config = $config;
    }

    public function index(): void
    {
        if (!$this->auth->hasRole([Auth::ADMINISTRATEUR])) {
            $this->app->response()->status(403);
            $this->app->render('errors/forbidden', []);
            return;
        }

        $query = $this->app->request()->query;
        [$filters, $errors] = $this->filters($query);
        $events = [];
        $users = [];
        $total = 0;
        $page = 1;
        $lastPage = 1;
        $loadError = '';
        try {
            // Auteurs du journal, même désactivés ; inclure aussi le filtre sélectionné.
            $selectedUser = filter_var($filters['user_id'], FILTER_VALIDATE_INT);
            $users = $this->db->fetchAll(
                'SELECT u.id, u.nom, u.deleted_at FROM utilisateurs u
                 WHERE EXISTS (SELECT 1 FROM journal_actions j WHERE j.utilisateur_id = u.id) OR u.id = ?
                 ORDER BY u.nom, u.id',
                [is_int($selectedUser) ? $selectedUser : 0]
            );
            if ($errors === []) {
                [$where, $params] = $this->conditions($filters);
                $count = $this->db->fetchRow('SELECT COUNT(*) AS total FROM journal_actions j' . $where, $params);
                $total = $count === null ? 0 : (int) $count['total'];
                $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
                $requestedPage = is_string($query['page']) ? filter_var($query['page'], FILTER_VALIDATE_INT) : false;
                $page = min(max(1, is_int($requestedPage) ? $requestedPage : 1), $lastPage);
                $events = $this->db->fetchAll(
                    'SELECT j.id, j.action, j.utilisateur_id, j.entite_type, j.entite_id, j.created_at,
                            u.nom AS utilisateur_nom, u.deleted_at AS utilisateur_deleted_at
                     FROM journal_actions j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id' . $where . '
                     ORDER BY j.created_at DESC, j.id DESC LIMIT ? OFFSET ?',
                    array_merge($params, [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE])
                );
            }
        } catch (PDOException $exception) {
            $this->app->response()->status(503);
            $loadError = 'Le journal est momentanément indisponible. Veuillez réessayer plus tard.';
        }
        if ($loadError === '' && $errors !== []) {
            $this->app->response()->status(422);
        }

        $this->app->render('audit/index', [
            'events' => $events,
            'users' => $users,
            'actions' => self::ACTION_LABELS,
            'entity_labels' => self::ENTITY_LABELS,
            'filters' => $filters,
            'errors' => $errors,
            'load_error' => $loadError,
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'previous_url' => $page > 1 ? $this->pageUrl($filters, $page - 1) : '',
            'next_url' => $page < $lastPage ? $this->pageUrl($filters, $page + 1) : '',
        ]);
    }

    /**
     * @return array{array{action: string, user_id: string, date_from: string, date_to: string}, array<string, string>}
     */
    private function filters(Collection $query): array
    {
        $filters = [
            'action' => is_string($query['action']) ? trim($query['action']) : '',
            'user_id' => is_string($query['user_id']) ? trim($query['user_id']) : '',
            'date_from' => is_string($query['date_from']) ? trim($query['date_from']) : '',
            'date_to' => is_string($query['date_to']) ? trim($query['date_to']) : '',
        ];
        $errors = [];
        foreach (array_keys($filters) as $key) {
            if ($query[$key] !== null && !is_string($query[$key])) {
                $errors[$key] = 'Choisissez une seule valeur pour ce filtre.';
            }
        }
        if ($filters['action'] !== '' && !isset(self::ACTION_LABELS[$filters['action']])) {
            $errors['action'] = 'Choisissez une action proposée.';
            $filters['action'] = '';
        }
        if ($filters['user_id'] !== '' && $filters['user_id'] !== 'anonymous') {
            $userId = filter_var($filters['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($userId)) {
                $errors['user_id'] = 'Choisissez un utilisateur proposé ou les actions non authentifiées.';
                $filters['user_id'] = '';
            } else {
                $filters['user_id'] = (string) $userId;
            }
        }
        foreach (['date_from', 'date_to'] as $key) {
            if ($filters[$key] !== '' && !$this->isDate($filters[$key])) {
                $errors[$key] = 'Saisissez une date valide au format année-mois-jour.';
            }
        }
        if (!isset($errors['date_from']) && !isset($errors['date_to'])
            && $filters['date_from'] !== '' && $filters['date_to'] !== ''
            && $filters['date_from'] > $filters['date_to']) {
            $errors['date_to'] = 'La date de fin doit être postérieure ou égale à la date de début.';
        }

        return [$filters, $errors];
    }

    private function isDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * @param array{action: string, user_id: string, date_from: string, date_to: string} $filters
     * @return array{string, array<int, int|string>}
     */
    private function conditions(array $filters): array
    {
        $conditions = [];
        $params = [];
        if ($filters['action'] !== '') {
            $conditions[] = 'j.action = ?';
            $params[] = $filters['action'];
        }
        if ($filters['user_id'] === 'anonymous') {
            $conditions[] = 'j.utilisateur_id IS NULL';
        } elseif ($filters['user_id'] !== '') {
            $conditions[] = 'j.utilisateur_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if ($filters['date_from'] !== '') {
            $conditions[] = 'j.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to'] !== '') {
            $conditions[] = 'j.created_at <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }
        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    /** @param array{action: string, user_id: string, date_from: string, date_to: string} $filters */
    private function pageUrl(array $filters, int $page): string
    {
        $params = array_filter($filters, static function (string $value): bool { return $value !== ''; });
        $params['page'] = $page;
        return $this->config->baseUrl() . 'admin/journal?' . http_build_query($params);
    }
}
