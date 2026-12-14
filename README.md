# Soavadia

Application de réservation et de gestion de trajets en taxi-brousse, développée avec PHP, FlightPHP et SQLite.

## Prérequis

- PHP 8.1 ou supérieur avec PDO SQLite (`pdo_sqlite`) et les extensions demandées par Composer.
- Composer, en conservant les versions de `composer.lock` (`composer install`).

## Installation

Depuis la racine du projet, exécuter :

```bash
composer install
composer check-platform-reqs
cp app/config/config_sample.php app/config/config.php
php scripts/init_database.php
```

Le script crée `database.sqlite` à partir de `schema.sql` et charge les données de `seed.sql` lorsque la base ne contient pas encore de clients.
Pour une base existante, appliquer les nouvelles évolutions du schéma avec `php runway migrate` avant de relancer l'application.

## E-mails de sécurité (SMTP)

Les liens de vérification d'adresse et de réinitialisation de mot de passe sont envoyés par SMTP avec PHPMailer. Copiez `.env.example` vers `.env`, puis renseignez les paramètres du fournisseur SMTP sans les committer :

```dotenv
APP_PUBLIC_URL=https://votre-domaine.example/
SMTP_HOST=smtp.votre-fournisseur.example
SMTP_PORT=587
SMTP_USERNAME=votre-identifiant
SMTP_PASSWORD=votre-mot-de-passe-smtp
SMTP_ENCRYPTION=tls
SMTP_FROM_ADDRESS=no-reply@votre-domaine.example
SMTP_FROM_NAME=Soavadia
```

`SMTP_ENCRYPTION` accepte `tls` (STARTTLS), `ssl` (TLS implicite) ou `none` (réseau de confiance uniquement). `APP_PUBLIC_URL` doit être l'URL publique complète de l'application, avec son éventuel sous-chemin. Sans configuration SMTP valide, les pages d'envoi signalent l'échec et n'ouvrent pas l'accès aux comptes non vérifiés.

Les demandes de réinitialisation ont une limite de trois par adresse et par heure, avec au plus une demande par minute. Les jetons sont aléatoires, hachés en base, expirent après une heure et ne servent qu'une fois. Les liens de vérification expirent après 24 heures. Les journaux n'enregistrent ni mot de passe ni jeton.

Pages de compte : `/mot-de-passe-oublie`, `/reinitialiser-mot-de-passe`, `/verifier-email` et renvoi de vérification depuis la connexion ou le profil. Le journal administrateur est consultable sur `/admin/journal`; les changements de statut d'une réservation figurent dans son détail.

## Lancement

```bash
composer start
```

Ouvrir ensuite <http://localhost:8000>. La copie de configuration est à faire au premier lancement ; conserver une configuration locale déjà renseignée. Le serveur utilise uniquement `public/` comme racine web.

## Comptes de démonstration

`seed.sql` crée ces comptes fictifs :

| Rôle | Adresse de connexion |
|---|---|
| Administrateur | `admin@example.test` |
| Gestionnaire | `gestionnaire@example.test` |
| Utilisateur | `aina@example.test` |
| Utilisateur | `soa@example.test` |

Les mots de passe ne sont volontairement pas enregistrés dans le dépôt : `seed.sql` ne contient que leurs hachages, et un clone ne reçoit pas les mots de passe locaux. Après l'initialisation, définissez un mot de passe local pour le compte à tester avec cette commande :

```bash
php -r '
$emails = ["admin@example.test", "gestionnaire@example.test", "aina@example.test", "soa@example.test"];
$email = trim(readline("Adresse du compte de démonstration : "));
if (!in_array($email, $emails, true)) {
    fwrite(STDERR, "Cette adresse ne fait pas partie des comptes de démonstration.\n");
    exit(1);
}
$password = readline("Nouveau mot de passe local (8 caractères minimum) : ");
if (strlen($password) < 8) {
    fwrite(STDERR, "Le mot de passe doit contenir au moins 8 caractères.\n");
    exit(1);
}
$pdo = new PDO("sqlite:" . __DIR__ . "/database.sqlite");
$statement = $pdo->prepare("UPDATE utilisateurs SET mot_de_passe_hash = ? WHERE email = ?");
$statement->execute([password_hash($password, PASSWORD_DEFAULT), $email]);
if ($statement->rowCount() !== 1) {
    fwrite(STDERR, "Compte introuvable. Vérifiez que la base de démonstration est initialisée.\n");
    exit(1);
}
echo "Mot de passe local défini pour " . $email . ".\n";
'
```

