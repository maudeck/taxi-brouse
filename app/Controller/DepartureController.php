<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditException;
use App\Utils\AuditLogger;
use App\Utils\Config;
use PDOException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;

class DepartureController
{
    private const PAGE_SIZE = 10;
    private const PRICE_MAX = 10000000;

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
        $filters = $this->departureFilters($this->app->request()->query);
        $reservedSeats = "COALESCE(SUM(CASE
            WHEN r.statut IN ('en_attente', 'validee', 'effectuee')
            THEN l.nombre_places ELSE 0
        END), 0)";
        $availableSeats = "MAX(0, d.capacite - {$reservedSeats})";
        $from = ' FROM departs d
                  INNER JOIN trajets t ON t.id = d.trajet_id AND t.deleted_at IS NULL
                  LEFT JOIN lignes_reservation l ON l.depart_id = d.id
                  LEFT JOIN reservations r ON r.id = l.reservation_id
                  WHERE d.deleted_at IS NULL
                    AND d.statut = \'programme\'
                    AND d.date_depart >= CURRENT_TIMESTAMP';
        $params = [];

        if ($filters['q'] !== '') {
            $from .= ' AND (t.ville_depart LIKE ? OR t.ville_arrivee LIKE ?)';
            $search = '%' . $filters['q'] . '%';
            $params[] = $search;
            $params[] = $search;
        }
        if ($filters['date_from'] !== '') {
            $from .= ' AND d.date_depart >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to'] !== '') {
            $dateTo = new DateTimeImmutable($filters['date_to'], new DateTimeZone('UTC'));
            $from .= ' AND d.date_depart < ?';
            $params[] = $dateTo->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }

        $having = '';
        if ($filters['availability'] === 'available') {
            $having = " HAVING {$availableSeats} > 0";
        } elseif ($filters['availability'] === 'full') {
            $having = " HAVING {$availableSeats} = 0";
        }

        $count = $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM (
                SELECT d.id' . $from . '
                GROUP BY d.id' . $having . '
            ) AS matching_departures',
            $params
        );
        $total = $count === null ? 0 : (int) $count['total'];
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $requested = filter_var(
            $this->app->request()->query['page'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $page = min(max(1, is_int($requested) ? $requested : 1), $lastPage);

        $sortColumns = [
            'date' => 'd.date_depart',
            'route' => 't.ville_depart',
            'price' => 'd.prix_place_ariary',
            'availability' => 'places_disponibles',
        ];
        $direction = strtoupper($filters['direction']);
        $departures = $this->db->fetchAll(
            'SELECT d.id, d.date_depart, d.date_arrivee_prevue, d.prix_place_ariary,
                    d.capacite, t.ville_depart, t.ville_arrivee,
                    ' . $reservedSeats . ' AS places_reservees,
                    ' . $availableSeats . ' AS places_disponibles' . $from . '
             GROUP BY d.id' . $having . '
             ORDER BY ' . $sortColumns[$filters['sort']] . ' ' . $direction . ', d.id ASC
             LIMIT ? OFFSET ?',
            array_merge($params, [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE])
        );

        $this->app->render('departures/index', [
            'departures' => $departures,
            'total' => $total,
            'filters' => $filters,
            'page' => $page,
            'last_page' => $lastPage,
            'previous_url' => $page > 1
                ? $this->paginationUrl('departs', $filters, $page - 1)
                : '',
            'next_url' => $page < $lastPage
                ? $this->paginationUrl('departs', $filters, $page + 1)
                : '',
            'flash_success' => $this->consumeFlash(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $departure = $this->findDeparture($id);
        if ($departure === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->render('departures/show', [
            'departure' => $departure,
            'upcoming' => $this->isUpcoming($departure),
            'places_disponibles' => max(
                0,
                (int) $departure['capacite'] - (int) $departure['places_reservees']
            ),
            'flash_success' => $this->consumeFlash(),
        ]);
    }

    public function create(): void
    {
        $this->renderForm([], $this->emptyValues(), 'Créer un départ');
    }

    public function store(): void
    {
        $data = $this->app->request()->data;
        $values = $this->submittedValues($data);
        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm(
                ['form' => 'Le formulaire a expiré ou a déjà été envoyé. Vérifiez la liste avant de réessayer.'],
                $values,
                'Créer un départ'
            );
            return;
        }

        $errors = $this->validateDeparture($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm($errors, $values, 'Créer un départ');
            return;
        }

        $this->db->runQuery(
            'INSERT INTO departs
                (trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue,
                 prix_place_ariary, capacite)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            $this->databaseValues($values)
        );
        $id = (int) $this->db->lastInsertId();
        $this->auth->rotateCsrfToken();
        $this->session->set('departure_flash_success', 'Départ créé avec succès.');
        $this->app->redirect($this->config->baseUrl() . 'departs/' . $id, 303);
    }

    /**
     * @param string|int $id
     */
    public function edit($id): void
    {
        $departure = $this->findDeparture($id);
        if ($departure === null) {
            $this->renderNotFound();
            return;
        }

        if (!$this->isUpcoming($departure)) {
            $this->renderNotEditable($departure);
            return;
        }

        $this->renderForm([], [
            'trajet_id' => (string) $departure['trajet_id'],
            'vehicule_id' => (string) $departure['vehicule_id'],
            'chauffeur_id' => (string) $departure['chauffeur_id'],
            'date_depart' => $this->inputDate((string) $departure['date_depart']),
            'date_arrivee_prevue' => $this->inputDate((string) $departure['date_arrivee_prevue']),
            'prix_place_ariary' => (string) $departure['prix_place_ariary'],
            'capacite' => (string) $departure['capacite'],
        ], 'Modifier le départ', (int) $id);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $departure = $this->findDeparture($id);
        if ($departure === null) {
            $this->renderNotFound();
            return;
        }
        if (!$this->isUpcoming($departure)) {
            $this->renderNotEditable($departure);
            return;
        }

        $data = $this->app->request()->data;
        $values = $this->submittedValues($data);
        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm(
                ['form' => 'Le formulaire a expiré ou a déjà été envoyé. Vérifiez la liste avant de réessayer.'],
                $values,
                'Modifier le départ',
                (int) $id
            );
            return;
        }

        $errors = $this->validateDeparture($values, (int) $id);
        if (
            !isset($errors['capacite'])
            && (int) $values['capacite'] < (int) $departure['places_reservees']
        ) {
            $errors['capacite'] = 'La capacité ne peut pas être inférieure aux '
                . (int) $departure['places_reservees'] . ' place(s) déjà réservée(s).';
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm($errors, $values, 'Modifier le départ', (int) $id);
            return;
        }

        $this->db->runQuery(
            'UPDATE departs
             SET trajet_id = ?, vehicule_id = ?, chauffeur_id = ?, date_depart = ?,
                 date_arrivee_prevue = ?, prix_place_ariary = ?, capacite = ?
             WHERE id = ? AND deleted_at IS NULL',
            array_merge($this->databaseValues($values), [(int) $id])
        );
        $this->session->set('departure_flash_success', 'Départ modifié avec succès.');
        $this->app->redirect($this->config->baseUrl() . 'departs/' . (int) $id, 303);
    }

    /**
     * @param string|int $id
     */
    public function deleteConfirm($id): void
    {
        $departure = $this->findDeparture($id);
        if ($departure === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->render('departures/delete', [
            'departure' => $departure,
            'csrf_token' => $this->auth->csrfToken(),
            'errors' => [],
        ]);
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $departure = $this->findDeparture($id);
        if ($departure === null) {
            $this->renderNotFound();
            return;
        }

        $data = $this->app->request()->data;
        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderDeleteConfirm($departure, ['Le formulaire a expiré. Veuillez réessayer.']);
            return;
        }

        $user = $this->auth->user();
        if ($user === null || !$this->auth->isManager()) {
            $this->app->response()->status(403);
            $this->renderDeleteConfirm($departure, ['Vous n’avez pas les droits nécessaires pour archiver ce départ.']);
            return;
        }
        try {
            $archived = $this->db->transaction(function () use ($id, $user): bool {
                $affected = $this->db->runQuery(
                    'UPDATE departs SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL',
                    [(int) $id]
                )->rowCount();
                if ($affected !== 1) {
                    return false;
                }
                $activeReservation = $this->db->fetchRow(
                    "SELECT r.id FROM lignes_reservation l
                     INNER JOIN reservations r ON r.id = l.reservation_id
                     WHERE l.depart_id = ? AND r.statut IN ('en_attente', 'validee') LIMIT 1",
                    [(int) $id]
                );
                if ($activeReservation !== null) {
                    throw new DomainException('Ce départ ne peut pas être archivé tant qu’il possède des réservations en attente ou validées.');
                }
                $this->audit->archived('depart', (int) $id, $user['id']);
                return true;
            });
        } catch (DomainException $exception) {
            $this->app->response()->status(409);
            $this->renderDeleteConfirm($departure, [$exception->getMessage()]);
            return;
        } catch (AuditException | PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderDeleteConfirm($departure, ['L’archivage est indisponible. Aucun élément n’a été archivé. Veuillez réessayer.']);
            return;
        }
        if (!$archived) {
            $this->app->response()->status(409);
            $this->renderDeleteConfirm($departure, ['Cet élément n’a pas pu être archivé. Actualisez la liste.']);
            return;
        }
        $this->auth->rotateCsrfToken();
        $this->session->set('trash_flash_success', 'Départ archivé. Les réservations restent dans l’historique.');
        $this->app->redirect($this->config->baseUrl() . 'corbeille', 303);
    }

    /**
     * @param string|int $id
     * @return Collection|null
     */
    private function findDeparture($id): ?Collection
    {
        $idNumber = filter_var((string) $id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if (!is_int($idNumber)) {
            return null;
        }

        return $this->db->fetchRow(
            'SELECT d.id, d.trajet_id, d.vehicule_id, d.chauffeur_id,
                    d.date_depart, d.date_arrivee_prevue, d.prix_place_ariary,
                    d.capacite, d.statut, t.ville_depart, t.ville_arrivee,
                    t.duree_minutes, v.modele AS vehicule_modele,
                    h.nom AS chauffeur_nom,
                    COALESCE(SUM(CASE
                        WHEN r.statut IN (\'en_attente\', \'validee\', \'effectuee\')
                        THEN l.nombre_places ELSE 0
                    END), 0) AS places_reservees
             FROM departs d
             INNER JOIN trajets t ON t.id = d.trajet_id
             INNER JOIN vehicules v ON v.id = d.vehicule_id
             INNER JOIN chauffeurs h ON h.id = d.chauffeur_id
             LEFT JOIN lignes_reservation l ON l.depart_id = d.id
             LEFT JOIN reservations r ON r.id = l.reservation_id
             WHERE d.id = ? AND d.deleted_at IS NULL AND t.deleted_at IS NULL
             GROUP BY d.id',
            [$idNumber]
        );
    }

    /** Programmé et pas encore parti : seul cas où on peut le modifier. */
    private function isUpcoming(Collection $departure): bool
    {
        return $departure['statut'] === 'programme'
            && (string) $departure['date_depart'] > gmdate('Y-m-d H:i:s');
    }

    private function renderNotEditable(Collection $departure): void
    {
        $this->app->response()->status(409);
        $this->app->render('departures/show', [
            'departure' => $departure,
            'upcoming' => false,
            'places_disponibles' => 0,
        ]);
    }

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('departures/not_found', []);
    }

    /**
     * @param array<int, string> $errors
     */
    private function renderDeleteConfirm(Collection $departure, array $errors): void
    {
        $this->app->render('departures/delete', [
            'departure' => $departure,
            'csrf_token' => $this->auth->csrfToken(),
            'errors' => $errors,
        ]);
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $values
     */
    private function renderForm(
        array $errors,
        array $values,
        string $title,
        ?int $departureId = null
    ): void {
        $this->app->render('departures/form', [
            'csrf_token' => $this->auth->csrfToken(),
            'errors' => $errors,
            'values' => $values,
            'title' => $title,
            'departure_id' => $departureId,
            'trajets' => $this->db->fetchAll(
                'SELECT id, ville_depart, ville_arrivee
                 FROM trajets WHERE deleted_at IS NULL
                 ORDER BY ville_depart, ville_arrivee'
            ),
            'vehicules' => $this->db->fetchAll(
                'SELECT id, immatriculation, modele, nombre_places
                 FROM vehicules WHERE deleted_at IS NULL
                 ORDER BY immatriculation'
            ),
            'chauffeurs' => $this->db->fetchAll(
                'SELECT id, nom FROM chauffeurs
                 WHERE deleted_at IS NULL ORDER BY nom'
            ),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function emptyValues(): array
    {
        return [
            'trajet_id' => '',
            'vehicule_id' => '',
            'chauffeur_id' => '',
            'date_depart' => '',
            'date_arrivee_prevue' => '',
            'prix_place_ariary' => '',
            'capacite' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function submittedValues(Collection $data): array
    {
        $values = [];
        foreach (array_keys($this->emptyValues()) as $key) {
            $value = $data[$key];
            $values[$key] = is_string($value) ? trim($value) : '';
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function validateDeparture(array $values, ?int $excludeId = null): array
    {
        $errors = [];
        $routeId = $this->positiveInteger($values['trajet_id']);
        $vehicleId = $this->positiveInteger($values['vehicule_id']);
        $driverId = $this->positiveInteger($values['chauffeur_id']);
        $vehicle = $vehicleId === null ? null : $this->db->fetchRow(
            'SELECT nombre_places FROM vehicules WHERE id = ? AND deleted_at IS NULL',
            [$vehicleId]
        );

        if ($routeId === null || $this->db->fetchRow(
            'SELECT id FROM trajets WHERE id = ? AND deleted_at IS NULL',
            [$routeId]
        ) === null) {
            $errors['trajet_id'] = 'Choisissez un trajet actif.';
        }
        if ($vehicle === null) {
            $errors['vehicule_id'] = 'Choisissez un véhicule actif.';
        }
        if ($driverId === null || $this->db->fetchRow(
            'SELECT id FROM chauffeurs WHERE id = ? AND deleted_at IS NULL',
            [$driverId]
        ) === null) {
            $errors['chauffeur_id'] = 'Choisissez un chauffeur actif.';
        }

        $capacity = $this->positiveInteger($values['capacite']);
        if ($capacity === null) {
            $errors['capacite'] = 'La capacité doit être un nombre entier positif.';
        } elseif ($vehicle !== null && $capacity > (int) $vehicle['nombre_places']) {
            $errors['capacite'] = 'La capacité ne peut pas dépasser les places du véhicule.';
        }

        if (preg_match('/^[0-9]+$/D', $values['prix_place_ariary']) !== 1) {
            $errors['prix_place_ariary'] = 'Le prix doit être un montant entier positif ou nul.';
        } elseif (strlen($values['prix_place_ariary']) > 8 || (int) $values['prix_place_ariary'] > self::PRICE_MAX) {
            $errors['prix_place_ariary'] = 'Le prix ne peut pas dépasser 10 000 000 Ar.';
        }

        $start = $this->parseDate($values['date_depart']);
        $end = $this->parseDate($values['date_arrivee_prevue']);
        if ($start === null || $start < new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            $errors['date_depart'] = 'Choisissez une date de départ future valide.';
        }
        if ($end === null || ($start !== null && $end <= $start)) {
            $errors['date_arrivee_prevue'] = 'L’arrivée doit être postérieure au départ.';
        }

        if (
            $routeId !== null
            && $vehicleId !== null
            && $driverId !== null
            && $start !== null
            && $end !== null
            && $end > $start
            && $this->hasScheduleConflict(
                $vehicleId,
                $driverId,
                $start,
                $end,
                $excludeId
            )
        ) {
            $errors['date_depart'] = 'Le véhicule ou le chauffeur est déjà affecté à cette période.';
        }

        return $errors;
    }

    private function hasScheduleConflict(
        int $vehicleId,
        int $driverId,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        ?int $excludeId
    ): bool {
        $sql = 'SELECT id FROM departs
                WHERE deleted_at IS NULL AND statut = \'programme\'
                  AND (vehicule_id = ? OR chauffeur_id = ?)
                  AND date_depart < ? AND date_arrivee_prevue > ?';
        $params = [
            $vehicleId,
            $driverId,
            $end->format('Y-m-d H:i:s'),
            $start->format('Y-m-d H:i:s'),
        ];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }

        return $this->db->fetchRow($sql, $params) !== null;
    }

    /**
     * @param array<string, string> $values
     * @return array<int, int|string>
     */
    private function databaseValues(array $values): array
    {
        $start = $this->parseDate($values['date_depart']);
        $end = $this->parseDate($values['date_arrivee_prevue']);

        return [
            (int) $values['trajet_id'],
            (int) $values['vehicule_id'],
            (int) $values['chauffeur_id'],
            $start === null ? '' : $start->format('Y-m-d H:i:s'),
            $end === null ? '' : $end->format('Y-m-d H:i:s'),
            (int) $values['prix_place_ariary'],
            (int) $values['capacite'],
        ];
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $value,
            new DateTimeZone('UTC')
        );
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d\TH:i') !== $value
        ) {
            return null;
        }

        return $date;
    }

    private function inputDate(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date,
            new DateTimeZone('UTC')
        );

        return $parsed === false ? '' : $parsed->format('Y-m-d\TH:i');
    }

    private function positiveInteger(string $value): ?int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return is_int($integer) ? $integer : null;
    }

    /**
     * @return array{q: string, date_from: string, date_to: string, availability: string, sort: string, direction: string}
     */
    private function departureFilters(Collection $query): array
    {
        $sort = $this->queryString($query, 'sort');
        $direction = $this->queryString($query, 'direction');
        $availability = $this->queryString($query, 'availability');

        return [
            'q' => substr(trim($this->queryString($query, 'q')), 0, 200),
            'date_from' => $this->queryDate($query, 'date_from'),
            'date_to' => $this->queryDate($query, 'date_to'),
            'availability' => in_array($availability, ['available', 'full'], true)
                ? $availability
                : '',
            'sort' => in_array($sort, ['date', 'route', 'price', 'availability'], true)
                ? $sort
                : 'date',
            'direction' => $direction === 'desc' ? 'desc' : 'asc',
        ];
    }

    private function queryString(Collection $query, string $key): string
    {
        $value = $query[$key];

        return is_string($value) ? $value : '';
    }

    private function queryDate(Collection $query, string $key): string
    {
        $value = $this->queryString($query, $key);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            return '';
        }

        return $value;
    }

    /**
     * @param array{q: string, date_from: string, date_to: string, availability: string, sort: string, direction: string} $filters
     */
    private function paginationUrl(string $path, array $filters, int $page): string
    {
        $query = [
            'page' => $page,
            'sort' => $filters['sort'],
            'direction' => $filters['direction'],
        ];
        foreach (['q', 'date_from', 'date_to', 'availability'] as $key) {
            if ($filters[$key] !== '') {
                $query[$key] = $filters[$key];
            }
        }

        return $this->config->baseUrl() . $path . '?' . http_build_query($query);
    }

    private function consumeFlash(): string
    {
        $message = $this->session->get('departure_flash_success');
        $this->session->set('departure_flash_success', '');

        return is_string($message) ? $message : '';
    }
}
