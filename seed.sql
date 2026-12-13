-- Données fictives de démonstration : taxi-brousse / SQLite.
-- Exécuter schema.sql puis ce fichier, une seule fois sur des tables métier vides.
-- Aucun DELETE/REPLACE : ne remplace pas les données d'une base existante.
-- Comptes et mots de passe générés : .env.seed.local (local, ignoré par Git).
-- Seuls les hachages bcrypt sont stockés dans les comptes ci-dessous.
-- Un clone du dépôt ne contient pas les mots de passe : les réinitialiser
-- localement avec password_hash() pour utiliser les comptes sur une autre machine.
-- Dates relatives à l'import, en UTC, comme CURRENT_TIMESTAMP dans schema.sql.
PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

INSERT INTO utilisateurs (id, nom, email, mot_de_passe_hash, role) VALUES
    (1, 'Admin Démonstration', 'admin@example.test', '$2y$12$klEShC6WWv3THru3ladFQOQniG.q9GT4em69CNwRNFHPHlBpFYBSG', 'administrateur'),
    (2, 'Gestionnaire Démonstration', 'gestionnaire@example.test', '$2y$12$ZCgus1BDXSKyOsv5vCkL5uBmK9in3FMgGGWLAzC75F0pmyh1ke9KG', 'gestionnaire'),
    (3, 'Aina Rakoto', 'aina@example.test', '$2y$12$E8pGB2SFlG46YnLHAGkdyuP7s7L9G0u6v3egoqPMGoZ4r8/tGfdMq', 'utilisateur'),
    (4, 'Soa Rabe', 'soa@example.test', '$2y$12$bM6aDpFDRVvyNnlfApUWeuOI6nc./2ezhRFQyHmftoK3MjVG1zh1i', 'utilisateur');
INSERT INTO account_email_status (user_id, email_verified_at) VALUES
    (1, CURRENT_TIMESTAMP), (2, CURRENT_TIMESTAMP),
    (3, CURRENT_TIMESTAMP), (4, CURRENT_TIMESTAMP);

-- Comptes liés pour Aina et Soa ; les autres clients viennent du guichet.
-- Numéros fictifs réservés aux démonstrations de cette application.
INSERT INTO clients (id, utilisateur_id, nom, telephone, email) VALUES
    (1, 3, 'Aina Rakoto', '0340000001', 'aina@example.test'),
    (2, 4, 'Soa Rabe', '0340000002', 'soa@example.test'),
    (3, NULL, 'Hery Andry', '0340000003', NULL),
    (4, NULL, 'Fara Raso', '0340000004', NULL),
    (5, NULL, 'Tiana Ranaivo', '0340000005', NULL),
    (6, NULL, 'Miora Rava', '0340000006', NULL),
    (7, NULL, 'Lova Rala', '0340000007', NULL),
    (8, NULL, 'Noro Raso', '0340000008', NULL),
    (9, NULL, 'Hasina Rabe', '0340000009', NULL),
    (10, NULL, 'Toky Andry', '0340000010', NULL),
    (11, NULL, 'Vola Rala', '0340000011', NULL),
    (12, NULL, 'Client Archivé', '0340000012', NULL);
-- Les comptes et clients existaient avant les réservations historiques.
UPDATE utilisateurs SET created_at = datetime('now', '-30 days') WHERE id BETWEEN 1 AND 4;
UPDATE clients SET created_at = datetime('now', '-30 days') WHERE id BETWEEN 1 AND 12;
UPDATE clients SET deleted_at = datetime('now', '-1 day') WHERE id = 12;

INSERT INTO chauffeurs (id, nom, telephone, numero_permis) VALUES
    (1, 'Chauffeur Rado', '0320000001', 'DEMO-PERMIS-001'),
    (2, 'Chauffeur Solo', '0320000002', 'DEMO-PERMIS-002'),
    (3, 'Chauffeur Lita', '0320000003', 'DEMO-PERMIS-003');

INSERT INTO vehicules (id, immatriculation, modele, nombre_places) VALUES
    (1, 'DEMO-001', 'Mercedes Sprinter', 18),
    (2, 'DEMO-002', 'Toyota Hiace', 15),
    (3, 'DEMO-003', 'Mazda minibus', 20);

