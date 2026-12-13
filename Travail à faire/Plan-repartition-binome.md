# Plan de travail et répartition du binôme

> Répartition actualisée le 2026-12-13 par décision du binôme : l'utilisateur poursuit le côté admin suivant `Todo-admin.md`, son binôme poursuit le côté client. Cette répartition remplace l'alternance des propriétaires des lots ci-dessous. Les lots restent des repères de contenu ; les jalons et validations communes restent suivis ensemble. Chaque petit lot est relu et vérifié avant que l'utilisateur crée lui-même son commit ; l'assistant ne crée ni commit ni push. La charte admin actuelle est documentée dans [Charte-admin.md](Charte-admin.md), à valider ensemble ; les anciennes références au thème sombre des maquettes ne décrivent pas le CSS admin actuel.

## Objectif

Ce document organise la suite du projet Taxi-brousse à partir des consignes de [Readme.md](Readme.md), [Readme1.md](Readme1.md), [Flightphp-Avancement-2.md](Flightphp-Avancement-2.md), [Flightphp-Avancement-3-1.md](Flightphp-Avancement-3-1.md) et [Flightphp-Avancement-3-2.md](Flightphp-Avancement-3-2.md).

Les demandes génériques « produits/catégories/commandes » sont adaptées au métier déjà modélisé :

| Terme générique des consignes | Équivalent dans Taxi-brousse |
|---|---|
| Catégorie | Trajet (`trajets`) |
| Produit / stock | Départ et capacité (`departs`) |
| Commande / lignes de commande | Réservation et segments (`reservations`, lignes de réservation) |
| Prix unitaire | Tarif d'une place copié dans chaque ligne de réservation |
| Alerte de stock bas | Départ avec peu de places disponibles |
| Commande en retard | Réservation encore en attente après l'heure du départ, selon la règle métier validée par le binôme |

Les deux maquettes à suivre pour le parcours de réservation sont [maquette-reservation-trajet.svg](maquette-reservation-trajet.svg) et [maquette-reservation-place.svg](maquette-reservation-place.svg). Les écrans ajoutés doivent reprendre leur thème sombre bleu, leur barre d'étapes et leurs cartes ; ne pas créer un parcours visuellement différent sans décision commune.

## État de départ constaté

- Le niveau 1 est déclaré terminé dans [Flightphp-Avancement-1.md](Flightphp-Avancement-1.md).
- Le catalogue des départs est déjà commité (`f2bfc1d`).
- La création de réservations à plusieurs segments est déjà commité (`47d3c43`).
- Les autres commits de cette branche sont conservés. Ne pas réécrire l'historique et ne pas inclure des modifications préexistantes non liées à un lot.
- À la date de préparation, le suivi du niveau 2 indique les étapes 1 et 2 terminées. Les étapes suivantes restent à vérifier et à réaliser.
- Les prérequis du niveau 3 ne sont pas validés : aucune tâche des parties 3.1 et 3.2 ne commence avant la validation complète du niveau 2.

## Règles d'exécution en binôme

