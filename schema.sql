-- Modèle métier taxi-brousse pour SQLite.
-- Montants en ariary entiers ; dates TEXT au format YYYY-MM-DD HH:MM:SS.
-- CURRENT_TIMESTAMP utilise UTC : normaliser aussi les dates saisies en UTC.
-- Activer foreign_keys sur CHAQUE connexion PDO, pas seulement à l'import.
-- Ce script ajoute les tables métier sans effacer les données existantes.
PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id INTEGER PRIMARY KEY,
    nom TEXT NOT NULL CHECK (length(trim(nom)) > 0),
    email TEXT COLLATE NOCASE NOT NULL UNIQUE CHECK (length(trim(email)) > 0),
    mot_de_passe_hash TEXT NOT NULL CHECK (length(trim(mot_de_passe_hash)) > 0),
    role TEXT NOT NULL DEFAULT 'utilisateur'
        CHECK (role IN ('utilisateur', 'gestionnaire', 'administrateur')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS account_email_status (
    user_id INTEGER PRIMARY KEY,
    email_verified_at TEXT DEFAULT NULL,
    pending_email TEXT DEFAULT NULL,
    FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id INTEGER PRIMARY KEY,
    email_hash TEXT NOT NULL,
    requested_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS email_verification_requests (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL,
    requested_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS email_verification_tokens (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL,
    email TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS audit_log (
    id INTEGER PRIMARY KEY,
    actor_id INTEGER DEFAULT NULL,
    action TEXT NOT NULL,
    target_type TEXT NOT NULL,
    target_id INTEGER DEFAULT NULL,
    details TEXT NOT NULL DEFAULT '{}',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
);

-- Un client peut exister sans compte (réservation au guichet).
-- UNIQUE autorise plusieurs NULL, mais un seul client par compte renseigné.
CREATE TABLE IF NOT EXISTS clients (
    id INTEGER PRIMARY KEY,
    utilisateur_id INTEGER UNIQUE,
    nom TEXT NOT NULL CHECK (length(trim(nom)) > 0),
    telephone TEXT NOT NULL CHECK (length(trim(telephone)) > 0),
    email TEXT CHECK (email IS NULL OR length(trim(email)) > 0),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT DEFAULT NULL,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS chauffeurs (
    id INTEGER PRIMARY KEY,
    nom TEXT NOT NULL CHECK (length(trim(nom)) > 0),
    telephone TEXT NOT NULL CHECK (length(trim(telephone)) > 0),
    numero_permis TEXT NOT NULL UNIQUE CHECK (length(trim(numero_permis)) > 0),
    deleted_at TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS vehicules (
    id INTEGER PRIMARY KEY,
    immatriculation TEXT COLLATE NOCASE NOT NULL UNIQUE
        CHECK (length(trim(immatriculation)) > 0),
    modele TEXT NOT NULL CHECK (length(trim(modele)) > 0),
    nombre_places INTEGER NOT NULL
        CHECK (typeof(nombre_places) = 'integer' AND nombre_places > 0),
    deleted_at TEXT DEFAULT NULL
);

-- Une liaison par paire de villes et par sens ; normaliser les noms en PHP.
CREATE TABLE IF NOT EXISTS trajets (
    id INTEGER PRIMARY KEY,
    ville_depart TEXT COLLATE NOCASE NOT NULL CHECK (length(trim(ville_depart)) > 0),
    ville_arrivee TEXT COLLATE NOCASE NOT NULL CHECK (length(trim(ville_arrivee)) > 0),
    duree_minutes INTEGER NOT NULL
        CHECK (typeof(duree_minutes) = 'integer' AND duree_minutes > 0),
    deleted_at TEXT DEFAULT NULL,
    CHECK (ville_depart <> ville_arrivee),
    UNIQUE (ville_depart, ville_arrivee)
);

CREATE TABLE IF NOT EXISTS departs (
    id INTEGER PRIMARY KEY,
    trajet_id INTEGER NOT NULL,
    vehicule_id INTEGER NOT NULL,
    chauffeur_id INTEGER NOT NULL,
    date_depart TEXT NOT NULL CHECK (length(trim(date_depart)) > 0),
    date_arrivee_prevue TEXT NOT NULL CHECK (length(trim(date_arrivee_prevue)) > 0),
    prix_place_ariary INTEGER NOT NULL
        CHECK (typeof(prix_place_ariary) = 'integer' AND prix_place_ariary >= 0),
    capacite INTEGER NOT NULL
        CHECK (typeof(capacite) = 'integer' AND capacite > 0),
    statut TEXT NOT NULL DEFAULT 'programme'
        CHECK (statut IN ('programme', 'effectue', 'annule')),
    deleted_at TEXT DEFAULT NULL,
    CHECK (date_arrivee_prevue > date_depart),
    FOREIGN KEY (trajet_id) REFERENCES trajets(id) ON DELETE RESTRICT,
    FOREIGN KEY (vehicule_id) REFERENCES vehicules(id) ON DELETE RESTRICT,
    FOREIGN KEY (chauffeur_id) REFERENCES chauffeurs(id) ON DELETE RESTRICT
);

-- Une réservation (commande) regroupe une ou plusieurs lignes.
-- Annulation par statut : la réservation reste dans l'historique.
CREATE TABLE IF NOT EXISTS reservations (
    id INTEGER PRIMARY KEY,
    client_id INTEGER NOT NULL,
    cree_par_id INTEGER NOT NULL,
    statut TEXT NOT NULL DEFAULT 'en_attente'
        CHECK (statut IN ('en_attente', 'validee', 'effectuee', 'annulee')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT,
    FOREIGN KEY (cree_par_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS reservation_status_history (
    id INTEGER PRIMARY KEY,
    reservation_id INTEGER NOT NULL,
    old_status TEXT NOT NULL,
    new_status TEXT NOT NULL,
    changed_by_id INTEGER DEFAULT NULL,
    changed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
);

-- Une ligne = un départ, un nombre de places et le tarif copié à la réservation.
-- Copier le tarif du départ dans prix_unitaire_ariary à l'ajout de la ligne.
-- Total de la réservation calculé : SUM(nombre_places * prix_unitaire_ariary).
CREATE TABLE IF NOT EXISTS lignes_reservation (
    id INTEGER PRIMARY KEY,
    reservation_id INTEGER NOT NULL,
    depart_id INTEGER NOT NULL,
    nombre_places INTEGER NOT NULL
        CHECK (typeof(nombre_places) = 'integer' AND nombre_places > 0),
    prix_unitaire_ariary INTEGER NOT NULL
        CHECK (typeof(prix_unitaire_ariary) = 'integer' AND prix_unitaire_ariary >= 0),
    UNIQUE (reservation_id, depart_id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT,
    FOREIGN KEY (depart_id) REFERENCES departs(id) ON DELETE RESTRICT
);

-- Historique des transitions réelles, conservé avec la réservation et son auteur.
-- Aucun événement rétroactif n'est créé pour les données importées.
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

-- Journal technique : acteur facultatif pour les tentatives anonymes.
-- La cible n'a pas de FK : sa suppression ne doit pas effacer l'événement.
-- L'acteur reste archivable, mais sa suppression physique est bloquée.
-- Aucun champ libre pour les formulaires, mots de passe, cookies ou jetons.
-- Écriture via AuditLogger ; lecture via /admin/journal (administrateur).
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

-- Un siège ne peut être attribué qu'à une réservation active pour un départ.
-- Les sièges sont supprimés de cette table lors de l'annulation.
CREATE TABLE IF NOT EXISTS sieges_reservation (
    depart_id INTEGER NOT NULL,
    reservation_id INTEGER NOT NULL,
    numero_place INTEGER NOT NULL
        CHECK (typeof(numero_place) = 'integer' AND numero_place > 0),
    CONSTRAINT uq_sieges_depart_place UNIQUE (depart_id, numero_place),
    FOREIGN KEY (reservation_id, depart_id)
        REFERENCES lignes_reservation(reservation_id, depart_id) ON DELETE CASCADE
);

-- Index des relations et de la recherche des places réservées.
CREATE INDEX IF NOT EXISTS idx_departs_trajet_date ON departs(trajet_id, date_depart);
CREATE INDEX IF NOT EXISTS idx_departs_vehicule_date ON departs(vehicule_id, date_depart);
CREATE INDEX IF NOT EXISTS idx_departs_chauffeur_date ON departs(chauffeur_id, date_depart);
CREATE INDEX IF NOT EXISTS idx_reservations_client ON reservations(client_id);
CREATE INDEX IF NOT EXISTS idx_lignes_depart ON lignes_reservation(depart_id);
CREATE INDEX IF NOT EXISTS idx_sieges_reservation ON sieges_reservation(reservation_id, depart_id);
CREATE INDEX IF NOT EXISTS idx_reservations_createur ON reservations(cree_par_id);
CREATE INDEX IF NOT EXISTS idx_password_reset_requests_email_time
    ON password_reset_requests(email_hash, requested_at);
CREATE INDEX IF NOT EXISTS idx_password_reset_tokens_user ON password_reset_tokens(user_id);
CREATE INDEX IF NOT EXISTS idx_email_verification_requests_user_time
    ON email_verification_requests(user_id, requested_at);
CREATE INDEX IF NOT EXISTS idx_email_verification_tokens_user ON email_verification_tokens(user_id);
CREATE INDEX IF NOT EXISTS idx_audit_log_action_time ON audit_log(action, created_at);
CREATE INDEX IF NOT EXISTS idx_audit_log_actor_time ON audit_log(actor_id, created_at);
CREATE INDEX IF NOT EXISTS idx_reservation_status_history_reservation_time
    ON reservation_status_history(reservation_id, changed_at);

CREATE TRIGGER IF NOT EXISTS trg_audit_user_role_change AFTER UPDATE OF role ON utilisateurs
WHEN OLD.role <> NEW.role BEGIN INSERT INTO audit_log (actor_id, action, target_type, target_id, details) VALUES
(NULL, 'user_role_changed', 'user', NEW.id, '{"old_role":"' || OLD.role || '","new_role":"' || NEW.role || '"}'); END;

-- Règles métier à implémenter en PHP (non garanties par ces tables) :
-- * Valider les dates, e-mails et téléphones ; normaliser les textes.
-- * Stocker password_hash(), jamais un mot de passe en clair.
-- * Vérifier les droits et la propriété des réservations sur chaque route.
-- * Exclure deleted_at IS NOT NULL des listes et des nouvelles affectations.
-- * Vérifier capacite <= vehicules.nombre_places et la disponibilité du
--   chauffeur et du véhicule sur l'intervalle départ-arrivée.
-- * Places libres = capacité - sièges attribués aux réservations actives
--   (en_attente, validee ou effectuee). Vérifier et écrire dans une même
--   transaction BEGIN IMMEDIATE, y compris après modification/réactivation.
-- * Refuser les départs passés/annulés et les clients supprimés à la réservation.
-- * Refuser une réduction de capacité sous le nombre de places réservées.
-- * Annuler les réservations actives avec le départ dans la même transaction.
-- * Refuser la suppression logique d'un départ avec réservations actives.
-- * Un utilisateur ne modifie/annule sa réservation qu'en statut en_attente.
-- * Le modèle ne suit pas les paiements : les montants des voyages effectués
--   ne prouvent pas un encaissement.
-- Les identifiants restent immuables et les valeurs uniques restent réservées
-- après suppression logique. Restaurer ces lignes au lieu de les dupliquer.

COMMIT;
