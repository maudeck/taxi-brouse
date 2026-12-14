-- SQLite : journal des actions sensibles, sans contenu de formulaire ni secret.
-- Initialiser les tables métier (schema.sql) avant de lancer les migrations.
CREATE TABLE IF NOT EXISTS journal_actions (
    id INTEGER PRIMARY KEY,
    action TEXT NOT NULL CHECK (length(trim(action)) BETWEEN 1 AND 100),
    utilisateur_id INTEGER,
    entite_type TEXT CHECK (entite_type IN (
        'utilisateur', 'client', 'trajet', 'depart', 'vehicule', 'chauffeur', 'reservation'
    )),
    entite_id INTEGER CHECK (entite_id IS NULL OR (typeof(entite_id) = 'integer' AND entite_id > 0)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK ((entite_type IS NULL AND entite_id IS NULL)
        OR (entite_type IS NOT NULL AND entite_id IS NOT NULL)),
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_journal_date ON journal_actions(created_at, id);
CREATE INDEX IF NOT EXISTS idx_journal_action_date ON journal_actions(action, created_at, id);
CREATE INDEX IF NOT EXISTS idx_journal_utilisateur_date ON journal_actions(utilisateur_id, created_at, id);
