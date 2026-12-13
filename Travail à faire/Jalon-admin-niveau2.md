# Préparation du jalon niveau 2 — admin

Contrôles techniques exécutés par Codex le 2026-12-13, après le commit `d397c5c`. Ce document couvre la partie admin. Le jalon commun reste ouvert : le profil côté client, le test extérieur, la validation de la charte et la démonstration à deux ne sont pas déclarés terminés.

## Conditions de vérification

- PHP CLI 8.5.4 et Composer 2.9.5 ; `composer check-platform-reqs` réussi.
- Copies temporaires des fichiers de l'application, configuration issue de `config_sample.php`, dépendances installées réutilisées.
- Base SQLite, cache, journaux et sessions des contrôles HTTP isolés dans un dossier temporaire. Le serveur de test écoute uniquement sur `127.0.0.1`, avec le debug désactivé.
- Trois comptes créés par inscription, avec mots de passe aléatoires gardés en mémoire ; rôles de test attribués uniquement dans la base temporaire.
- La base du projet et les identifiants locaux existants n'ont pas été modifiés. Serveur arrêté et copies temporaires supprimées après les contrôles.

`composer check` a été relancé : **172 tests, 614 assertions, PHPStan niveau 8 sans erreur**. Les contrôles de compilation Twig font partie de la suite. Deux avertissements préexistants restent visibles : dépréciation de `ReflectionMethod::setAccessible()` dans le test de migration sous PHP 8.5 et avertissement de version ancienne de PHPStan. Ils ne font pas échouer les commandes. Les 11 liens locaux des documents concernés ont été vérifiés ; `git diff --check` passe.

## Initialisation et migrations

| Vérification exécutée | Résultat constaté |
|---|---|
| `php scripts/init_database.php` sur une copie vierge | 8 tables métier, 11 clients actifs |
| Effectifs du jeu initial | 4 comptes, 12 clients, 3 chauffeurs, 3 véhicules, 4 trajets, 6 départs, 9 réservations et 9 lignes |
| Deuxième lancement sans `--reset` | Effectifs identiques, pas de doublons |
| Ajout d'un client témoin puis lancement sans `--reset` | Client conservé : 13 clients au total |
| `php scripts/init_database.php --reset` sur cette copie | Jeu initial restauré, 12 clients au total |
| `php runway migrate`, puis deuxième lancement | Migration `posts` appliquée une seule fois ; 2 articles et 1 ligne dans `_migrations` |
| Conservation des données métier après migration | Effectifs du jeu initial inchangés |
| `PRAGMA integrity_check` / `PRAGMA foreign_key_check` | `ok` / aucune violation |

Limites du mécanisme actuel : `CREATE TABLE IF NOT EXISTS` ne transforme pas une ancienne table ; l'import du seed dépend uniquement du nombre de clients. Une base partiellement remplie n'est pas réparée automatiquement. Les migrations présentes concernent le squelette `posts`, pas le modèle métier. Ces limites sont désormais décrites dans le README.

## Parcours HTTP automatisé sur copie

Requêtes effectuées avec Python (`urllib`, cookie jar par acteur et lecture des jetons CSRF dans les formulaires HTML), vers le serveur PHP local. Les résultats sont vérifiés avec des assertions sur les réponses et sur la base temporaire. Ce contrôle ne remplace pas un essai visuel dans un navigateur ni une démonstration humaine.

| Vérification exécutée | Résultat constaté |
|---|---|
| Inscription, déconnexion et connexion des trois acteurs | Réussies ; inscription toujours avec le rôle utilisateur |
| Visiteur ouvrant `/clients` | Redirection vers `/connexion` |
| Utilisateur ouvrant clients, trajets, véhicules, chauffeurs, tableau de bord et corbeille | 403 sur les six écrans |
| Gestionnaire et administrateur ouvrant ces six écrans | 200 sur chaque écran |
| `/admin/comptes` selon le rôle | 403 utilisateur et gestionnaire ; 200 administrateur |
| Client avec téléphone invalide puis correction | 422 et nom conservé ; création réussie après correction |
| Réservation de ce client avec 1 place sur le départ 1 et 2 places sur le départ 2 | 2 lignes ; total SQL et détail HTML à 90 000 Ar |
| Filtre de réservation par nom et statut, avec tri par total | Réservation trouvée et détail accessible au gestionnaire |
| Utilisateur ouvrant cette réservation d'un autre client | 403 |
| Annulation puis archivage du client avec confirmation/CSRF | Réussis ; `deleted_at` rempli |
| Suppression définitive du client lié par l'administrateur | 409 ; données liées conservées |
| Gestionnaire ouvrant une confirmation de suppression définitive | 403 |
| Restauration du client par le gestionnaire | Réussie ; réservation et deux lignes conservées |
| Tableau de bord et somme SQL des réservations effectuées | 84 000 Ar dans les deux cas |
| Attribution du rôle gestionnaire à l'utilisateur par l'administrateur | Accès `/clients` accordé sur la requête suivante |
| Désactivation du même compte par l'administrateur | Accès `/clients` renvoyé vers la connexion sur la requête suivante |
| Réponses vérifiées et clés étrangères à la fin | Statuts HTTP attendus respectés ; aucune occurrence de `SQLSTATE` ou `Stack trace:` dans les réponses vérifiées ; aucune violation FK |

## Démonstration à deux à réaliser

Utiliser une copie de la base et suivre le scénario de l'étape 10 de `Flightphp-Avancement-2.md` : inscription/connexion, erreur de formulaire client puis correction, réservation de deux lignes, recherche/tri/détail, action interdite, archivage et données liées, cohérence du tableau de bord, puis changement de mot de passe quand le profil côté client sera prêt.

Les cases de démonstration du suivi restent ouvertes. Consigner après l'essai réel : date, participants, appareils, étapes réussies, erreurs rencontrées et corrections. Le protocole du test extérieur est dans [Controles-design-admin.md](Controles-design-admin.md).
