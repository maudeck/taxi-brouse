<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditLog;
use App\Utils\Config;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PDOException;

/**
 * Réservations (commandes), lignes et sièges attribués.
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
        $preferredDepartureId = $this->preferredDepartureId(
            $this->app->request()->query['depart_id']
        );
        $this->renderForm(
            null,
            [],
            ['client_id' => '', 'telephone' => ''],
            [],
            $preferredDepartureId
        );
    }

    public function store(): void
    {
        $data = $this->app->request()->data;
        $values = [
            'client_id' => is_string($data['client_id']) ? $data['client_id'] : '',
            'telephone' => is_string($data['telephone']) ? trim($data['telephone']) : '',
        ];
        $seats = $this->submittedSeats();
        $preferredDepartureId = $this->preferredDepartureId($data['preferred_departure_id']);

        if (!$this->auth->isCsrfValid($data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm(null, ['form' => 'Le formulaire a expiré ou a déjà été envoyé. Vérifiez la liste avant de réessayer.'], $values, $seats, $preferredDepartureId);
            return;
        }

        $errors = $this->validateClient($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm(null, $errors, $values, $seats, $preferredDepartureId);
            return;
        }

        $errors = [];
        try {
            $id =             $this->db->transaction(function () use ($values, $seats, $preferredDepartureId, &$errors): int {
                // L'écriture d'abord : elle verrouille la base, les places
                // libres lues ensuite ne peuvent plus changer.
                $this->db->runQuery(
                    'INSERT INTO reservations (client_id, cree_par_id) VALUES (?, ?)',
                    [$this->resolveClientId($values), $this->userId()]
                );
                $id = (int) $this->db->lastInsertId();
                $this->saveLines($id, $seats, $errors, $preferredDepartureId);

                return $id;
            });
        } catch (DomainException $e) {
            $this->app->response()->status(422);
            $this->renderForm(null, $errors, $values, $seats, $preferredDepartureId);
            return;
        } catch (PDOException $e) {
            if (!$this->isSeatConflict($e)) {
                throw $e;
            }
            $this->app->response()->status(409);
            $this->renderForm(
                null,
                ['seats' => 'Une place vient d’être réservée par un autre client. Vérifiez le plan et réessayez.'],
                $values,
                $seats,
                $preferredDepartureId
            );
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

        $this->renderForm($reservation, [], [], $this->reservationSeats((int) $id));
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

        $seats = $this->submittedSeats();
        if (!$this->auth->isCsrfValid($this->app->request()->data['csrf_token'])) {
            $this->app->response()->status(403);
            $this->renderForm($reservation, ['form' => 'Le formulaire a expiré. Veuillez réessayer.'], [], $seats);
            return;
        }

        $errors = [];
        try {
            $this->db->transaction(function () use ($id, $seats, &$errors): void {
                // Verrouille la base et revérifie le statut en une seule requête.
                $locked = $this->db->runQuery(
                    "UPDATE reservations SET statut = statut WHERE id = ? AND statut = 'en_attente'",
                    [(int) $id]
                );
                if ($locked->rowCount() === 0) {
                    $errors['form'] = 'Cette réservation n’est plus modifiable.';
                    throw new DomainException('Statut modifié entre-temps.');
                }
                $this->saveLines((int) $id, $seats, $errors);
            });
        } catch (DomainException $e) {
            $this->app->response()->status(422);
            $this->renderForm($reservation, $errors, [], $seats);
            return;
        } catch (PDOException $e) {
            if (!$this->isSeatConflict($e)) {
                throw $e;
            }
            $this->app->response()->status(409);
            $this->renderForm(
                $reservation,
                ['seats' => 'Une place vient d’être réservée par un autre client. Vérifiez le plan et réessayez.'],
                [],
                $seats
            );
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
        // « AND statut = ? » : refuse si quelqu'un l'a changé entre-temps.
        $done = in_array($new, $this->allowedStatuses($reservation), true)
            && $this->db->transaction(function () use ($new, $id, $current): bool {
                $updated = $this->db->runQuery(
                    'UPDATE reservations SET statut = ? WHERE id = ? AND statut = ?',
                    [$new, (int) $id, $current]
                )->rowCount() === 1;
                if ($updated) {
                    $this->db->runQuery(
                        'INSERT INTO reservation_status_history
                         (reservation_id, old_status, new_status, changed_by_id)
                         VALUES (?, ?, ?, ?)',
                        [(int) $id, $current, $new, $this->userId()]
                    );
                    AuditLog::record(
                        $this->db,
                        $this->userId(),
                        'reservation_status_changed',
                        'reservation',
                        (int) $id,
                        ['old_status' => $current, 'new_status' => $new]
                    );
                }
                if ($updated && $new === 'annulee') {
                    $this->db->runQuery(
                        'DELETE FROM sieges_reservation WHERE reservation_id = ?',
                        [(int) $id]
                    );
                }

                return $updated;
            });
        if (!$done) {
            $this->app->response()->status(409);
            $this->renderShow($reservation, 'Ce changement de statut n’est pas autorisé.');
            return;
        }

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
    private function allowedStatuses(Collection $reservation): array
    {
        $current = (string) $reservation['statut'];
        if ($this->auth->isManager()) {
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
        $lines = $this->db->fetchAll(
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
        $seats = $this->reservationSeats($reservationId);

        foreach ($lines as $line) {
            $line['sieges'] = implode(', ', $seats[(int) $line['depart_id']] ?? []);
        }

        return $lines;
    }

    /**
     * Départs réservables. Les places de la réservation en cours de
     * modification comptent comme libres pour elle.
     *
     * @return array<int, array<string, mixed>|Collection>
     */
    private function bookableDepartures(int $reservationId, ?int $departureId = null): array
    {
        $departureFilter = $departureId === null ? '' : ' AND d.id = ?';
        $params = $departureId === null ? [$reservationId] : [$reservationId, $departureId];

        return $this->db->fetchAll(
            "SELECT d.id, d.date_depart, d.prix_place_ariary, t.ville_depart, t.ville_arrivee,
                    d.capacite, d.capacite - (
                        SELECT COUNT(*)
                        FROM sieges_reservation s
                        INNER JOIN reservations r ON r.id = s.reservation_id
                        WHERE s.depart_id = d.id
                          AND r.statut <> 'annulee' AND r.id <> ?
                    ) AS places_libres
             FROM departs d
             INNER JOIN trajets t ON t.id = d.trajet_id
             WHERE " . self::BOOKABLE . $departureFilter . '
             ORDER BY d.date_depart',
            $params
        );
    }

    /**
     * Sièges cochés par départ ; les groupes vides sont ignorés.
     *
     * @return array<int|string, array<int, string>>
     */
    private function submittedSeats(): array
    {
        $submitted = $this->app->request()->data['seats'];
        $seats = [];
        foreach (is_array($submitted) ? $submitted : [] as $departId => $values) {
            if (!is_array($values)) {
                $seats[$departId] = ['invalide'];
                continue;
            }

            $selected = [];
            foreach ($values as $value) {
                $value = is_string($value) ? trim($value) : 'invalide';
                if ($value !== '') {
                    $selected[] = $value;
                }
            }
            if ($selected !== []) {
                $seats[$departId] = $selected;
            }
        }

        return $seats;
    }

    /**
     * Enregistre les lignes. À appeler dans une transaction, après une écriture.
     *
     * @param array<int|string, array<int, string>> $seats
     * @param array<string, string> $errors Rempli avec une erreur par champ
     * @throws DomainException si une ligne est invalide (rien n'est alors écrit)
     */
    private function saveLines(
        int $reservationId,
        array $seats,
        array &$errors,
        ?int $departureId = null
    ): void
    {
        if ($seats === []) {
            $errors['seats'] = 'Choisissez au moins une place sur le plan.';
        }

        $departures = [];
        foreach ($this->bookableDepartures($reservationId, $departureId) as $departure) {
            $departures[(int) $departure['id']] = $departure;
        }

        $occupiedSeats = $this->occupiedSeats($reservationId);
        foreach ($seats as $departId => $numbers) {
            $departure = $departures[$departId] ?? null;
            if ($departure === null) {
                // Le champ n'est plus affiché : message général
                $errors['seats'] = 'Un des départs choisis n’est plus disponible.';
                continue;
            }

            $seen = [];
            foreach ($numbers as $value) {
                $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!is_int($number) || $number > (int) $departure['capacite']) {
                    $errors['seats_' . $departId] = 'Choisissez uniquement des places du véhicule.';
                    continue;
                }
                if (isset($seen[$number])) {
                    $errors['seats_' . $departId] = 'Une place ne peut être choisie qu’une seule fois.';
                    continue;
                }
                $seen[$number] = true;
                if (in_array($number, $occupiedSeats[$departId] ?? [], true)) {
                    $errors['seats_' . $departId] = 'La place ' . $number . ' vient d’être réservée. Choisissez-en une autre.';
                }
            }
        }
        if ($errors !== []) {
            throw new DomainException('Lignes invalides.');
        }

        $existing = [];
        foreach ($this->lines($reservationId) as $line) {
            $existing[(int) $line['depart_id']] = (int) $line['id'];
        }
        foreach ($seats as $departId => $numbers) {
            if (isset($existing[$departId])) {
                // Le prix copié à la réservation ne change pas.
                $this->db->runQuery(
                    'UPDATE lignes_reservation SET nombre_places = ? WHERE id = ?',
                    [count($numbers), $existing[$departId]]
                );
            } else {
                $this->db->runQuery(
                    'INSERT INTO lignes_reservation
                        (reservation_id, depart_id, nombre_places, prix_unitaire_ariary)
                     VALUES (?, ?, ?, ?)',
                    [
                        $reservationId,
                        (int) $departId,
                        count($numbers),
                        (int) $departures[$departId]['prix_place_ariary'],
                    ]
                );
            }

            $this->db->runQuery(
                'DELETE FROM sieges_reservation WHERE reservation_id = ? AND depart_id = ?',
                [$reservationId, (int) $departId]
            );
            foreach ($numbers as $number) {
                $this->db->runQuery(
                    'INSERT INTO sieges_reservation (reservation_id, depart_id, numero_place)
                     VALUES (?, ?, ?)',
                    [$reservationId, (int) $departId, (int) $number]
                );
            }
            unset($existing[$departId]);
        }

        // Départs désélectionnés dans le formulaire.
        foreach ($existing as $lineId) {
            $this->db->runQuery('DELETE FROM lignes_reservation WHERE id = ?', [$lineId]);
        }
    }

    /**
     * @return array<int, array<int, int>>
     */
    private function reservationSeats(int $reservationId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT depart_id, numero_place
             FROM sieges_reservation
             WHERE reservation_id = ?
             ORDER BY depart_id, numero_place',
            [$reservationId]
        );
        $seats = [];
        foreach ($rows as $row) {
            $seats[(int) $row['depart_id']][] = (int) $row['numero_place'];
        }

        return $seats;
    }

    /**
     * Seats held by active reservations, excluding the reservation being edited.
     *
     * @return array<int, array<int, int>>
     */
    private function occupiedSeats(int $reservationId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT s.depart_id, s.numero_place
             FROM sieges_reservation s
             INNER JOIN reservations r ON r.id = s.reservation_id
             WHERE r.statut <> 'annulee' AND r.id <> ?
             ORDER BY s.depart_id, s.numero_place",
            [$reservationId]
        );
        $seats = [];
        foreach ($rows as $row) {
            $seats[(int) $row['depart_id']][] = (int) $row['numero_place'];
        }

        return $seats;
    }

    private function isSeatConflict(PDOException $exception): bool
    {
        $message = $exception->getMessage();

        return (string) $exception->getCode() === '23000'
            && (
                strpos($message, 'sieges_reservation') !== false
                || strpos($message, 'uq_sieges_depart_place') !== false
            );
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
     * @param array<int|string, array<int, int|string>> $seats
     */
    private function renderForm(
        ?Collection $reservation,
        array $errors,
        array $values,
        array $seats,
        ?int $preferredDepartureId = null
    ): void
    {
        $isManager = $this->auth->isManager();
        $reservationId = $reservation === null ? 0 : (int) $reservation['id'];
        $this->app->render('reservations/form', [
            'csrf_token' => $this->auth->csrfToken(),
            'reservation' => $reservation,
            'errors' => $errors,
            'values' => $values,
            'selected_seats' => $seats,
            'preferred_departure_id' => $preferredDepartureId,
            'occupied_seats' => $this->occupiedSeats($reservationId),
            'departures' => $this->bookableDepartures(
                $reservationId,
                $reservation === null ? $preferredDepartureId : null
            ),
            'clients' => $reservation === null && $isManager ? $this->db->fetchAll(
                'SELECT id, nom, telephone FROM clients WHERE deleted_at IS NULL ORDER BY nom'
            ) : [],
            'ask_client' => $reservation === null && $isManager,
            'ask_phone' => $reservation === null && !$isManager && $this->ownClient() === null,
        ]);
    }

    /**
     * @param mixed $value
     */
    private function preferredDepartureId($value): ?int
    {
        $id = is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        return is_int($id) ? $id : null;
    }

    private function renderShow(Collection $reservation, string $error = ''): void
    {
        $lines = $this->lines((int) $reservation['id']);
        $total = 0;
        foreach ($lines as $line) {
            $total += (int) $line['sous_total'];
        }

        $this->app->render('reservations/show', [
            'csrf_token' => $this->auth->csrfToken(),
            'reservation' => $reservation,
            'status_history' => $this->statusHistory((int) $reservation['id']),
            'lines' => $lines,
            'total' => $total,
            'labels' => self::STATUS_LABELS,
            'next_statuses' => $this->allowedStatuses($reservation),
            'editable' => $this->isEditable($reservation),
            'error' => $error,
            'flash_success' => $this->consumeFlash(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>|Collection>
     */
    private function statusHistory(int $reservationId): array
    {
        return $this->db->fetchAll(
            'SELECT h.old_status, h.new_status, h.changed_at, u.nom AS changed_by
             FROM reservation_status_history h
             LEFT JOIN utilisateurs u ON u.id = h.changed_by_id
             WHERE h.reservation_id = ?
             ORDER BY h.changed_at ASC, h.id ASC',
            [$reservationId]
        );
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
     * @return array{q: string, status: string, date_from: string, date_to: string, sort: string, direction: string}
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
     * @param array{q: string, status: string, date_from: string, date_to: string, sort: string, direction: string} $filters
     */
    private function paginationUrl(array $filters, int $page): string
    {
        $query = [
            'page' => $page,
            'sort' => $filters['sort'],
            'direction' => $filters['direction'],
        ];
        foreach (['q', 'status', 'date_from', 'date_to'] as $key) {
            if ($filters[$key] !== '') {
                $query[$key] = $filters[$key];
            }
        }

        return $this->config->baseUrl() . 'reservations?' . http_build_query($query);
    }
}