La saisie du mot de passe est visible dans le terminal. Utilisez un mot de passe fictif, réservé à cette démonstration, et ne le réutilisez pas ailleurs.

## Réinitialiser la base

Pour repartir de zéro :

```bash
php scripts/init_database.php --reset
```

**Attention :** cette commande efface la base SQLite existante avant de la recréer.

## Base et données de démonstration

L'initialisation crée neuf tables métier (utilisateurs, clients, chauffeurs, véhicules, trajets, départs, réservations, lignes et sièges de réservation) et neuf tables techniques pour la sécurité des comptes, les journaux et les historiques. Les journaux et historiques ne contiennent aucun événement inventé pour le jeu initial. Le jeu initial contient 4 comptes, 12 clients (11 actifs), 3 chauffeurs, 3 véhicules, 4 trajets, 6 départs, 9 réservations et 9 lignes. Les dates des départs sont relatives à la date d'import. Les dates saisies et affichées sont actuellement en UTC ; les prix sont en ariary entiers.

Relancer `php scripts/init_database.php` sur une base déjà peuplée conserve les données et ne réimporte pas le jeu de démonstration. Le test utilisé est le nombre total de clients, archivés compris : ce script ne répare pas une base partiellement remplie et ne met pas à niveau une ancienne structure de table. Ne pas importer `seed.sql` une seconde fois directement.

Les tables métier viennent de `schema.sql`. La commande `php runway migrate` applique les migrations du dossier `migrations/` : la table d'exemple `posts` du squelette, l'attribution des sièges existants, les journaux, les historiques et la sécurité des comptes. Cette commande ne remplace pas l'initialisation métier : sur un nouveau poste, exécuter d'abord `php scripts/init_database.php`. Sur une base métier existante, exécuter `php runway migrate` pour ajouter les nouvelles tables sans remise à zéro ; la migration `20261213010000_create_reservation_status_history.sql` est nécessaire pour l'historique.

Pour ajouter le journal à une base SQLite métier existante, exécuter `php runway migrate` sans remise à zéro. La migration conserve les données et ne s'applique qu'une fois. La table contient le nom de l'action, l'acteur facultatif, le type et l'identifiant de la cible facultative, et la date UTC. La référence de la cible est conservée même après sa suppression ; un compte ayant agi dans le journal pourra être archivé, mais sa suppression définitive sera bloquée pour préserver l'auteur des événements.

Le service `AuditLogger` enregistre désormais les connexions échouées via `/connexion` avec l'action `auth.login_failed` et la date UTC. L'acteur et la cible restent vides : la tentative n'authentifie personne. Aucun e-mail saisi, mot de passe, cookie ou jeton n'est transmis au service. Si le stockage du journal échoue, la connexion reste refusée avec le même message ; seul un diagnostic fixe sans détail SQL est envoyé au journal d'erreurs du serveur. Un formulaire dont le CSRF est invalide est refusé avant toute tentative d'authentification et ne crée pas cet événement.

Les suppressions définitives depuis la corbeille enregistrent aussi `entity.permanently_deleted`, avec l'identifiant de l'administrateur connecté et le type/identifiant de l'élément supprimé. Clients, trajets, départs, véhicules, chauffeurs et comptes passent par la même transaction : la suppression est annulée si le journal ne peut pas être écrit (réponse 503 avec message simple). Une dépendance bloquante reste un conflit 409. Une action refusée, une suppression sans effet ou un POST rejoué ne créent pas d'événement de suppression supplémentaire.