1. Respecter l'ordre des lots ci-dessous : les lots sont dépendants et alternent entre ETU 3960 puis ETU 4303.
2. La personne propriétaire implémente le lot, ajoute ou met à jour ses tests et exécute les validations demandées. **Le cahier d'avancement se remplit en même temps que le travail, tâche par tâche**, et non uniquement à la fin du lot ou du niveau.
3. L'autre membre relit le diff, lance les vérifications disponibles et confirme que les critères d'acceptation du lot sont compris. Ne pas cocher une preuve de test manuel ou de testeur extérieur qui n'a pas réellement eu lieu.
4. Avant le commit, vérifier `git status` et `git diff --check`. Ne sélectionner que les fichiers du lot ; conserver les changements locaux préexistants.
5. Après chaque lot validé, **le membre propriétaire crée lui-même le commit local** avec le message suggéré. L'assistant peut préparer les changements, exécuter les vérifications et indiquer que le lot est prêt, mais **ne crée jamais le commit**. Le membre propriétaire peut alors passer la main à l'autre membre.
6. **Ne pas pousser après chaque lot.** Le binôme a choisi de pousser lui-même à la fin : aucun `git push` n'est lancé par l'assistant. Après le dernier lot, l'utilisateur relit l'historique puis pousse l'ensemble.
7. Ne jamais utiliser `git reset --hard`, `git checkout --`, ni réécrire/amender les commits déjà partagés ou existants.
8. Pour chaque lot contenant du PHP, exécuter au minimum `composer check` (`composer test` et `composer analyse`). Pour les vues, compiler/rendre les templates ; pour le parcours navigateur, faire le test manuel décrit et noter le résultat.
9. Utiliser des requêtes préparées, validation serveur, jetons CSRF, contrôle des rôles et échappement Twig. Les changements de données doivent suivre POST/Redirect/GET.
10. Une défaillance de validation bloque le commit du lot : la corriger ou noter explicitement le blocage, sans déclarer la tâche terminée.

### Mise à jour des fichiers d'avancement pendant le travail

- Dès qu'une fonction d'un lot est terminée et vérifiée, mettre à jour la ligne correspondante dans `Flightphp-Avancement-2.md`, `Flightphp-Avancement-3-1.md` ou `Flightphp-Avancement-3-2.md` : cocher `[x]`, inscrire la date réelle et l'ETU qui l'a réalisée. Si elle est commencée mais pas encore vérifiée, la laisser non cochée et préciser `En cours` dans le statut de l'étape lorsque le tableau le permet.
- Ne jamais attendre la fin d'un niveau pour reporter les tâches déjà terminées ; ne jamais cocher une fonction simplement parce qu'elle est prévue dans un lot.
- Compléter au fil des décisions les justifications, règles métier, seuils et explications demandés sous les tableaux. Ajouter les résultats de tests et de démonstration seulement après leur exécution réelle.
- Renseigner la section « Usage de l'IA » au moment des usages concernés. Les deux membres doivent comprendre, tester et pouvoir expliquer le code généré avant de déclarer la tâche achevée.
- À la fin du lot, relire ensemble le cahier pour vérifier que ses cases, dates, auteurs, statuts et preuves correspondent exactement au code livré ; inclure sa mise à jour dans le commit du lot.

### Message de commit suggéré

Utiliser un message par lot terminé. Le membre propriétaire crée le commit depuis son poste et garde l'identité Git réellement configurée. L'assistant ne fait ni commit ni push ; le texte ci-dessous est uniquement une suggestion :

```text
feat(scope): résumé court du lot
```

Ne pas ajouter de trailer ni simuler l'identité d'un membre du binôme.

## Lots de travail ordonnés

### Niveau 2 — suite

#### Lot 01 — Recherche, filtres et tri des départs/réservations

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Ajouter aux listes de départs et de réservations le tri côté serveur sur une liste blanche de colonnes.
  - Ajouter les filtres métier pertinents : ville/route, plage de dates, statut et disponibilité.
  - Faire une recherche textuelle avec délai de déclenchement dans l'interface.
  - Conserver recherche, tri et filtres dans la query string ; les liens de pagination doivent les préserver.
  - Afficher un état vide explicite et une action pour effacer les filtres.
- **Fichiers principaux :** `app/Controller/DepartureController.php`, `app/Controller/ReservationController.php`, `app/views/departures/index.twig`, `app/views/reservations/index.twig`, `tests/Unit/DepartureControllerTest.php`, `tests/Unit/ReservationControllerTest.php`.
- **Acceptation :** tests des filtres combinés, du tri autorisé/non autorisé, de la pagination conservant les paramètres et des résultats vides ; aucune valeur utilisateur concaténée dans le SQL.
- **Commit :** `feat(search): add server-side departure and reservation filters`

