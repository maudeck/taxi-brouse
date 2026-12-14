CREATE TABLE IF NOT EXISTS sieges_reservation (
    depart_id INTEGER NOT NULL,
    reservation_id INTEGER NOT NULL,
    numero_place INTEGER NOT NULL
        CHECK (typeof(numero_place) = 'integer' AND numero_place > 0),
    CONSTRAINT uq_sieges_depart_place UNIQUE (depart_id, numero_place),
    FOREIGN KEY (reservation_id, depart_id)
        REFERENCES lignes_reservation(reservation_id, depart_id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_sieges_reservation
    ON sieges_reservation(reservation_id, depart_id);

WITH RECURSIVE seat_numbers(numero_place) AS (
    SELECT 1
    UNION ALL
    SELECT numero_place + 1
    FROM seat_numbers
    WHERE numero_place < (SELECT COALESCE(MAX(nombre_places), 0) FROM lignes_reservation)
),
active_lines AS (
    SELECT l.reservation_id,
           l.depart_id,
           l.nombre_places,
           SUM(l.nombre_places) OVER (
               PARTITION BY l.depart_id
               ORDER BY l.reservation_id, l.id
               ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
           ) AS last_seat
    FROM lignes_reservation l
    INNER JOIN reservations r ON r.id = l.reservation_id
    WHERE r.statut IN ('en_attente', 'validee', 'effectuee')
)
INSERT OR IGNORE INTO sieges_reservation (reservation_id, depart_id, numero_place)
SELECT active_lines.reservation_id,
       active_lines.depart_id,
       active_lines.last_seat - active_lines.nombre_places + seat_numbers.numero_place
FROM active_lines
CROSS JOIN seat_numbers
WHERE seat_numbers.numero_place <= active_lines.nombre_places;