Les archivages des clients, départs, trajets, véhicules et chauffeurs, ainsi que les désactivations de compte, enregistrent `entity.archived` avec l'acteur de session et la cible validée. L'archivage et son événement partagent une transaction ; une panne du journal les annule en conservant le formulaire et son jeton pour un nouvel essai. Les contrôles des réservations actives et des départs programmés sont effectués dans cette transaction. Une action refusée ou sans ligne modifiée ne crée aucun événement. La désactivation reste réservée à l'administrateur, qui ne peut pas désactiver son propre compte. Les restaurations enregistrent désormais `entity.restored` selon les règles décrites dans le parcours admin ci-dessous.

Les changements effectifs de rôle enregistrent `account.role_changed`, identifiant l'administrateur et le compte concerné. Changement et événement partagent une transaction ; une panne du journal conserve l'ancien rôle (503). Le rôle précédent du compte et les droits actuels de l'administrateur sont revérifiés au moment de l'écriture : une requête périmée est refusée en 409. Renvoyer le rôle déjà attribué ne crée pas d'événement. L'administrateur ne peut pas modifier son propre rôle. Les cinq événements actuels ne stockent que l'action, l'acteur, la référence de cible et la date ; aucun contenu libre de formulaire n'est enregistré.

Le menu « Journal des actions » ouvre `/admin/journal`, réservé à l'administrateur et en lecture seule. La liste affiche 20 événements par page, du plus récent au plus ancien (date puis identifiant), avec filtres combinables `action`, `user_id`, `date_from` et `date_to`. Les filtres restent dans l'adresse et les liens de pagination. Les dates sont inclusives, en UTC, à la seconde ; le filtre utilisateur propose aussi « Non authentifié » et conserve les auteurs désactivés. Des filtres malformés sont signalés près des champs (422), sans afficher un journal non filtré ; une panne de lecture affiche un message simple (503). Les références des éléments supprimés sont affichées sans créer de lien vers un détail inexistant. Aucun e-mail ni hachage de mot de passe n'est chargé pour cette liste. Le rendu Twig et les parcours HTTP sont vérifiés ; le contrôle visuel dans un navigateur reste à faire sur ce nouvel écran.

## Rôles et accès

| Rôle | Accès principal |
|---|---|
| Visiteur | Accueil, inscription et connexion ; une page protégée renvoie vers la connexion |
| Utilisateur | Départs, création et consultation de ses propres réservations ; annulation avant validation |
| Gestionnaire | Clients, trajets, départs, véhicules, chauffeurs, toutes les réservations, tableau de bord et restauration métier |
| Administrateur | Droits gestionnaire, gestion des comptes/rôles, journal des actions, restauration des comptes et suppression définitive non bloquée par des données liées |

Les accès sont contrôlés côté serveur : un rôle insuffisant reçoit une page 403. Un administrateur ne peut pas changer son propre rôle ni désactiver son propre compte depuis la gestion des comptes.

| Compte du jeu de démonstration | Rôle |
|---|---|
| `admin@example.test` | Administrateur |
| `gestionnaire@example.test` | Gestionnaire |
| `aina@example.test` | Utilisateur |
| `soa@example.test` | Utilisateur |

Les mots de passe ne sont pas publiés : seuls leurs hachages sont dans `seed.sql`. Le fichier `.env.seed.local`, s'il est déjà présent sur le poste, contient les identifiants générés lors de la préparation des données. Il est ignoré par Git, n'est pas créé par le script d'initialisation et n'est pas chargé comme configuration de l'application. Un nouveau clone ne dispose donc pas de ces mots de passe.

Pour préparer un nouvel accès admin sur une **base locale de démonstration** :

1. Ouvrir `/inscription` et créer son compte avec son propre mot de passe. Le rôle attribué est toujours utilisateur.
2. Avec l'outil optionnel `sqlite3`, ouvrir `sqlite3 database.sqlite` depuis la racine du projet. Adapter l'adresse ci-dessous à celle du compte créé, puis exécuter :

   ```sql
   UPDATE utilisateurs SET role = 'administrateur'
   WHERE email = 'votre-adresse@example.test' AND deleted_at IS NULL;
   SELECT email, role FROM utilisateurs WHERE email = 'votre-adresse@example.test';
   ```

3. Quitter SQLite avec `.quit`, puis actualiser l'application : le menu « Comptes » apparaît. Le rôle est relu en base à chaque requête.
4. Faire inscrire les autres comptes de démonstration, puis leur attribuer le rôle gestionnaire depuis `/admin/comptes`. Conserver les mots de passe localement, hors du dépôt.