#### Lot 02 — Formulaires et validations complètes

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Faire l'inventaire des formulaires du parcours départ/réservation et vérifier erreurs près du champ, valeurs préservées, attributs accessibles et validation serveur.
  - Vérifier jetons CSRF et protection du double envoi sur toutes les actions mutantes.
  - Compléter les règles pour dates futures, places disponibles, capacité véhicule, tarif, client actif, propriétaire de réservation et transitions de statut.
  - Documenter les règles et messages dans l'étape 4 du suivi niveau 2.
- **Fichiers principaux :** contrôleurs et formulaires Twig des départs, réservations, clients et authentification ; tests PHPUnit associés ; `Travail à faire/Flightphp-Avancement-2.md`.
- **Acceptation :** tests valides/invalides pour chaque formulaire modifié, erreurs 403/409/422 appropriées, données inchangées en cas d'erreur, valeurs non secrètes conservées.
- **Commit :** `feat(forms): complete server-side validation and feedback`

#### Lot 03 — Suppression logique et suppression définitive

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Harmoniser la suppression logique des clients, trajets, départs et autres entités métier concernées ; exclure les éléments supprimés des recherches normales.
  - Établir la politique des relations : bloquer la suppression/restauration incohérente lorsque des réservations existent ; préserver l'historique des réservations.
  - Ajouter la corbeille et les actions de restauration si elles font partie de la portée de l'étape 5.
  - Réserver la suppression définitive à l'administrateur et exiger une confirmation explicite/CSRF.
  - Tester les contraintes FK et les conflits d'unicité lors d'une restauration.
- **Fichiers principaux :** `schema.sql`, `seed.sql`, `app/Controller/ClientController.php`, `app/Controller/DepartureController.php`, `app/Controller/ReservationController.php`, `app/config/routes.php`, nouvelles vues `app/views/trash/`, tests associés.
- **Acceptation :** les suppressions ordinaires n'effacent pas les lignes ; un utilisateur non administrateur reçoit un refus sur la suppression définitive ; aucune réservation historique n'est perdue.
- **Commit :** `feat(trash): add safe soft deletion and restoration policies`

#### Lot 04 — Tableau de bord gestionnaire

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Afficher départs/réservations du jour, réservations en attente et indicateur financier pour une période choisie.
  - Nommer l'indicateur « montant des trajets effectués » ou « montant des réservations » plutôt que « paiements encaissés » : le schéma ne suit pas les encaissements.
  - Ajouter une courbe d'évolution temporelle, un filtre de période et des liens vers les listes filtrées.
  - Autoriser l'accès selon la matrice des rôles et calculer les sommes à partir des mêmes statuts/règles que les listes.
- **Fichiers principaux :** nouveau `app/Controller/DashboardController.php`, `app/config/routes.php`, nouvelle `app/views/dashboard/index.twig`, `tests/Unit/DashboardControllerTest.php`.
- **Acceptation :** tests de bornes de dates et de sommes contre les données seed ; visiteurs/utilisateurs sans droit refusés ; graphique lisible sans dépendance distante non approuvée par la CSP.
- **Commit :** `feat(dashboard): add period-based travel operations overview`

#### Lot 05 — Profil utilisateur

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Ajouter la modification du nom et de l'adresse e-mail avec validation, unicité et CSRF.
  - Ajouter le changement de mot de passe avec vérification obligatoire de l'ancien mot de passe, limites du mot de passe et hachage.
  - Lire/écrire explicitement les champs autorisés ; ignorer ou rejeter `role` envoyé depuis un formulaire.
  - Tester qu'un utilisateur ne peut modifier ni consulter le profil d'un autre en changeant un identifiant.
- **Fichiers principaux :** `app/Controller/AuthController.php`, nouveau contrôleur ou utilitaire de profil si nécessaire, `app/config/routes.php`, vues sous `app/views/profile/`, tests d'authentification.
- **Acceptation :** tests de changement réussi, ancien mot de passe erroné, e-mail dupliqué, CSRF absent et tentative de modification de rôle.
- **Commit :** `feat(profile): add secure profile and password settings`

