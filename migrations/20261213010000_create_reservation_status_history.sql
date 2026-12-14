-- SQLite : historique des changements de statut à partir de son activation.
-- Ne pas inventer de transitions pour les réservations existantes.
CREATE TABLE IF NOT EXISTS historique_statuts_reservation (
    id INTEGER PRIMARY KEY,
    reservation_id INTEGER NOT NULL,
    ancien_statut TEXT NOT NULL CHECK (ancien_statut IN ('en_attente', 'validee', 'effectuee', 'annulee')),
    nouveau_statut TEXT NOT NULL CHECK (nouveau_statut IN ('en_attente', 'validee', 'effectuee', 'annulee')),
    utilisateur_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK ((ancien_statut = 'en_attente' AND nouveau_statut IN ('validee', 'annulee'))
        OR (ancien_statut = 'validee' AND nouveau_statut IN ('effectuee', 'annulee'))),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_historique_reservation_date ON historique_statuts_reservation(reservation_id, created_at, id);
CREATE INDEX IF NOT EXISTS idx_historique_statut_utilisateur ON historique_statuts_reservation(utilisateur_id);
