<?php

declare(strict_types=1);

namespace App\Utils;

/** Critères SQL partagés par le tableau de bord et les listes filtrées. */
final class TransportAlerts
{
    public const NEARLY_FULL_PERCENT = 80;

    public const RESERVED_SEATS = "COALESCE(SUM(CASE
        WHEN r.statut IN ('en_attente', 'validee', 'effectuee')
        THEN l.nombre_places ELSE 0 END), 0)";

    public const UPCOMING_DEPARTURES_FROM = " FROM departs d
        INNER JOIN trajets t ON t.id = d.trajet_id AND t.deleted_at IS NULL
        LEFT JOIN lignes_reservation l ON l.depart_id = d.id
        LEFT JOIN reservations r ON r.id = l.reservation_id
        WHERE d.deleted_at IS NULL AND d.statut = 'programme'
          AND d.date_depart >= CURRENT_TIMESTAMP";

    // Comparaison entière, sans arrondir le taux de remplissage ; complets inclus.
    public const NEARLY_FULL_HAVING = ' HAVING 100 * ' . self::RESERVED_SEATS
        . ' >= ' . self::NEARLY_FULL_PERCENT . ' * d.capacite';

    // Les départs historiques archivés restent concernés ; les annulés sont exclus.
    // EXISTS compte une réservation une seule fois, même avec plusieurs lignes en retard.
    public const LATE_PENDING_CONDITION = "r.statut = 'en_attente' AND EXISTS (
        SELECT 1 FROM lignes_reservation late_line
        INNER JOIN departs late_departure ON late_departure.id = late_line.depart_id
        WHERE late_line.reservation_id = r.id
          AND late_departure.date_depart < CURRENT_TIMESTAMP
          AND late_departure.statut <> 'annule'
    )";
}