#### Lot 06 — Navigation et retours utilisateur

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Ajouter des fils d'Ariane cohérents aux formulaires et détails du trajet de réservation et des réservations.
  - Garder recherche/filtres après retour et pagination ; éviter les doubles soumissions et les POST répétés au rafraîchissement.
  - Harmoniser messages de succès, erreurs simples, états vides et chargement ; ne pas afficher exceptions ou SQL.
  - Vérifier clavier, libellés, `role=status`/`role=alert` et CSP des scripts.
- **Fichiers principaux :** `app/views/layout.twig`, `app/views/departures/`, `app/views/reservations/`, vues de formulaires ; contrôleurs concernés et tests.
- **Acceptation :** parcours retour/rafraîchissement testé dans un navigateur ; messages visibles et compréhensibles, sans détail technique.
- **Commit :** `feat(ux): improve reservation navigation and action feedback`

#### Lot 07 — Design final et test extérieur

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Finaliser une charte d'une page : marque, couleurs, typographie système, boutons, cartes, tableaux, erreurs/succès.
  - Se baser d'abord sur [maquette-reservation-trajet.svg](maquette-reservation-trajet.svg) puis [maquette-reservation-place.svg](maquette-reservation-place.svg).
  - Vérifier les vues téléphone/ordinateur et mesurer le contraste avec un outil ; noter la valeur réellement mesurée.
  - Faire tester le parcours par une personne extérieure au binôme, noter ses remarques réelles et les corrections ; ne pas inventer le test si aucun testeur n'est disponible.
- **Fichiers principaux :** `app/views/layout.twig`, vues de réservation/départs, `Travail à faire/` (charte ou note de test).
- **Acceptation :** captures ou notes de test, rapport contraste mesuré, navigation utilisable sur petite largeur et cohérence visuelle avec les maquettes.
- **Commit :** `style(ui): finalize responsive taxi-brousse booking design`

#### Lot 08 — Jalon niveau 2 et documentation

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Mettre à jour `README.md` : installation, lancement, recréation de base, rôles/comptes de démo sans publier de secrets.
  - Vérifier `schema.sql`, `seed.sql`, script SQLite et migrations sur une base temporaire vierge.
  - Remplir honnêtement le suivi du niveau 2, ses résultats de tests, la répartition effective et les usages IA.
  - Parcourir le scénario de démonstration niveau 2 en personne et ne cocher que les étapes réellement exécutées.
  - Confirmer que `composer check` passe et que le dépôt est prêt avant d'ouvrir la partie 3.1.
- **Fichiers principaux :** `README.md`, `schema.sql`, `seed.sql`, `scripts/init_database.php`, `Travail à faire/Flightphp-Avancement-2.md`.
- **Acceptation :** base neuve créée sans erreur, scénario vérifié, document niveau 2 rempli, suite et PHPStan verts.
- **Commit :** `docs(level2): complete setup guide and milestone verification`

### Niveau 3 — Partie 1 : sécurité du compte et traçabilité

> Commencer cette partie seulement lorsque le binôme confirme tous les prérequis de niveau 2 dans `Flightphp-Avancement-3-1.md`.

#### Lot 09 — Mot de passe oublié

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Implémenter une demande et une consommation de jeton aléatoire avec expiration courte, usage unique et stockage du jeton haché.
  - Répondre par le même message qu'un compte existe ou non ; limiter les demandes par adresse et période.
  - Envoyer par canal simulé local de développement, sans écrire jetons ou mots de passe dans le dépôt/logs publics ; documenter la méthode.
  - Ajouter les pages demande/nouveau mot de passe, validations et tests d'expiration/usage unique/compte inconnu/limitation.
- **Fichiers principaux :** `schema.sql`, `seed.sql`, `app/Controller/AuthController.php` ou contrôleur dédié, `app/Utils/Auth.php`, routes, vues auth, tests.
- **Acceptation :** aucune fuite d'existence de compte ; jetons expirés/réutilisés refusés ; aucun secret brut persisté dans la base.
- **Commit :** `feat(auth): add one-time password reset flow`