INSERT INTO trajets (id, ville_depart, ville_arrivee, duree_minutes) VALUES
    (1, 'Antananarivo', 'Antsirabe', 240),
    (2, 'Antsirabe', 'Antananarivo', 240),
    (3, 'Antananarivo', 'Toamasina', 480),
    (4, 'Antananarivo', 'Fianarantsoa', 600);

-- Aucun chevauchement pour un même chauffeur ou véhicule.
-- Le départ 3 n'offre que six places et sera complet ; le 6 reste vide.
INSERT INTO departs
    (id, trajet_id, vehicule_id, chauffeur_id, date_depart, date_arrivee_prevue,
     prix_place_ariary, capacite, statut) VALUES
    (1, 1, 1, 1, datetime('now', '+1 day', 'start of day', '+6 hours'), datetime('now', '+1 day', 'start of day', '+10 hours'), 30000, 18, 'programme'),
    (2, 2, 2, 2, datetime('now', '+2 days', 'start of day', '+6 hours'), datetime('now', '+2 days', 'start of day', '+10 hours'), 30000, 15, 'programme'),
    (3, 3, 3, 3, datetime('now', '+3 days', 'start of day', '+5 hours'), datetime('now', '+3 days', 'start of day', '+13 hours'), 60000, 6, 'programme'),
    (4, 1, 1, 1, datetime('now', '-2 days', 'start of day', '+6 hours'), datetime('now', '-2 days', 'start of day', '+10 hours'), 28000, 18, 'effectue'),
    (5, 2, 2, 2, datetime('now', '+4 days', 'start of day', '+6 hours'), datetime('now', '+4 days', 'start of day', '+10 hours'), 30000, 15, 'annule'),
    (6, 4, 3, 3, datetime('now', '+5 days', 'start of day', '+4 hours'), datetime('now', '+5 days', 'start of day', '+14 hours'), 50000, 20, 'programme');

-- Les utilisateurs créent leurs réservations ; le gestionnaire saisit au guichet.
-- Le prix est copié depuis le départ, sans recalcul lors des changements futurs.
INSERT INTO reservations (id, client_id, cree_par_id, statut, created_at) VALUES
    (1, 1, 3, 'en_attente', CURRENT_TIMESTAMP),
    (2, 2, 4, 'validee', CURRENT_TIMESTAMP),
    (3, 3, 2, 'validee', CURRENT_TIMESTAMP),
    (4, 4, 2, 'en_attente', CURRENT_TIMESTAMP),
    (5, 5, 2, 'validee', CURRENT_TIMESTAMP),
    (6, 1, 3, 'effectuee', datetime('now', '-3 days')),
    (7, 6, 2, 'effectuee', datetime('now', '-3 days')),
    (8, 2, 4, 'annulee', CURRENT_TIMESTAMP),
    (9, 7, 2, 'annulee', CURRENT_TIMESTAMP);

INSERT INTO lignes_reservation
    (reservation_id, depart_id, nombre_places, prix_unitaire_ariary) VALUES
    (1, 1, 2, 30000),
    (2, 1, 1, 30000),
    (3, 1, 3, 30000),
    (4, 2, 2, 30000),
    (5, 3, 6, 60000),
    (6, 4, 1, 28000),
    (7, 4, 2, 28000),
    (8, 5, 1, 30000),
    (9, 1, 1, 30000);

-- Attribution fixe des sièges aux réservations qui ne sont pas annulées.
INSERT INTO sieges_reservation (reservation_id, depart_id, numero_place) VALUES
    (1, 1, 1), (1, 1, 2),
    (2, 1, 3),
    (3, 1, 4), (3, 1, 5), (3, 1, 6),
    (4, 2, 1), (4, 2, 2),
    (5, 3, 1), (5, 3, 2), (5, 3, 3), (5, 3, 4), (5, 3, 5), (5, 3, 6),
    (6, 4, 1),
    (7, 4, 2), (7, 4, 3);

-- Résultats attendus après import :
-- 4 comptes, 12 clients (11 actifs), 3 chauffeurs, 3 véhicules,
-- 4 trajets, 6 départs, 9 réservations et 9 lignes.
-- Places libres par départ (hors réservations annulées) :
-- départ 1 = 12 ; 2 = 13 ; 3 = 0 ; 4 = 15 ; 5 = 15 ; 6 = 20.
-- Montant des voyages effectués = 84 000 Ar (ce n'est pas un suivi des paiements).
COMMIT;
