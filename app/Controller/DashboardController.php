<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\TransportAlerts;
use DateTimeImmutable;
use DateTimeZone;
use flight\database\SimplePdo;
use flight\Engine;

/**
 * Tableau de bord du gestionnaire. Chaque chiffre suit la même règle que la
 * liste vers laquelle il renvoie, pour que les totaux soient identiques.
 */
class DashboardController
{
    private const DEFAULT_DAYS = 30;
    private const MAX_DAYS = 366;

    // Zone de tracé du graphique, en unités SVG
    private const LEFT = 90;
    private const RIGHT = 700;
    private const TOP = 15;
    private const BOTTOM = 200;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Config */
    private $config;

    public function __construct(Engine $app, SimplePdo $db, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->config = $config;
    }

    public function index(): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        [$from, $to, $error] = $this->period($today);
        $days = $this->dailyAmounts($from, $to);
        $todayText = $today->format('Y-m-d');
        $base = $this->config->baseUrl();

        $this->app->render('dashboard/index', [
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'period_error' => $error,
            'departures_today' => $this->departuresToday($today),
            'reservations_today' => $this->count(
                'SELECT COUNT(*) AS total FROM reservations WHERE created_at >= ? AND created_at < ?',
                [$todayText . ' 00:00:00', $this->dayAfter($today)]
            ),
            'pending' => $this->count(
                "SELECT COUNT(*) AS total FROM reservations WHERE statut = 'en_attente'",
                []
            ),
            'amount' => array_sum($days),
            'days' => array_filter($days),
            'chart' => $this->chart($days),
            'departures_url' => $base . 'departs?' . http_build_query([
                'date_from' => $todayText,
                'date_to' => $todayText,
            ]),
            'reservations_url' => $base . 'reservations?' . http_build_query([
                'date_from' => $todayText,
                'date_to' => $todayText,
            ]),
            'pending_url' => $base . 'reservations?status=en_attente',
            'nearly_full' => $this->count(
                'SELECT COUNT(*) AS total FROM (SELECT d.id'
                    . TransportAlerts::UPCOMING_DEPARTURES_FROM
                    . ' GROUP BY d.id' . TransportAlerts::NEARLY_FULL_HAVING . ') AS nearly_full_departures',
                []
            ),
            'nearly_full_percent' => TransportAlerts::NEARLY_FULL_PERCENT,
            'nearly_full_url' => $base . 'departs?availability=nearly_full',
            'late_pending' => $this->count(
                'SELECT COUNT(*) AS total FROM reservations r WHERE ' . TransportAlerts::LATE_PENDING_CONDITION,
                []
            ),
            'late_pending_url' => $base . 'reservations?attention=late_pending',
            'amount_url' => $base . 'reservations?' . http_build_query([
                'status' => 'effectuee',
                'date_from' => $from->format('Y-m-d'),
                'date_to' => $to->format('Y-m-d'),
            ]),
        ]);
    }

    /**
     * Période demandée, ou les 30 derniers jours si elle est absente ou invalide.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: string}
     */
    private function period(DateTimeImmutable $today): array
    {
        $query = $this->app->request()->query;
        $defaultFrom = $today->modify('-' . (self::DEFAULT_DAYS - 1) . ' days');
        if (($query['date_from'] ?? '') === '' && ($query['date_to'] ?? '') === '') {
            return [$defaultFrom, $today, ''];
        }

        $from = $this->parseDate($query['date_from']);
        $to = $this->parseDate($query['date_to']);
        $error = '';
        if ($from === null || $to === null) {
            $error = 'Choisissez une date de début et une date de fin valides.';
        } elseif ($from > $to) {
            $error = 'La date de début doit être avant la date de fin.';
        } elseif ((int) $from->diff($to)->days >= self::MAX_DAYS) {
            $error = 'La période ne peut pas dépasser ' . self::MAX_DAYS . ' jours.';
        }
        if ($error !== '' || $from === null || $to === null) {
            return [$defaultFrom, $today, $error . ' Les 30 derniers jours sont affichés.'];
        }

        return [$from, $to, ''];
    }

    /**
     * @param mixed $value
     */
    private function parseDate($value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        // Le format relu doit être identique : refuse 2026-02-31.
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** Même règle que la liste des départs : programmés et pas encore partis. */
    private function departuresToday(DateTimeImmutable $today): int
    {
        return $this->count(
            "SELECT COUNT(*) AS total FROM departs d
             INNER JOIN trajets t ON t.id = d.trajet_id AND t.deleted_at IS NULL
             WHERE d.deleted_at IS NULL AND d.statut = 'programme'
               AND d.date_depart >= CURRENT_TIMESTAMP AND d.date_depart < ?",
            [$this->dayAfter($today)]
        );
    }

    /**
     * Montant des réservations effectuées, par date de réservation.
     *
     * @return array<string, int> Un montant par jour de la période, 0 compris
     */
    private function dailyAmounts(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = 0;
        }

        $rows = $this->db->fetchAll(
            "SELECT date(r.created_at) AS jour,
                    SUM(l.nombre_places * l.prix_unitaire_ariary) AS montant
             FROM reservations r
             INNER JOIN lignes_reservation l ON l.reservation_id = r.id
             WHERE r.statut = 'effectuee' AND r.created_at >= ? AND r.created_at < ?
             GROUP BY date(r.created_at)
             ORDER BY jour",
            [$from->format('Y-m-d') . ' 00:00:00', $this->dayAfter($to)]
        );
        foreach ($rows as $row) {
            $days[(string) $row['jour']] = (int) $row['montant'];
        }

        return $days;
    }

    /** Borne de fin exclue : le lendemain à minuit. */
    private function dayAfter(DateTimeImmutable $day): string
    {
        return $day->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }

    /**
     * @param array<int, string> $params
     */
    private function count(string $sql, array $params): int
    {
        $row = $this->db->fetchRow($sql, $params);

        return $row === null ? 0 : (int) $row['total'];
    }

    /**
     * Coordonnées de la courbe, dessinée en SVG sans bibliothèque.
     *
     * @param array<string, int> $days
     * @return array{points: array<int, array{x: float, y: float, date: string, amount: int}>, ticks: array<int, array{y: float, value: float}>}
     */
    private function chart(array $days): array
    {
        $max = $this->roundUp($days === [] ? 0 : max($days));
        $height = self::BOTTOM - self::TOP;
        $last = count($days) - 1;

        $points = [];
        $index = 0;
        foreach ($days as $date => $amount) {
            $points[] = [
                // Un seul jour : le point est au milieu.
                'x' => round(self::LEFT + (self::RIGHT - self::LEFT) * ($last > 0 ? $index / $last : 0.5), 1),
                'y' => round(self::BOTTOM - $height * $amount / $max, 1),
                'date' => $date,
                'amount' => $amount,
            ];
            $index++;
        }

        return [
            'points' => $points,
            'ticks' => [
                ['y' => self::TOP, 'value' => $max],
                ['y' => self::TOP + $height / 2, 'value' => $max / 2],
                ['y' => self::BOTTOM, 'value' => 0],
            ],
        ];
    }

    /** Haut de l'échelle : 1, 2 ou 5 suivi de zéros. */
    private function roundUp(int $value): float
    {
        $power = 10 ** (strlen((string) max(1, $value)) - 1);
        foreach ([1, 2, 5] as $step) {
            if ($value <= $step * $power) {
                return (float) ($step * $power);
            }
        }

        return (float) (10 * $power);
    }
}
