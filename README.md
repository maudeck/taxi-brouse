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

Les demandes de réinitialisation ont une limite de trois par adresse et par heure, avec au plus une demande par minute. Une demande refusée par cette limite ne prolonge pas le blocage. Les jetons sont aléatoires, hachés en base, expirent après une heure et ne servent qu'une fois. Les liens de vérification expirent après 24 heures. Les journaux n'enregistrent ni mot de passe ni jeton.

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

## Base et migrations

`schema.sql` définit neuf tables métier et neuf tables techniques pour les comptes, journaux et historiques. `seed.sql` fournit 4 comptes, 12 clients (11 actifs), 3 chauffeurs, 3 véhicules, 4 trajets, 6 départs, 9 réservations et 9 lignes. Les dates des départs sont relatives à l’import ; dates et heures de l’application en UTC, tarifs en ariary entiers.

```bash
# Base existante : appliquer les évolutions sans effacer les données
php runway migrate
```

Les migrations ajoutent notamment les sièges, les journaux, les historiques et la sécurité des comptes. Relancer l’initialisation conserve une base déjà peuplée ; elle ne répare pas une base partielle et ne remplace pas les migrations. Ne pas importer le seed plusieurs fois directement.

Le fichier `database.sqlite` et `app/config/config.php` restent locaux et sont ignorés par Git. Un nouveau clone doit installer les dépendances, copier la configuration et initialiser sa base comme indiqué plus haut. Les sauvegardes locales existantes sont conservées.

## Roles et acces

| Rôle | Accès |
|---|---|
| Visiteur | Accueil, inscription, connexion et pages de sécurité du compte |
| Utilisateur | Départs, profil et ses propres réservations ; annulation de sa réservation en attente |
| Gestionnaire | Clients, trajets, départs, véhicules, chauffeurs, toutes les réservations, tableau de bord et restauration métier |
| Administrateur | Droits gestionnaire, comptes/rôles, journaux, restauration des comptes et suppression définitive |

Un rôle insuffisant reçoit un refus 403 ; un visiteur est renvoyé vers la connexion. Un administrateur ne peut ni changer son propre rôle ni désactiver son propre compte. L’inscription crée un utilisateur ; elle ne permet pas de choisir son rôle. Un compte nouvellement inscrit doit vérifier son adresse e-mail avant connexion.

## Parcours admin

Tableau de bord : `/tableau-de-bord`. Gestion : `/clients`, `/trajets`, `/departs`, `/vehicules`, `/chauffeurs`, `/reservations`, `/corbeille`. Administration : `/admin/comptes`, `/admin/journal` (événements métier) et `/admin/journal-comptes` (sécurité des comptes).

- Une réservation peut contenir plusieurs départs et conserve les tarifs de ses lignes. Le choix des sièges empêche leur attribution à deux réservations actives. Une annulation libère les sièges dans la même transaction que le statut et les historiques.
- Transitions : `en_attente` vers `validee` ou `annulee` ; `validee` vers `effectuee` ou `annulee`. Les statuts finaux sont irréversibles. Validation et passage à effectuée sont réservés à la gestion ; propriété, dates et départs sont contrôlés côté serveur.
- L’historique affiche chronologiquement ancien/nouveau statut, auteur et date UTC. Il commence avec les changements réellement enregistrés, sans inventer les anciens événements.
- L’archivage conserve les données liées. La corbeille est conservée sans limite ni purge automatique ; restauration manuelle, comptes réservés à l’administrateur. Un départ ne se restaure que si ses ressources sont actives, sa capacité suffisante et les affectations compatibles.
- La suppression définitive est réservée à l’administrateur ; les clés étrangères peuvent la refuser pour préserver les données liées.
- Connexions échouées, archivages/désactivations, restaurations/réactivations, suppressions définitives et changements effectifs de rôle alimentent le journal métier. Ces mutations et leurs événements sont transactionnels : une panne d’écriture annule la modification. Les refus d’authentification restent identiques même si leur journalisation échoue.

Le tableau de bord mesure le montant des réservations effectuées par date de réservation : il ne suit pas les encaissements. Avec le seed et la période par défaut, ce montant est de 84 000 Ar. Les compteurs renvoient aux listes appliquant les mêmes critères.

Alertes indépendantes de la période du graphique : départ programmé à venir rempli à au moins **80 %** (complets inclus, réservations annulées exclues) et réservation encore en attente après l’heure prévue d’au moins un départ non annulé. Chaque réservation est comptée une fois. Liens : `/departs?availability=nearly_full` et `/reservations?attention=late_pending`.

## Charte visuelle

Même identité **Soavadia** que le client : logo orange/noir, fond crème `#FFFAF5`, cartes blanches, texte `#171717`, texte secondaire `#62584E`, accent orange `#F59A2E`. Boutons principaux noirs à texte blanc, secondaires clairs et actions dangereuses rouges. Titres en Georgia, texte et formulaires en police système. Messages directs, textuels et accessibles ; erreurs près des champs, données saisies conservées, confirmations avant action destructive.

