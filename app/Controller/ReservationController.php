<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\Config;
use App\Utils\TransportAlerts;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDOException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;

/**
 * Réservations (commandes) et leurs lignes : un départ et un nombre de places.
 */
class ReservationController
{
    private const PAGE_SIZE = 10;

    private const STATUS_LABELS = [
        'en_attente' => 'En attente',
        'validee' => 'Validée',
        'effectuee' => 'Effectuée',
        'annulee' => 'Annulée',
    ];

    /** Changements possibles pour un gestionnaire ; absent = statut final. */
    private const TRANSITIONS = [
        'en_attente' => ['validee', 'annulee'],
        'validee' => ['effectuee', 'annulee'],
    ];

    /** Départ encore réservable (alias d et t). */
    private const BOOKABLE = "d.deleted_at IS NULL AND t.deleted_at IS NULL
        AND d.statut = 'programme' AND d.date_depart > CURRENT_TIMESTAMP";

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

    public function __construct(
        Engine $app,
        SimplePdo $db,
        Auth $auth,
        Session $session,
        Config $config
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->auth = $auth;
        $this->session = $session;
        $this->config = $config;
    }

    public function index(): void
    {
        $filters = $this->reservationFilters($this->app->request()->query);
        $conditions = [];
        $params = [];

        if (!$this->auth->isManager()) {
            $conditions[] = 'c.utilisateur_id = ?';
            $params[] = $this->userId();
        }
        if ($filters['q'] !== '') {
            $conditions[] = '(c.nom LIKE ? OR c.telephone LIKE ? OR EXISTS (
                SELECT 1
                FROM lignes_reservation rl
                INNER JOIN departs rd ON rd.id = rl.depart_id AND rd.deleted_at IS NULL
                INNER JOIN trajets rt ON rt.id = rd.trajet_id AND rt.deleted_at IS NULL
                WHERE rl.reservation_id = r.id
                  AND (rt.ville_depart LIKE ? OR rt.ville_arrivee LIKE ?)
            ))';
            $search = '%' . $filters['q'] . '%';
            array_push($params, $search, $search, $search, $search);
        }
        if ($filters['status'] !== '') {
            $conditions[] = 'r.statut = ?';
            $params[] = $filters['status'];
        }
        if ($filters['attention'] === 'late_pending') {
            $conditions[] = '(' . TransportAlerts::LATE_PENDING_CONDITION . ')';
        }
        if ($filters['date_from'] !== '') {
            $conditions[] = 'r.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to'] !== '') {
            $dateTo = new DateTimeImmutable($filters['date_to'], new DateTimeZone('UTC'));
            $conditions[] = 'r.created_at < ?';
            $params[] = $dateTo->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        $count = $this->db->fetchRow(
            'SELECT COUNT(r.id) AS total, COALESCE(SUM((
                    SELECT SUM(l.nombre_places * l.prix_unitaire_ariary)
                    FROM lignes_reservation l WHERE l.reservation_id = r.id
                )), 0) AS montant
             FROM reservations r
             INNER JOIN clients c ON c.id = r.client_id' . $where,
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
            'id' => 'r.id',
            'client' => 'c.nom',
            'date' => 'r.created_at',
            'total' => 'total_ariary',
            'status' => 'r.statut',
        ];
        $direction = strtoupper($filters['direction']);

        $reservations = $this->db->fetchAll(
            'SELECT r.id, r.statut, r.created_at, c.nom AS client_nom,
                    COUNT(l.id) AS nombre_lignes,
                    COALESCE(SUM(l.nombre_places * l.prix_unitaire_ariary), 0) AS total_ariary
             FROM reservations r
             INNER JOIN clients c ON c.id = r.client_id
             LEFT JOIN lignes_reservation l ON l.reservation_id = r.id' . $where . '
             GROUP BY r.id
             ORDER BY ' . $sortColumns[$filters['sort']] . ' ' . $direction . ', r.id DESC
             LIMIT ? OFFSET ?',
            array_merge($params, [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE])
        );

        $this->app->render('reservations/index', [
            'reservations' => $reservations,
            'labels' => self::STATUS_LABELS,
            'total' => $total,
            'total_ariary' => $count === null ? 0 : (int) $count['montant'],
            'page' => $page,
            'last_page' => $lastPage,
            'filters' => $filters,
            'status_labels' => self::STATUS_LABELS,
            'previous_url' => $page > 1
                ? $this->paginationUrl($filters, $page - 1)
                : '',
            'next_url' => $page < $lastPage
                ? $this->paginationUrl($filters, $page + 1)
                : '',
            'flash_success' => $this->consumeFlash(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $reservation = $this->findAllowed($id);
        if ($reservation !== null) {
            $this->renderShow($reservation);
        }
    }

    public function create(): void
    {
        $departId = $this->app->request()->query['depart_id'];
        $this->renderForm(
            null,
            [],
            ['client_id' => '', 'telephone' => ''],
            is_string($departId) ? [$departId => '1'] : []
        );
    }

    public function store(): void
    {
        $data = $this->app->request()->data;
        $values = [
            'client_id' => is_string($data['client_id']) ? $data['client_id'] : '',
            'telephone' => is_string($data['telephone']) ? trim($data['telephone']) : '',
        ];
        $places = $this->submittedPlaces();

        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm(null, ['form' => 'Le formulaire a expiré ou a déjà été envoyé. Vérifiez la liste avant de réessayer.'], $values, $places);
            return;
        }

        $errors = $this->validateClient($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm(null, $errors, $values, $places);
            return;
        }

        $errors = [];
        try {
            $id = $this->db->transaction(function () use ($values, $places, &$errors): int {
                // L'écriture d'abord : elle verrouille la base, les places
                // libres lues ensuite ne peuvent plus changer.
                $this->db->runQuery(
                    'INSERT INTO reservations (client_id, cree_par_id) VALUES (?, ?)',
                    [$this->resolveClientId($values), $this->userId()]
                );
                $id = (int) $this->db->lastInsertId();
                $this->saveLines($id, $places, $errors);

                return $id;
            });
        } catch (DomainException $e) {
            $this->app->response()->status(422);
            $this->renderForm(null, $errors, $values, $places);
            return;
        }

        $this->auth->rotateCsrfToken();
        $this->redirectTo($id, 'Réservation créée avec succès.');
    }

    /**
     * @param string|int $id
     */
    public function edit($id): void
    {
        $reservation = $this->findAllowed($id);
        if ($reservation === null) {
            return;
        }
        if (!$this->isEditable($reservation)) {
            $this->renderNotEditable($reservation);
            return;
        }

        $places = [];
        foreach ($this->lines((int) $id) as $line) {
            $places[(int) $line['depart_id']] = (string) $line['nombre_places'];
        }
        $this->renderForm($reservation, [], [], $places);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $reservation = $this->findAllowed($id);
        if ($reservation === null) {
            return;
        }
        if (!$this->isEditable($reservation)) {
            $this->renderNotEditable($reservation);
            return;
        }

        $places = $this->submittedPlaces();
        if (!$this->auth->isCsrfValid($this->app->request()->data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm($reservation, ['form' => 'Le formulaire a expiré. Veuillez réessayer.'], [], $places);
            return;
        }

        $errors = [];
        try {
            $this->db->transaction(function () use ($id, $places, &$errors): void {
                // Verrouille la base et revérifie le statut en une seule requête.
                $locked = $this->db->runQuery(
                    "UPDATE reservations SET statut = statut WHERE id = ? AND statut = 'en_attente'",
                    [(int) $id]
                );
                if ($locked->rowCount() === 0) {
                    $errors['form'] = 'Cette réservation n’est plus modifiable.';
                    throw new DomainException('Statut modifié entre-temps.');
                }
                $this->saveLines((int) $id, $places, $errors);
            });
        } catch (DomainException $e) {
            $this->app->response()->status(422);
            $this->renderForm($reservation, $errors, [], $places);
            return;
        }

        $this->redirectTo((int) $id, 'Réservation modifiée avec succès.');
    }

    /**
     * @param string|int $id
     */
    public function changeStatus($id): void
    {
        $reservation = $this->findAllowed($id);
        if ($reservation === null) {
            return;
        }

        $data = $this->app->request()->data;
        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderShow($reservation, 'Le formulaire a expiré. Veuillez réessayer.');
            return;
        }

        $current = (string) $reservation['statut'];
        $new = is_string($data['statut']) ? $data['statut'] : '';
        $actorId = $this->userId();
        try {
            $done = $this->db->transaction(function () use ($reservation, $current, $new, $actorId): bool {
                // Verrou d'écriture avant de relire les droits, les départs et les statuts.
                $locked = $this->db->runQuery(
                    'UPDATE reservations SET statut = statut WHERE id = ? AND statut = ?',
                    [(int) $reservation['id'], $current]
                )->rowCount();
                if ($locked !== 1) {
                    return false;
                }
                $actor = $this->db->fetchRow(
                    'SELECT u.role, c.utilisateur_id AS proprietaire_id
                     FROM utilisateurs u
                     INNER JOIN reservations r ON r.id = ?
                     INNER JOIN clients c ON c.id = r.client_id
                     WHERE u.id = ? AND u.deleted_at IS NULL',
                    [(int) $reservation['id'], $actorId]
                );
                if ($actor === null) {
                    return false;
                }
                $isManager = in_array($actor['role'], [Auth::GESTIONNAIRE, Auth::ADMINISTRATEUR], true);
                if (!$isManager && (int) $actor['proprietaire_id'] !== $actorId) {
                    return false;
                }
                if (!in_array($new, $this->allowedStatuses($reservation, $isManager), true)) {
                    return false;
                }
                $changed = $this->db->runQuery(
                    'UPDATE reservations SET statut = ? WHERE id = ? AND statut = ?',
                    [$new, (int) $reservation['id'], $current]
                )->rowCount();
                if ($changed !== 1) {
                    return false;
                }
                $this->db->runQuery(
                    'INSERT INTO historique_statuts_reservation
                        (reservation_id, ancien_statut, nouveau_statut, utilisateur_id) VALUES (?, ?, ?, ?)',
                    [(int) $reservation['id'], $current, $new, $actorId]
                );
                return true;
            });
        } catch (PDOException $exception) {
            $this->app->response()->status(503);
            $this->renderShow($reservation, 'Le changement de statut est indisponible. Aucun statut n’a été modifié. Veuillez réessayer.');
            return;
        }
        if (!$done) {
            $fresh = $this->findAllowed($id);
            if ($fresh === null) {
                return;
            }
            $this->app->response()->status(409);
            $this->renderShow($fresh, 'Ce changement de statut n’est pas autorisé. Actualisez la réservation.');
            return;
        }

        $this->auth->rotateCsrfToken();
        $this->redirectTo((int) $id, 'Statut mis à jour : ' . self::STATUS_LABELS[$new] . '.');
    }

    /**
     * Réservation demandée, ou null après avoir affiché une page 404 ou 403.
     *
     * @param string|int $id
     */
    private function findAllowed($id): ?Collection
    {
        $idNumber = filter_var((string) $id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $reservation = is_int($idNumber) ? $this->db->fetchRow(
            'SELECT r.id, r.statut, r.created_at, c.nom AS client_nom, c.utilisateur_id
             FROM reservations r
             INNER JOIN clients c ON c.id = r.client_id
             WHERE r.id = ?',
            [$idNumber]
        ) : null;

        if ($reservation === null) {
            $this->app->response()->status(404);
            $this->app->render('reservations/not_found', []);
            return null;
        }

        // Règle de propriété : la sienne, ou être gestionnaire.
        $isOwner = $reservation['utilisateur_id'] !== null
            && (int) $reservation['utilisateur_id'] === $this->userId();
        if (!$isOwner && !$this->auth->isManager()) {
            $this->app->response()->status(403);
            $this->app->render('errors/forbidden', []);
            return null;
        }

        return $reservation;
    }

    /**
     * @return array<int, string>
     */
    private function allowedStatuses(Collection $reservation, bool $isManager): array
    {
        $current = (string) $reservation['statut'];
        if ($isManager) {
            $statuses = self::TRANSITIONS[$current] ?? [];
            // Valider : tous les départs sont à venir. Effectuer : tous sont partis.
            if (!$this->allLines($reservation, self::BOOKABLE)) {
                $statuses = array_diff($statuses, ['validee']);
            }
            if (!$this->allLines($reservation, "d.statut <> 'annule' AND d.date_depart <= CURRENT_TIMESTAMP")) {
                $statuses = array_diff($statuses, ['effectuee']);
            }

            return array_values($statuses);
        }

        // Un utilisateur peut seulement annuler, avant validation.
        return $current === 'en_attente' ? ['annulee'] : [];
    }

    /** En attente, et aucun de ses départs n'est passé ou annulé. */
    private function isEditable(Collection $reservation): bool
    {
        return $reservation['statut'] === 'en_attente' && $this->allLines($reservation, self::BOOKABLE);
    }

    /**
     * Vrai si tous les départs de la réservation respectent la condition.
     *
     * @param string $condition SQL écrit dans ce fichier, jamais une saisie
     */
    private function allLines(Collection $reservation, string $condition): bool
    {
        return $this->db->fetchRow(
            'SELECT l.id FROM lignes_reservation l
             INNER JOIN departs d ON d.id = l.depart_id
             INNER JOIN trajets t ON t.id = d.trajet_id
             WHERE l.reservation_id = ? AND NOT (' . $condition . ')',
            [(int) $reservation['id']]
        ) === null;
    }

    /**
     * @return array<int, array<string, mixed>|Collection>
     */
    private function lines(int $reservationId): array
    {
        return $this->db->fetchAll(
            'SELECT l.id, l.depart_id, l.nombre_places, l.prix_unitaire_ariary,
                    l.nombre_places * l.prix_unitaire_ariary AS sous_total,
                    d.date_depart, t.ville_depart, t.ville_arrivee
             FROM lignes_reservation l
             INNER JOIN departs d ON d.id = l.depart_id
             INNER JOIN trajets t ON t.id = d.trajet_id
             WHERE l.reservation_id = ?
             ORDER BY d.date_depart',
            [$reservationId]
        );
    }

    /**
     * Départs réservables. Les places de la réservation en cours de
     * modification comptent comme libres pour elle.
     *
     * @return array<int, array<string, mixed>|Collection>
     */
    private function bookableDepartures(int $reservationId): array
    {
        return $this->db->fetchAll(
            "SELECT d.id, d.date_depart, d.prix_place_ariary, t.ville_depart, t.ville_arrivee,
                    d.capacite - COALESCE((
                        SELECT SUM(l.nombre_places)
                        FROM lignes_reservation l
                        INNER JOIN reservations r ON r.id = l.reservation_id
                        WHERE l.depart_id = d.id AND r.statut <> 'annulee' AND r.id <> ?
                    ), 0) AS places_libres
             FROM departs d
             INNER JOIN trajets t ON t.id = d.trajet_id
             WHERE " . self::BOOKABLE . '
             ORDER BY d.date_depart',
            [$reservationId]
        );
    }

    /**
     * Places saisies par départ ; les champs vides ou à 0 sont ignorés.
     *
     * @return array<int|string, string>
     */
    private function submittedPlaces(): array
    {
        $submitted = $this->app->request()->data['places'];
        $places = [];
        foreach (is_array($submitted) ? $submitted : [] as $departId => $value) {
            $value = is_string($value) ? trim($value) : 'invalide';
            if ($value !== '' && $value !== '0') {
                $places[$departId] = $value;
            }
        }

        return $places;
    }

    /**
     * Enregistre les lignes. À appeler dans une transaction, après une écriture.
     *
     * @param array<int|string, string> $places
     * @param array<string, string> $errors Rempli avec une erreur par champ
     * @throws DomainException si une ligne est invalide (rien n'est alors écrit)
     */
    private function saveLines(int $reservationId, array $places, array &$errors): void
    {
        if ($places === []) {
            $errors['places'] = 'Choisissez au moins une place.';
        }

        $departures = [];
        foreach ($this->bookableDepartures($reservationId) as $departure) {
            $departures[(int) $departure['id']] = $departure;
        }

        foreach ($places as $departId => $value) {
            $departure = $departures[$departId] ?? null;
            $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($departure === null) {
                // Le champ n'est plus affiché : message général
                $errors['places'] = 'Un des départs choisis n’est plus disponible.';
            } elseif (!is_int($number)) {
                $errors['places_' . $departId] = 'Saisissez un nombre entier positif.';
            } elseif ($number > (int) $departure['places_libres']) {
                $errors['places_' . $departId] = 'Il reste '
                    . max(0, (int) $departure['places_libres']) . ' place(s).';
            }
        }
        if ($errors !== []) {
            throw new DomainException('Lignes invalides.');
        }

        $existing = [];
        foreach ($this->lines($reservationId) as $line) {
            $existing[(int) $line['depart_id']] = (int) $line['id'];
        }
        foreach ($places as $departId => $value) {
            if (isset($existing[$departId])) {
                // Le prix copié à la réservation ne change pas.
                $this->db->runQuery(
                    'UPDATE lignes_reservation SET nombre_places = ? WHERE id = ?',
                    [(int) $value, $existing[$departId]]
                );
                unset($existing[$departId]);
            } else {
                $this->db->runQuery(
                    'INSERT INTO lignes_reservation
                        (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
                     VALUES (?, ?, ?, ?)',
                    [
                        $reservationId,
                        (int) $departId,
                        (int) $value,
                        (int) $departures[$departId]['prix_place_ariary'],
                    ]
                );
            }
        }

        // Lignes remises à zéro dans le formulaire
        foreach ($existing as $lineId) {
            $this->db->runQuery('DELETE FROM lignes_reservation WHERE id = ?', [$lineId]);
        }
    }

    /** Fiche client liée au compte connecté. */
    private function ownClient(): ?Collection
    {
        return $this->db->fetchRow(
            'SELECT id, deleted_at FROM clients WHERE utilisateur_id = ?',
            [$this->userId()]
        );
    }

    /**
     * @param array{client_id: string, telephone: string} $values
     * @return array<string, string>
     */
    private function validateClient(array $values): array
    {
        if ($this->auth->isManager()) {
            return $this->db->fetchRow(
                'SELECT id FROM clients WHERE id = ? AND deleted_at IS NULL',
                [ctype_digit($values['client_id']) ? (int) $values['client_id'] : 0]
            ) === null ? ['client_id' => 'Choisissez un client.'] : [];
        }

        $client = $this->ownClient();
        if ($client !== null) {
            return $client['deleted_at'] === null
                ? []
                : ['form' => 'Votre fiche client est désactivée. Contactez le guichet.'];
        }

        // Mêmes règles que la fiche client
        $digits = strlen((string) preg_replace('/\D/', '', $values['telephone']));
        if (
            strlen($values['telephone']) > 30
            || preg_match('/^[0-9+(). -]+$/D', $values['telephone']) !== 1
            || $digits < 5
            || $digits > 15
        ) {
            return ['telephone' => 'Saisissez un numéro de téléphone valide.'];
        }

        return [];
    }

    /**
     * @param array{client_id: string, telephone: string} $values
     */
    private function resolveClientId(array $values): int
    {
        if ($this->auth->isManager()) {
            return (int) $values['client_id'];
        }

        $client = $this->ownClient();
        if ($client !== null) {
            return (int) $client['id'];
        }

        // Première réservation : on crée la fiche client du compte.
        $user = $this->auth->user();
        $this->db->runQuery(
            'INSERT INTO clients (utilisateur_id, nom, telephone, email) VALUES (?, ?, ?, ?)',
            [$this->userId(), $user['nom'] ?? '', $values['telephone'], $user['email'] ?? null]
        );

        return (int) $this->db->lastInsertId();
    }

    private function userId(): int
    {
        $user = $this->auth->user();

        return $user === null ? 0 : $user['id'];
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $values
     * @param array<int|string, string> $places
     */
    private function renderForm(?Collection $reservation, array $errors, array $values, array $places): void
    {
        $isManager = $this->auth->isManager();
        $this->app->render('reservations/form', [
            'csrf_token' => $this->auth->csrfToken(),
            'reservation' => $reservation,
            'errors' => $errors,
            'values' => $values,
            'places' => $places,
            'departures' => $this->bookableDepartures($reservation === null ? 0 : (int) $reservation['id']),
            'clients' => $reservation === null && $isManager ? $this->db->fetchAll(
                'SELECT id, nom, telephone FROM clients WHERE deleted_at IS NULL ORDER BY nom'
            ) : [],
            'ask_client' => $reservation === null && $isManager,
            'ask_phone' => $reservation === null && !$isManager && $this->ownClient() === null,
        ]);
    }

    private function renderShow(Collection $reservation, string $error = ''): void
    {
        $lines = $this->lines((int) $reservation['id']);
        $total = 0;
        foreach ($lines as $line) {
            $total += (int) $line['sous_total'];
        }

        $history = [];
        $historyError = '';
        try {
            $history = $this->db->fetchAll(
                'SELECT h.id, h.ancien_statut, h.nouveau_statut, h.utilisateur_id, h.created_at,
                        u.nom AS utilisateur_nom, u.deleted_at AS utilisateur_deleted_at
                 FROM historique_statuts_reservation h
                 INNER JOIN utilisateurs u ON u.id = h.utilisateur_id
                 WHERE h.reservation_id = ? ORDER BY h.created_at ASC, h.id ASC',
                [(int) $reservation['id']]
            );
        } catch (PDOException $exception) {
            if ($error === '') {
                $this->app->response()->status(503);
            }
            $historyError = 'L’historique est momentanément indisponible. Veuillez réessayer plus tard.';
        }

        $this->app->render('reservations/show', [
            'csrf_token' => $this->auth->csrfToken(),
            'reservation' => $reservation,
            'lines' => $lines,
            'total' => $total,
            'labels' => self::STATUS_LABELS,
            'next_statuses' => $this->allowedStatuses($reservation, $this->auth->isManager()),
            'editable' => $this->isEditable($reservation),
            'error' => $error,
            'flash_success' => $this->consumeFlash(),
            'status_history' => $history,
            'history_error' => $historyError,
        ]);
    }

    private function renderNotEditable(Collection $reservation): void
    {
        $this->app->response()->status(409);
        $this->renderShow(
            $reservation,
            'Cette réservation n’est plus modifiable : elle a été traitée, ou un de ses départs est passé ou annulé.'
        );
    }

    private function redirectTo(int $id, string $message): void
    {
        $this->session->set('reservation_flash_success', $message);
        $this->app->redirect($this->config->baseUrl() . 'reservations/' . $id, 303);
    }

    private function consumeFlash(): string
    {
        $message = $this->session->get('reservation_flash_success');
        $this->session->set('reservation_flash_success', '');

        return is_string($message) ? $message : '';
    }

    /**
     * @return array{q: string, status: string, attention: string, date_from: string, date_to: string, sort: string, direction: string}
     */
    private function reservationFilters(Collection $query): array
    {
        $search = $query['q'];
        $status = $query['status'];
        $sort = $query['sort'];
        $direction = $query['direction'];

        return [
            'q' => is_string($search) ? substr(trim($search), 0, 200) : '',
            'status' => is_string($status) && isset(self::STATUS_LABELS[$status]) ? $status : '',
            'attention' => $query['attention'] === 'late_pending' ? 'late_pending' : '',
            'date_from' => $this->queryDate($query, 'date_from'),
            'date_to' => $this->queryDate($query, 'date_to'),
            'sort' => is_string($sort) && in_array(
                $sort,
                ['id', 'client', 'date', 'total', 'status'],
                true
            ) ? $sort : 'id',
            'direction' => $direction === 'asc' ? 'asc' : 'desc',
        ];
    }

    private function queryDate(Collection $query, string $key): string
    {
        $value = $query[$key];
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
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
     * @param array{q: string, status: string, attention: string, date_from: string, date_to: string, sort: string, direction: string} $filters
     */
    private function paginationUrl(array $filters, int $page): string
    {
        $query = [
            'page' => $page,
            'sort' => $filters['sort'],
            'direction' => $filters['direction'],
        ];
        foreach (['q', 'status', 'attention', 'date_from', 'date_to'] as $key) {
            if ($filters[$key] !== '') {
                $query[$key] = $filters[$key];
            }
        }

        return $this->config->baseUrl() . 'reservations?' . http_build_query($query);
    }
}