#### Lot 10 — Vérification d'adresse e-mail

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Ajouter l'horodatage de vérification et un jeton de vérification expirant et à usage unique.
  - Reprendre le canal local simulé documenté pour les courriels.
  - Définir les fonctions accessibles avant vérification et limiter les fonctionnalités métier sensibles jusqu'à confirmation.
  - Prévoir renvoi du lien avec limitation ; conserver l'adresse existante en cas de changement jusqu'à validation de la nouvelle.
- **Fichiers principaux :** `schema.sql`, `seed.sql`, `app/Controller/AuthController.php`, `app/Utils/Auth.php`, routes et vues auth, tests.
- **Acceptation :** tests de lien correct/expiré/réutilisé, renvoi limité et changement d'adresse non appliqué avant confirmation.
- **Commit :** `feat(auth): verify email addresses with expiring tokens`

#### Lot 11 — Journal des actions sensibles

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Ajouter une table d'audit append-only et un service injecté pour journaliser connexions échouées, suppressions, changements de rôle et événements de sécurité.
  - Ne jamais écrire mots de passe, cookies, jetons CSRF/réinitialisation ou autres secrets.
  - Ajouter un écran paginé réservé à l'administrateur avec filtres par action, utilisateur et date.
  - Éviter qu'une erreur d'audit révèle des données sensibles ou permette à un utilisateur de falsifier l'acteur.
- **Fichiers principaux :** `schema.sql`, `seed.sql`, nouveau `app/Utils/AuditLogger.php`, nouveau contrôleur admin, `app/config/routes.php`, vues admin, tests.
- **Acceptation :** tests de restriction de rôle, pagination/filtres et vérification qu'aucun champ secret n'est stocké.
- **Commit :** `feat(audit): record sensitive actions for administrators`

#### Lot 12 — Historique des statuts de réservation

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Adapter l'historique de statuts de commande aux réservations.
  - Définir transitions permises et acteurs autorisés à partir de la matrice métier existante ; garder une validation côté serveur.
  - Enregistrer ancien/nouveau statut, réservation, auteur et date dans la même transaction que le changement.
  - Afficher les événements en ordre chronologique dans le détail de la réservation.
- **Fichiers principaux :** `schema.sql`, `app/Controller/ReservationController.php`, service d'audit si partagé, vues réservation et tests.
- **Acceptation :** transitions illégales refusées sans changement partiel ; historique correct pour chaque transition ; droits propriétaire/gestionnaire testés.
- **Commit :** `feat(reservations): track status transition history`

#### Lot 13 — Tests de sécurité niveau 3.1

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Ajouter une matrice de tests pour jetons expirés/réutilisés, demandes anonymisées et limitées, fonctions e-mail non vérifiées, journal interdit aux non-admins et transitions interdites.
  - Réutiliser fixtures SQLite en mémoire, ne pas utiliser de vrais services d'e-mail ni comptes réels.
  - Corriger les vulnérabilités trouvées avant de marquer les tests passés.
- **Fichiers principaux :** tests d'authentification, tests contrôleur audit et réservation ; `SECURITY.md` seulement si la politique du projet doit documenter le canal simulé.
- **Acceptation :** `composer check` vert ; résultats attendus et constatés consignés sans déclarer de test manuel non exécuté.
- **Commit :** `test(security): cover account recovery and audit authorization`

#### Lot 14 — Jalon partie 1 et démonstration

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Mettre à jour README et le suivi niveau 3 partie 1 ; consigner durée de validité, hashage, canal d'envoi et transitions.
  - Tester en démonstration une récupération de compte, une vérification e-mail, une modification de statut et une consultation du journal administrateur.
  - Recréer la base depuis les scripts, vérifier absence de secrets et exécuter `composer check`.