## Parcours admin et vérifications

Le menu admin mène à `/tableau-de-bord`, `/departs`, `/reservations`, `/clients`, `/trajets`, `/vehicules`, `/chauffeurs`, `/corbeille` et, pour l'administrateur seulement, `/admin/comptes` et `/admin/journal`.

Une réservation peut contenir plusieurs départs. Chaque ligne conserve le prix au moment de son ajout ; le total est la somme des places multipliées par leurs prix unitaires. L'archivage conserve les données liées. Une suppression définitive est réservée à l'administrateur et reste refusée si des clés étrangères référencent la donnée.

Depuis la corbeille, les restaurations et réactivations des six types d'éléments sont journalisées (`entity.restored`) dans la même transaction que la modification. Une panne du journal annule la restauration (503), sans perdre le formulaire pour réessayer. Les comptes restent réservés à l'administrateur. Restaurer un élément ne restaure pas automatiquement les données associées ; un départ exige des ressources actives, une capacité suffisante et aucun conflit d'affectation. L'action « Restauration / réactivation » est filtrable dans `/admin/journal`. Aucune migration supplémentaire n'est nécessaire pour ce lot si la table `journal_actions` est déjà installée. Règle acceptée côté admin le 2026-12-13 : conservation sans limite, sans vidage automatique ; suppression manuelle par un administrateur, sous réserve des données liées.

Le détail d'une réservation affiche l'historique des changements de statut dans l'ordre chronologique, avec ancien/nouveau statut, auteur et date UTC. Le statut et son historique sont écrits dans une seule transaction : une panne d'historique annule le changement (503), une transition interdite ou périmée est refusée (409). Les droits et les règles de départ sont revérifiés dans la transaction. Le propriétaire peut annuler sa réservation en attente ; validation et passage à « effectuée » restent réservés au gestionnaire/administrateur. Les statuts finaux sont irréversibles. Le tableau détaillé des transitions est dans `Travail à faire/Flightphp-Avancement-3-1.md`.

L'historique n'est pas reconstitué pour les réservations déjà présentes et la création initiale en attente ne crée pas de transition. Les événements commencent avec les changements réellement effectués après activation. Réservation et auteur sont conservés par des clés étrangères ; un auteur désactivé reste visible dans l'historique. Seul le propriétaire ou un gestionnaire/administrateur peut consulter ce détail. Les contrôles HTTP/Twig passent ; la vérification visuelle du nouveau tableau reste à faire.

Le tableau de bord calcule le **montant des réservations effectuées**, par date de création de la réservation et sur la période choisie. Le projet ne suit pas les encaissements. Avec le jeu initial et la période par défaut, le montant est de **84 000 Ar**.

La section « À surveiller » affiche deux alertes calculées en SQL, indépendamment de la période du graphique. Les règles ont été acceptées côté admin le 2026-12-13 :

- Départs presque complets ou complets : départs programmés à venir, actifs avec trajet actif, remplis à au moins **80 %**. Les places des réservations en attente, validées ou effectuées comptent ; les annulées ne comptent pas. Le seuil global est documenté dans `TransportAlerts::NEARLY_FULL_PERCENT`, sans arrondi du pourcentage. Le lien ouvre `/departs?availability=nearly_full`.
- Réservations en attente à traiter : statut `en_attente` et heure prévue d'au moins un départ non annulé strictement dépassée, en UTC. Une réservation compte une fois même si plusieurs lignes sont concernées. Les départs/clients archivés restent inclus pour permettre de traiter cet historique. Le lien ouvre `/reservations?attention=late_pending`.

Chaque alerte affiche une icône et du texte ; en leur absence, « Aucune alerte pour le moment. » apparaît. Les critères SQL sont partagés avec les listes : filtres, totaux et pagination concordent et les paramètres restent dans l'adresse. La consultation ne change aucun statut. Le tableau de bord reste réservé au gestionnaire/administrateur ; un utilisateur ne voit que ses réservations, même s'il utilise le nouveau filtre. Contrôles PHPUnit, HTTP et Twig réussis ; contrôle visuel navigateur et relecture du binôme encore à faire. Aucune migration supplémentaire pour ce lot.