Navigation de gestion groupée, page active indiquée et menu repliable sous 1024px. Sous 600px, indicateurs et filtres sur une colonne ; cibles d’au moins 44px, tableaux larges défilants au clavier, focus visible, lien d’évitement et préférence de réduction des animations conservés. Le CSS/JavaScript admin ne se charge que pour gestionnaire/administrateur.

Les maquettes SVG conservées dans `Travail à faire/` servent de référence de composition ; leur palette bleu nuit est antérieure au design client actuel. Le schéma métier reste disponible dans `schema-modele.svg` et `schema-modele.mmd` ; les tables techniques récentes sont définies dans le SQL et restent à reporter sur le diagramme.

## Conventions

PHP avec injection des services et de `flight\Engine`, configuration via `App\Utils\Config`, PDO avec paramètres liés et vues Twig échappées. Routes et services sous `app/config/`, contrôleurs sous `app/Controller/`, vues sous `app/views/`. Les noms de colonnes de tri et types d’entités sont validés par liste autorisée. Vérifier les rôles et la propriété côté serveur ; masquer un bouton ne protège pas une route.

Ne jamais committer `.env`, mots de passe ou paramètres SMTP privés. Les mots de passe sont hachés, les sessions renouvelées à la connexion et les POST protégés par CSRF. Le journal métier ne reçoit ni mots de passe, jetons, cookies ni contenu libre de formulaire. Les messages destinés aux utilisateurs ne doivent exposer ni SQL ni trace technique.

Seul `public/` est exposé par le serveur. Conserver les en-têtes de sécurité et le nonce CSP sur les scripts concernés. Désactiver le debug en production (`APP_DEBUG=false`). Composer gère `vendor/`, ignoré par Git ; ne pas modifier les bibliothèques installées à la main.

## Validation

```bash
composer validate --no-check-publish
composer check
```

`composer check` lance maintenant **PHPStan niveau 8 sur `app/` et `public/`**. Le dossier de tests, la configuration et la dépendance PHPUnit ont été retirés à la demande de l’utilisateur. `composer test` n’existe plus. Les nombres de tests et noms de classes des suivis Flightphp sont des résultats historiques, antérieurs au nettoyage ; leurs sources restent récupérables dans l’historique Git.

Après nettoyage : manifeste et verrou Composer validés, PHPStan sans erreur, 44 templates Twig compilés et 18 liens locaux vérifiés. Une installation neuve avec `composer install --no-dev` a été contrôlée sur copie : initialisation, cinq migrations réexécutables, neuf réservations conservées, 12 pages admin/client et accès des trois rôles fonctionnels. La base et la configuration locales sont restées strictement identiques.

Avant ce nettoyage, le contrôle du 2026-12-14 a passé 431 tests et 2 302 assertions, plus PHPStan. Chrome a contrôlé 28 pages à deux tailles (56 affichages), sans débordement global ni erreur JavaScript ; menu mobile, tableaux, saisie invalide/correction et retour/actualisation avec filtres vérifiés. Le contraste minimal calculé sur 20 associations de texte était **5,14:1**. Les captures et rapports séparés ont été supprimés ; ces résultats ne remplacent ni le test extérieur ni la validation commune.

Les parcours de réinitialisation et vérification e-mail ont été contrôlés avec un expéditeur simulé. La réception SMTP réelle dépend de votre configuration. Tester les modifications sur une copie SQLite ; ne pas utiliser `--reset` sur une base à conserver.

## Avancement

- Admin : gestion métier et comptes, réservations avec sièges, statuts/historiques, corbeille journalisée, journaux filtrés et alertes implémentés. Interface harmonisée avec le client et contrôles visuels réalisés.
- Client intégré : profil, mot de passe, vérification e-mail, récupération du compte et choix des sièges.
- Restent à réaliser : préférences de langue/notifications et reprise après perte réseau.
- Restent à valider à deux : charte, relecture finale, note de recherche, réception SMTP réelle, test par une personne extérieure et démonstrations. Les anciens statuts cochés ne valent pas validation de ces étapes humaines.

## Organisation

Le binôme se répartit le côté client et le côté admin. Les fonctions communes et démonstrations sont relues ensemble. Les commits de développement sont faits par l’utilisateur après vérification ; aucun commit ni push n’est créé automatiquement pour ce nettoyage.

Documentation conservée : les README et les quatre suivis pédagogiques, qui restent la référence pour les cases et résultats de séances :

- [Niveau 1](Travail%20%C3%A0%20faire/Flightphp-Avancement-1.md)
- [Niveau 2](Travail%20%C3%A0%20faire/Flightphp-Avancement-2.md)
- [Niveau 3, partie 1](Travail%20%C3%A0%20faire/Flightphp-Avancement-3-1.md)
- [Niveau 3, partie 2](Travail%20%C3%A0%20faire/Flightphp-Avancement-3-2.md)