- **Fichiers principaux :** `README.md`, `schema.sql`, `seed.sql`, `Travail à faire/Flightphp-Avancement-3-1.md`.
- **Acceptation :** tous les prérequis niveau 3 partie 2 validés et état du dépôt propre.
- **Commit :** `docs(level3): complete security milestone one`

### Niveau 3 — Partie 2 : confort et robustesse

> Commencer cette partie seulement après validation du jalon partie 1.

#### Lot 15 — Corbeille, restauration et suppression définitive

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Ajouter des vues de corbeille pour les entités pertinentes (client, trajet, départ) avec restauration protégée.
  - Réserver la suppression définitive à l'administrateur, avec confirmation/CSRF et événement d'audit.
  - Appliquer une règle cohérente aux données liées : ne jamais supprimer ou restaurer implicitement une réservation historique sans règle documentée.
  - Tester les collisions d'unicité et dépendances FK lors de la restauration/suppression.
- **Fichiers principaux :** `schema.sql`, contrôleurs métier, routes admin, nouvelles vues `app/views/trash/`, AuditLogger et tests.
- **Acceptation :** tests de rôles, historique préservé et événements d'audit présents pour restauration/suppression.
- **Commit :** `feat(trash): add audited restore and permanent deletion`

#### Lot 16 — Alertes du tableau de bord

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Remplacer l'alerte de stock bas par les départs avec seuil de places libres défini et configurable ou documenté.
  - Définir précisément une réservation « en retard » dans le contexte transport (par exemple en attente après l'heure du départ) et valider ce choix avec le binôme avant implémentation.
  - Calculer les alertes dans les requêtes SQL côté serveur ; inclure texte/icône et lien vers liste filtrée.
  - Ne pas appeler « retard » une réservation annulée ou un paiement : aucun paiement n'est suivi.
- **Fichiers principaux :** dashboard et listes de départs/réservations, `schema.sql` seulement si un seuil par départ est choisi, tests.
- **Acceptation :** seuil/règle documentés et testés à la frontière ; chaque lien ouvre la liste correspondant au filtre.
- **Commit :** `feat(dashboard): add low-capacity and pending-departure alerts`

#### Lot 17 — Préférences utilisateur

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Ajouter des préférences serveur liées à l'utilisateur : langue au minimum français et malgache (ou une autre deuxième langue validée par le binôme), et notifications activées/désactivées.
  - Utiliser des fichiers de traduction ou une structure centralisée ; ne pas disperser des traductions conditionnelles dans tous les templates.
  - Vérifier que les préférences persistent après logout/login et ne sont modifiables que par leur propriétaire.
- **Fichiers principaux :** `schema.sql`, `seed.sql`, utilitaire de traduction sous `app/Utils/`, contrôleur profil, routes et vues paramètres, tests.
- **Acceptation :** tests d'accès à la préférence, persistance, langue de repli et libellés principaux traduits.
- **Commit :** `feat(settings): persist user language and notification preferences`

#### Lot 18 — Perte de connexion et anti-doublon

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Ajouter un indicateur hors ligne et un message clair en cas d'échec réseau ; conserver les valeurs saisies sans persister de secrets en clair.
  - Permettre un nouvel essai explicite ; empêcher la création en double des réservations/segments avec une clé d'idempotence serveur ou une contrainte métier équivalente.
  - S'assurer que la clé est créée/validée côté serveur, limitée à l'utilisateur et expirante ; la rejouabilité doit renvoyer le résultat déjà créé au lieu de créer un second enregistrement.
  - Tester avec les outils navigateur en mode offline si disponibles et tester la déduplication côté PHPUnit.
- **Fichiers principaux :** formulaires et scripts locaux sous `public/` (avec nonce CSP si inline), contrôleur de réservation, schéma, tests.
- **Acceptation :** deux soumissions identiques ne créent qu'une réservation ; message et nouvelle tentative vérifiés sans double effet.
- **Commit :** `feat(reservations): handle offline retries without duplicates`

#### Lot 19 — Contrôle qualité final

- **Propriétaire :** ETU 3960 (`maudeck`)
- **Relecture :** ETU 4303 (`taarriq-69`)
- **Consignes :**
  - Vérifier secrets, contrôles d'accès sur chaque nouvelle route, erreurs présentées, migration depuis une base vide et seed répétable selon le contrat du script.
  - Rejouer les parcours principaux ordinateur/téléphone et noter les problèmes réels.
  - Mettre à jour la liste des fonctions inachevées et faiblesses connues dans README.
  - Ajouter tests automatiques optionnels seulement s'ils couvrent un comportement critique concret.
- **Fichiers principaux :** `SECURITY.md` au besoin, `README.md`, scripts DB, tests et suivi partie 2.
- **Acceptation :** aucune donnée secrète suivie par Git, `composer check` vert, résultats manuels consignés honnêtement.
- **Commit :** `test(quality): verify permissions and final taxi workflows`

#### Lot 20 — Démonstration finale et dépôt prêt à pousser

- **Propriétaire :** ETU 4303 (`taarriq-69`)
- **Relecture :** ETU 3960 (`maudeck`)
- **Consignes :**
  - Mettre à jour le README, les schémas/seed, comptes et mode démo sans mot de passe secret ; écrire les fonctions terminées et inachevées.
  - Compléter le suivi niveau 3 partie 2, les notes de recherche, le journal et la déclaration IA.
  - Exécuter la démonstration niveau 3 partie 2 : corbeille, restauration, alertes, préférences après reconnexion et perte réseau.
  - Exécuter `composer check`, le script de création SQLite sur base temporaire et faire une revue finale de tous les commits.
  - Arrêter avant le push et transmettre à l'utilisateur la liste des commits locaux ainsi que les commandes de push.
- **Fichiers principaux :** `README.md`, `schema.sql`, `seed.sql`, scripts, `Travail à faire/Flightphp-Avancement-3-2.md`.
- **Acceptation :** documents et scénario honnêtement complétés, historique lisible, aucun changement non expliqué ; l'utilisateur effectue le push.
- **Commit :** `docs(level3): complete final demo and handoff`

## Répartition équilibrée

| ETU | Lots propriétaires | Nombre |
|---|---|---:|
| 3960 — maudeck | 01, 03, 05, 07, 09, 11, 13, 15, 17, 19 | 10 |
| 4303 — taarriq-69 | 02, 04, 06, 08, 10, 12, 14, 16, 18, 20 | 10 |

Chaque lot garde une alternance stricte. Après les vérifications et la relecture, l'assistant indique que le lot est prêt ; le membre propriétaire crée le commit local, puis passe la main. Le second membre reste relecteur du lot de son binôme.

## Liste de contrôle avant chaque commit

```text
[ ] Le bon lot et son propriétaire sont identifiés.
[ ] Le binôme a relu les changements et comprend le code généré.
[ ] Les tests couvrent le comportement accepté.
[ ] composer check passe pour les changements PHP.
[ ] Les vues Twig et le parcours navigateur sont vérifiés si concernés.
[ ] Le suivi de niveau a été mis à jour au fil du travail et reflète uniquement ce qui a réellement été fait.
[ ] git diff --check passe.
[ ] git status et le diff ne contiennent aucun changement étranger au lot.
[ ] Le membre propriétaire a créé lui-même le commit local avec le message suggéré.
[ ] Aucun push n'est lancé avant la fin du lot 20 et l'accord de l'utilisateur.
```

## Points à confirmer avec l'enseignant/binôme

- L'équivalence trajets/départs/réservations pour les consignes niveau 2 et 3.
- La définition opérationnelle d'une réservation en retard et le seuil de faible disponibilité.
- La deuxième langue et le canal de courriel simulé disponibles pour la démonstration.
- Les tâches de test utilisateur externe, de démonstration et d'exécution navigateur demandent une personne réelle ; elles ne peuvent pas être cochées par l'assistant sans constat.
