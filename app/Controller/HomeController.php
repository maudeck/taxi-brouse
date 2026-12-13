<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

/**
 * Welcome page controller — canonical controller example for the skeleton.
 *
 * No Flight:: facade. No $_ENV. Inject what you need.
 */
class HomeController
{
    /** @var Engine */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /** @var SimplePdo */
    private $db;

    /** @var Auth */
    private $auth;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        SimplePdo $db,
        Auth $auth
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->db = $db;
        $this->auth = $auth;
    }

    public function index(): void
    {
        $user = $this->auth->user();
        $reservations = $user !== null && $user['role'] === Auth::UTILISATEUR
            ? $this->recentReservations($user['id'])
            : [];

        $this->app->render('welcome', [
            'message' => 'You are gonna do great things!',
            'env' => $this->config->env(),
            'debug' => $this->config->isDebug(),
            'my_reservations' => $reservations,
            'reservation_status_labels' => [
                'en_attente' => 'En attente',
                'validee' => 'Validée',
                'effectuee' => 'Effectuée',
                'annulee' => 'Annulée',
            ],
            'flash_success' => $this->consumeFlash('auth_flash_success'),
            'flash_error' => $this->consumeFlash('auth_flash_error'),
        ]);
    }

    /**
     * The customer homepage shows the five most recently created reservations.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentReservations(int $userId): array
    {
        $reservations = $this->db->fetchAll(
            'SELECT r.id, r.statut, r.created_at
             FROM reservations r
             INNER JOIN clients c ON c.id = r.client_id
             WHERE c.utilisateur_id = ?
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT 5',
            [$userId]
        );
        if ($reservations === []) {
            return [];
        }

        $reservationIds = [];
        $result = [];
        foreach ($reservations as $reservation) {
            $id = (int) $reservation['id'];
            $reservationIds[] = $id;
            $result[$id] = [
                'id' => $id,
                'statut' => (string) $reservation['statut'],
                'created_at' => (string) $reservation['created_at'],
                'total_ariary' => 0,
                'lines' => [],
            ];
        }

        $lines = $this->db->fetchAll(
            'SELECT l.reservation_id, l.depart_id, l.nombre_places,
                    l.prix_unitaire_ariary,
                    l.nombre_places * l.prix_unitaire_ariary AS sous_total,
                    d.date_depart, t.ville_depart, t.ville_arrivee
             FROM lignes_reservation l
             INNER JOIN departs d ON d.id = l.depart_id
             INNER JOIN trajets t ON t.id = d.trajet_id
             WHERE l.reservation_id IN (?)
             ORDER BY l.reservation_id, d.date_depart',
            [$reservationIds]
        );
        foreach ($lines as $line) {
            $reservationId = (int) $line['reservation_id'];
            $subtotal = (int) $line['sous_total'];
            $result[$reservationId]['total_ariary'] += $subtotal;
            $result[$reservationId]['lines'][] = [
                'depart_id' => (int) $line['depart_id'],
                'route' => (string) $line['ville_depart'] . ' → ' . (string) $line['ville_arrivee'],
                'date_depart' => (string) $line['date_depart'],
                'nombre_places' => (int) $line['nombre_places'],
                'sieges' => [],
                'sous_total' => $subtotal,
            ];
        }

        if ($lines !== []) {
            $seats = $this->db->fetchAll(
                'SELECT reservation_id, depart_id, numero_place
                 FROM sieges_reservation
                 WHERE reservation_id IN (?)
                 ORDER BY reservation_id, depart_id, numero_place',
                [$reservationIds]
            );
            $seatMap = [];
            foreach ($seats as $seat) {
                $key = (int) $seat['reservation_id'] . ':' . (int) $seat['depart_id'];
                $seatMap[$key][] = (int) $seat['numero_place'];
            }

            foreach ($result as &$reservation) {
                foreach ($reservation['lines'] as &$line) {
                    $key = (int) $reservation['id'] . ':' . (int) $line['depart_id'];
                    $line['sieges'] = $seatMap[$key] ?? [];
                }
                unset($line);
            }
            unset($reservation);
        }

        return array_values($result);
    }

    private function consumeFlash(string $key): string
    {
        $message = $this->session->get($key);
        $this->session->set($key, '');

        return is_string($message) ? $message : '';
    }
}