```bash
composer check
```

Cette commande lance PHPUnit, dont les contrôles de compilation Twig, puis PHPStan niveau 8. Les résultats du contrôle admin du niveau 2, les étapes de démonstration et les validations restantes figurent dans [Jalon-admin-niveau2.md](Travail%20%C3%A0%20faire/Jalon-admin-niveau2.md). La [charte admin](Travail%20%C3%A0%20faire/Charte-admin.md) décrit l'interface actuelle.

## Avancement et fonctions restantes

Le développement est partagé entre le côté admin et le côté client. Le suivi admin de référence est [Todo-admin.md](Travail%20%C3%A0%20faire/Todo-admin.md).

- Niveau 2 admin : gestion métier, réservations, filtres, tableau de bord et corbeille implémentés ; charte rédigée et contrastes mesurés. Validation commune de la charte, test extérieur et démonstration à deux encore attendus.
- Côté client intégré depuis `dev` : profil, changement de mot de passe, vérification e-mail, récupération de compte et choix des sièges ; validations communes et fonctions restantes à suivre avec le binôme.
- Niveau 3 admin : journal des cinq actions sensibles avec consultation filtrée/paginée, historique transactionnel des statuts et alertes du tableau de bord implémentés ; corbeille conservée sans vidage automatique. Contrôles automatisés réussis ; vérifications visuelles des nouveaux écrans, relecture du binôme et contrôle final de toutes les routes encore à faire. Profil, récupération du compte, vérification e-mail et choix des sièges sont intégrés depuis `dev` ; préférences, perte réseau et démonstration commune restent à suivre avec le binôme.

## Intégration des branches admin et client (2026-12-14)

La branche admin reprend les fonctions client présentes dans `dev` sans remplacer le choix des sièges ni les e-mails de sécurité. Le journal métier reste sur `/admin/journal` ; le journal de sécurité des comptes du côté client est conservé sur `/admin/journal-comptes`, avec filtres et pagination adaptés à cette adresse. Les deux pages sont réservées à l’administrateur. L’historique transactionnel admin est affiché dans le détail des réservations avec les numéros de sièges ; les écritures d’historique et d’audit côté client sont conservées dans la même transaction, ainsi que la libération des sièges en cas d’annulation.

Vérification de l’intégration : 427 tests, 2 268 assertions et PHPStan niveau 8 sans erreur. Parcours HTTP réunis vérifiés sur copie (droits, journaux, profil, réservation avec sièges et annulation). Les cinq migrations SQLite sont applicables sur une copie de la base admin et réexécutables sans perte des neuf réservations initiales. Sur une base existante, exécuter `php runway migrate`. Les vérifications visuelles et validations communes restent ouvertes.

## Interface admin et vérification du 2026-12-14

L’espace de gestion reprend maintenant le logo, la palette crème/noir/orange et les composants du client Soavadia. Navigation groupée avec menu mobile, page active, cartes d’indicateurs, filtres et tableaux défilants. Le CSS/JavaScript de gestion est chargé uniquement pour gestionnaire/administrateur ; les contrôles serveur restent en place.

`composer check` : 431 tests et 2 302 assertions, PHPStan sans erreur. Chrome : 56 affichages de pages admin à deux tailles, parcours erreur/correction et retour/actualisation vérifiés ; droits des pages et actions contrôlés sur copie. Les captures et l’inventaire de toutes les cases des quatre fichiers Flightphp sont dans [le bilan du contrôle](Travail%20%C3%A0%20faire/Audit-Flightphp-admin-2026-12-14.md). Les mentions « contrôle visuel encore à faire » des séances précédentes sont désormais remplacées par ce résultat pour les pages listées.

Les fonctions de langue/notifications et de reprise après perte réseau restent à réaliser côté client. Réception SMTP réelle, test extérieur, validation du binôme, note de recherche finale et démonstrations restent à confirmer. Aucune nouvelle migration SQL pour la refonte ; les cinq migrations existantes ont été appliquées à la base locale après répétition sur copie et sauvegarde privée. Les données des huit tables métier préexistantes sont conservées à l’identique.
