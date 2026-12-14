# Todo côté admin

Même ordre que les fichiers Flightphp-Avancement : on avance de haut en bas.
« Admin » = gestionnaire et administrateur.

Répartition confirmée le 2026-12-13 : ce côté prend en charge l'admin, le binôme prend en charge le client. Avancer par petits lots relus et vérifiés ; l'utilisateur crée lui-même chaque commit. Les validations communes restent à faire à deux.

## Avancement-1

### Étape 7 : Authentification et rôles

- [x] Liste des comptes (administrateur seulement)
- [x] Changer le rôle d'un compte
- [x] Désactiver un compte

## Avancement-2

### Étape 1 : Trajets et départs

- [x] Départs
- [x] Trajets : liste, création, modification, archivage
- [x] Véhicules : liste, création, modification, archivage
- [x] Chauffeurs : liste, création, modification, archivage

### Étapes 2 à 6 : terminées

- [x] Réservations, filtres, formulaires, suppression, tableau de bord

### Étape 7 : Profil → binôme (client)

### Étape 8 : Navigation et retours (écrans admin)

- [x] Fil d'Ariane sur les détails et les formulaires
- [x] Retour arrière et rafraîchissement testés
- [x] Message de succès ou d'erreur après chaque action
- [x] État « liste vide » avec consigne
- [x] Aucune erreur technique affichée

### Étape 9 : Design (écrans admin)

- [x] Boutons, tableaux et formulaires homogènes
- [x] Affichage correct sur téléphone
- [x] Charte admin rédigée : [Charte-admin.md](Charte-admin.md) (2026-12-13)
- [x] Contraste mesuré : 4,66:1 minimum sur 20 associations de texte (2026-12-13, [détail](Controles-design-admin.md))
- [ ] À deux : valider la charte et réaliser le test par une personne extérieure ([protocole et résultats à remplir](Controles-design-admin.md))

### Étape 10 : Jalon niveau 2

- [x] README : installation, rôles, comptes de démonstration et limites documentés (2026-12-13)
- [x] Base vierge, réexécution, remise à zéro et migration vérifiées sur copies temporaires (2026-12-13)
- [x] Parcours HTTP admin vérifié sur copie : droits, réservation, archivage/restauration et tableau de bord ([résultats](Jalon-admin-niveau2.md), 2026-12-13)
- [ ] À deux : relecture du README, intégration du profil client et démonstration du niveau 2

## Avancement-3-1

### Étapes 1 et 2 : Mot de passe oublié, e-mail → binôme (client)

### Étape 3 : Journal des actions

- [x] Table du journal : `journal_actions`, schéma et migration SQLite (2026-12-13)
- [x] Connexions échouées enregistrées anonymement, sans secrets (2026-12-13)
- [x] Suppressions logiques : clients, départs, trajets, véhicules, chauffeurs et désactivation des comptes journalisés dans la même transaction (2026-12-13)
- [x] Suppressions définitives depuis la corbeille enregistrées dans la même transaction (2026-12-13)
- [x] Changements effectifs de rôle journalisés dans la même transaction (2026-12-13)
- [x] Écran `/admin/journal`, administrateur seulement : contrôles Twig/HTTP réussis (2026-12-13)
- [x] Pagination serveur (20 lignes) et filtres par action, utilisateur et dates UTC conservés dans l'adresse (2026-12-13)
- [x] Aucun mot de passe ni jeton dans le journal : vérifié pour les cinq actions actuelles, restauration comprise (2026-12-13)
- [x] Tableau des actions journalisées rempli dans Avancement-3-1, complété par la restauration de la partie 3-2 (2026-12-13)

Contrôle visuel du journal effectué dans Chrome sur ordinateur/téléphone le 2026-12-14 ; relecture commune encore attendue.

### Étape 4 : Historique des statuts

- [x] Table d'historique et migration SQLite sans reconstitution des anciens changements (2026-12-13)
- [x] Statut et historique enregistrés dans la même transaction, auteur de session (2026-12-13)
- [x] Affichage chronologique dans le détail d'une réservation, contrôles Twig/HTTP (2026-12-13)
- [x] Transitions contrôlées dans la transaction et tableau rempli dans Avancement-3-1 (2026-12-13)

Tableau d’historique contrôlé visuellement dans Chrome le 2026-12-14 ; relecture du binôme encore à faire. Sur une base existante, appliquer la migration avec `php runway migrate`.

### Étape 5 : Tests de sécurité

- [x] Journal refusé (403) à un utilisateur ou gestionnaire ; visiteur redirigé vers la connexion (tests unitaires/HTTP, 2026-12-13)
- [x] Validation/passage à « effectuée » refusés à l'utilisateur ; annulation limitée à sa réservation en attente (tests unitaires/HTTP, 2026-12-13)

### Étape 6 : Jalon partie 1

- [ ] À deux : README, base à jour, démonstration

## Avancement-3-2

### Étape 1 : Corbeille

- [x] Écran, restauration et suppression définitive
- [x] Restaurations et réactivations des six types écrites dans le journal, dans la même transaction ; contrôles PHPUnit/HTTP et filtre du journal vérifiés (2026-12-13)
- [x] Suppressions définitives écrites dans le journal (acquis via Avancement-3-1, 2026-12-13)
- [x] Règle validée côté admin : conservation sans limite, suppression manuelle par l'administrateur seulement ; aucun vidage automatique (2026-12-13)

### Étape 2 : Alertes du tableau de bord

- [x] Départs programmés à venir remplis à au moins 80 %, complets inclus ; réservations annulées exclues du remplissage (2026-12-13)
- [x] Réservations encore en attente après l'heure prévue d'au moins un départ non annulé ; une réservation comptée une seule fois (2026-12-13)
- [x] Texte et icône, liens vers les listes filtrées ; critères SQL partagés, pagination et contrôles PHPUnit/HTTP/Twig vérifiés (2026-12-13)

Règles acceptées par l'utilisateur côté admin. Alertes contrôlées visuellement dans Chrome le 2026-12-14 ; relecture du binôme encore à faire, aucun jalon commun déclaré validé.

### Étapes 3 et 4 : Langue, perte de connexion → binôme (client)

### Étape 5 : Contrôle final

- [x] Droits des pages admin et routes POST existantes vérifiés : visiteur vers connexion, utilisateur refusé, administration réservée ; PHPUnit et Chrome/HTTP sur copie (2026-12-14)

### Étape 6 : Jalon final

- [ ] À deux : README, base à jour, démonstration

### Refonte et contrôle du 2026-12-14

- [x] Interface admin harmonisée avec le design client Soavadia : logo, palette crème/noir/orange, cartes, boutons et navigation de gestion.
- [x] Chrome : 28 pages en deux tailles, menu mobile, page active, tableaux défilants et parcours erreur/correction vérifiés.
- [x] Relecture des cases des quatre fichiers Flightphp : [bilan détaillé](Audit-Flightphp-admin-2026-12-14.md).
- [ ] À deux : relecture finale et test extérieur ; ces validations ne sont pas remplacées par les tests automatisés.
