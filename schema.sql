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

-- Une ligne = un départ et un nombre de places.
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

-- Index des relations et de la recherche des places réservées.
CREATE INDEX IF NOT EXISTS idx_departs_trajet_date ON departs(trajet_id, date_depart);
CREATE INDEX IF NOT EXISTS idx_departs_vehicule_date ON departs(vehicule_id, date_depart);
CREATE INDEX IF NOT EXISTS idx_departs_chauffeur_date ON departs(chauffeur_id, date_depart);
CREATE INDEX IF NOT EXISTS idx_reservations_client ON reservations(client_id);
CREATE INDEX IF NOT EXISTS idx_lignes_depart ON lignes_reservation(depart_id);
CREATE INDEX IF NOT EXISTS idx_reservations_createur ON reservations(cree_par_id);

-- Règles métier à implémenter en PHP (non garanties par ces tables) :
-- * Valider les dates, e-mails et téléphones ; normaliser les textes.
-- * Stocker password_hash(), jamais un mot de passe en clair.
-- * Vérifier les droits et la propriété des réservations sur chaque route.
-- * Exclure deleted_at IS NOT NULL des listes et des nouvelles affectations.
-- * Vérifier capacite <= vehicules.nombre_places et la disponibilité du
--   chauffeur et du véhicule sur l'intervalle départ-arrivée.
-- * Places libres = capacite - SUM(nombre_places) pour les réservations
--   en_attente, validee ou effectuee. Vérifier et écrire dans une même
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
