# Suivi d'avancement du binôme : niveau 3, partie 1 (sécurité du compte et traçabilité)

> Contrôle du 2026-12-14 : voir [synthèse du contrôle](../README.md#validation). Ce bilan distingue les preuves techniques actuelles des déclarations historiques et validations humaines encore ouvertes.

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | Chan Kan Maude |
| ETU 1 (numéro étudiant du membre 1) | 3960|
| Membre 2 (nom, prénom) | SOMBINIAINAARIVONY Miranto Taarriq|
| ETU 2 (numéro étudiant du membre 2) | 4303 |
| Contexte choisi (gargote, papeterie, autre) | taxi-brousse |
| Nom du projet | Soavadia |
| Adresse du dépôt Git | https://github.com/maudeck/taxi-brouse.git |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Prérequis : niveau 2 validé

- [x] Produits, commandes et lignes de commande fonctionnent, avec le total recalculé
- [x] Tri, recherche et filtres fonctionnent côté serveur
- [x] La suppression logique (`deleted_at`) fonctionne
- [x] Le tableau de bord, le profil et les retours à l'utilisateur sont en place
- [x] Le `README` et les scripts `schema.sql` et `seed.sql` sont à jour

**Points du niveau 2 encore fragiles à corriger avant de continuer :** Le côté admin a été vérifié techniquement (voir `README.md` (section validation)). Le profil côté client, la validation commune de la charte, le test extérieur et la démonstration à deux restent ouverts. Le binôme ayant réparti le travail entre client et admin, le stockage du journal est préparé indépendamment ; cela ne valide ni le jalon commun du niveau 2 ni les fonctions client.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Mot de passe oublié | En cours | … |
| 2 | Vérification de l'adresse e-mail | En cours | … |
| 3 | Journal des actions sensibles | En cours | … |
| 4 | Historique des changements de statut des commandes | En cours | … |
| 5 | Tests de sécurité de la partie 1 | En cours | … |
| 6 | Jalon de la partie 1 | À faire | … |

---

## Étape 1 : Mot de passe oublié

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Page de demande de réinitialisation | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Jeton aléatoire stocké avec une date d'expiration | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Lien de réinitialisation envoyé (envoi réel ou simulé) | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Page de saisie du nouveau mot de passe | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Jeton à usage unique, invalidé après emploi | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Message identique que le compte existe ou non | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Limite du nombre de demandes par adresse ou par période | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |

**Choix à justifier :**

- Durée de validité du jeton et raison de ce choix : …
- Jeton stocké en clair ou haché, avec la raison : …
- Envoi réel d'e-mail ou envoi simulé : On a utilisé Gmail. Le test SMTP est arrivé, mais pas le lien de réinitialisation. On a galéré avec `localhost`, puis avec le tunnel.

**Explication en 3 lignes : pourquoi le jeton doit expirer et ne servir qu'une fois :**

…

---

## Étape 2 : Vérification de l'adresse e-mail

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Champ de suivi de la vérification (par exemple `email_verified_at`) | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Lien de vérification envoyé à l'inscription | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Renvoi possible du lien | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Accès limité tant que l'adresse n'est pas vérifiée | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Changement d'adresse : nouvelle adresse vérifiée avant remplacement | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |
| Ancienne adresse conservée jusqu'à la confirmation | [x] | 2026-12-14 | Code client intégré, contrôle technique admin |

**Règle retenue pour l'accès avant vérification (fonctions bloquées ou non) et justification :**

…

---

## Étape 3 : Journal des actions sensibles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table `AuditLog` ajoutée au schéma | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Connexions échouées enregistrées | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Suppressions (logiques et définitives) enregistrées | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Changements de rôle enregistrés | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Écran `/admin/journal` réservé à l'administrateur | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Liste paginée avec filtre par action, utilisateur et date | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Aucune donnée sensible écrite dans le journal (mots de passe, jetons) | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |

**Liste des actions journalisées et justification de chacune :**

| Action | Raison de la journaliser |
|---|---|
| `auth.login_failed` | Compter et dater les refus d'authentification, sans stocker l'adresse essayée ni attribuer la tentative à un utilisateur authentifié. Même événement pour un compte connu, inconnu ou désactivé. |
| `entity.permanently_deleted` | Conserver l'administrateur, la date et la référence d'un client, trajet, départ, véhicule, chauffeur ou compte purgé. Événement écrit uniquement avec la suppression réussie, dans la même transaction. |
| `entity.archived` | Tracer les archivages des clients, départs, trajets, véhicules et chauffeurs ainsi que la désactivation des comptes, avec l'acteur de session et la cible. Événement ajouté uniquement si la modification est réellement validée. |
| `account.role_changed` | Identifier l'administrateur, le compte concerné et la date d'un changement effectif de rôle. Événement transactionnel ; aucun ajout pour un rôle identique, un refus, un conflit ou une panne ayant annulé le changement. |
| `entity.restored` (extension de la partie 3.2) | Tracer une restauration ou réactivation réussie avec l'acteur de session, la cible et la date, dans la même transaction. Aucun événement sur refus, conflit, panne ou rejeu. |

**Premier lot admin — stockage (2026-12-13) :** `AuditLog` est adapté au nom SQL `journal_actions`. Définition ajoutée à `schema.sql` pour une base neuve et à `migrations/20261213000000_create_journal_actions.sql` pour une base SQLite existante. L'acteur est facultatif pour les tentatives anonymes. La cible est un couple type/identifiant facultatif, sans clé étrangère, pour conserver la référence d'un élément supprimé. L'acteur possède une clé étrangère `ON DELETE RESTRICT` : l'archivage du compte reste possible, sa suppression physique est bloquée s'il a des événements. Des index préparent les filtres par action, utilisateur et date. Aucun champ libre de contenu de formulaire n'est ajouté ; le futur service devra encore limiter les noms d'action et exclure les secrets. Aucune écriture automatique ni lecture admin n'est livrée dans ce lot ; les cases correspondantes restent ouvertes. La protection contre la modification des événements devra être assurée par le futur service et ses routes ; ce lot n'ajoute pas de déclencheur SQL d'immutabilité.

**Vérifications du stockage :** tests sur SQLite en mémoire via schéma neuf et migration d'une base peuplée ; acteur anonyme/identifié, archivage de l'acteur, conservation d'une cible supprimée, refus de suppression d'un acteur référencé, refus des événements incohérents et réexécution sans perte. Migration Runway testée sur une copie de la base du schéma précédent : deux migrations suivies, second lancement sans migration en attente, données et événement conservés après initialisation. Base neuve puis migrations également vérifiées. Intégrité et clés étrangères correctes ; empreinte de la base du projet inchangée. `composer check` : 198 tests, 682 assertions, PHPStan niveau 8 sans erreur. Les avertissements préexistants de dépréciation du test de migration et de version de PHPStan restent visibles.

**Deuxième lot admin — connexions échouées (2026-12-13) :** service `AuditLogger` injecté dans `AuthController` et enregistré dans le conteneur avec la connexion partagée. Sa méthode `loginFailed()` n'accepte aucune donnée de formulaire et ajoute uniquement l'action fixe `auth.login_failed` ; la date vient de SQLite. Acteur et cible restent nuls, même si le compte essayé existe. La journalisation intervient après validation du CSRF et refus des identifiants ; une connexion réussie ne crée pas d'événement d'échec. Une `PDOException` du journal est interceptée à cette frontière : le refus reste 401, aucun utilisateur n'est connecté et seul un diagnostic serveur fixe est écrit, sans exception ni données soumises. Les événements sont ajoutés sans modifier les précédents. Les suppressions, changements de rôle et l'écran du journal restent ouverts ; la case globale sur les données sensibles sera validée après les autres branchements.

**Vérifications de ce lot :** `composer check` : 203 tests, 743 assertions, PHPStan niveau 8 sans erreur. Tests des comptes connus, inconnus et désactivés, CSRF invalide, réussite, falsification des champs d'audit, absence de secrets, ajout successif et stockage indisponible. Contrôle HTTP automatisé sur copie avec le conteneur réel : réponses 401 identiques, trois événements anonymes pour les trois refus d'identifiants, aucun événement sur succès ou CSRF invalide, panne du journal sans session ouverte et diagnostic sans secrets. Serveur et fichiers temporaires supprimés ; empreinte de la base du projet inchangée. Aucun test extérieur ou démonstration humaine déclaré.

**Troisième lot admin — suppressions définitives (2026-12-13) :** `TrashController` reçoit le même service `AuditLogger` et la même connexion partagée. Après contrôle administrateur, cible archivée et CSRF, la suppression et `entity.permanently_deleted` sont effectués dans une seule transaction. L'acteur provient de la session et la cible de la route validée ; les champs d'audit soumis sont ignorés. Une suppression sans ligne affectée ou un POST rejoué ne crée pas d'événement. `AuditException` distingue une panne du journal d'une contrainte de suppression : panne du journal = annulation et 503 sans détail technique ; donnée liée = 409 sans événement supplémentaire. Le refus de connexion reste inchangé après cette adaptation du service. Les archivages ne sont pas encore branchés : la case globale « suppressions logiques et définitives » reste ouverte. Les restaurations et changements de rôle restent également à faire.

**Contrôle HTTP de ce lot :** sur copie temporaire, gestionnaire et CSRF invalide refusés en 403, client lié refusé en 409 sans événement ; suppression réussie avec référence conservée et auteur authentifié malgré des champs falsifiés ; rejeu en 404 sans doublon ; panne d'écriture simulée : 503, client archivé conservé et événement antérieur inchangé ; nouvel essai après réparation réussi une seule fois. Connexion échouée encore enregistrée anonymement et clés étrangères valides. Base du projet inchangée, serveur et copies supprimés ; aucune démonstration humaine déclarée.

**Validation finale de ce lot :** `composer check` : 219 tests, 855 assertions, PHPStan niveau 8 sans erreur. Les tests couvrent les six types de cible, le refus de purge d'un compte ayant agi dans le journal, les contraintes métier, les jetons invalides, les champs falsifiés, le rejeu, une suppression sans effet et l'annulation en cas de table manquante ou d'erreur d'écriture du journal. `git diff --check` et les liens locaux du README/Todo vérifiés. Les avertissements préexistants du test de migration sous PHP 8.5 et de version PHPStan restent visibles.

**Quatrième lot admin — archivages (2026-12-13) :** `entity.archived` ajouté pour les clients, départs, trajets, véhicules, chauffeurs et comptes désactivés. Le service est injecté dans les contrôleurs existants ; l'auteur vient de l'utilisateur connecté, la cible du contrôleur et de l'identifiant validé, jamais des champs d'audit soumis. Archivage et événement sont transactionnels. Les vérifications des réservations actives et départs programmés sont maintenant réalisées dans la transaction d'écriture ; un conflit métier annule la modification et reste un 409. Une panne du stockage/journal annule la modification et retourne 503 sans détail technique ; le formulaire conserve son jeton pour réessayer. Un rôle insuffisant, un jeton invalide, un rejeu ou une modification sans ligne affectée ne produit pas d'événement. La désactivation reste réservée à l'administrateur et son propre compte reste protégé. Les restaurations et changements de rôle restent ouverts.

**Vérifications des archivages :** `composer check` : 263 tests, 1 245 assertions, PHPStan niveau 8 sans erreur. Tests sur schéma et seed réels pour les six types : réussite, acteur/cible imposés, absence de secrets, historique conservé, rejeu, CSRF, rôle insuffisant, absence de modification effective et annulation sur table du journal manquante ou écriture refusée. Les règles métier et les dépendances apparues au moment de l'écriture sont également testées avec annulation de la transaction. Les tests existants ont été adaptés à l'injection ; la protection contre la désactivation de son propre compte reste couverte. Contrôle HTTP sur copie avec conteneur réel : six archivages réussis et six rejoués sans doublon, rôles/CSRF refusés, contraintes métier en 409, panne du journal en 503 puis nouvel essai réussi avec le même formulaire ; neuf réservations et neuf lignes initiales conservées, clés étrangères valides, aucun secret dans les événements. Base du projet inchangée ; serveur et copies temporaires supprimés. Aucun essai extérieur ni démonstration humaine déclaré.

**Cinquième lot admin — changements de rôle (2026-12-13) :** ajout de `account.role_changed`, avec auteur de session, type `utilisateur`, identifiant de cible et date serveur. Changement et événement sont validés dans la même transaction. Une panne d'audit ou de stockage annule le changement et renvoie 503 sans détail technique ; le jeton reste disponible pour réessayer. La requête d'écriture vérifie le rôle précédemment lu sur le compte ainsi que la présence d'un acteur toujours actif et administrateur en base : une modification concurrente de la cible ou une révocation des droits conduit à 409 sans écrasement ni événement. Les rôles sont limités aux trois valeurs prévues ; un administrateur ne modifie pas son propre rôle. L'envoi du rôle déjà attribué redirige avec un message informatif, sans événement supplémentaire.

**Validation de ce lot et confidentialité :** `composer check` : 282 tests, 1 379 assertions, PHPStan niveau 8 sans erreur. Les six changements possibles entre rôles, les trois rôles identiques, les refus de droits/CSRF/rôle invalide/compte inexistant ou désactivé, les champs d'audit falsifiés, les pannes, les mises à jour sans effet et les modifications concurrentes sont testés. HTTP sur copie avec conteneur réel : un rôle attribué devient effectif dans la session déjà ouverte ; un gestionnaire reste refusé pour la gestion des rôles ; panne du journal en 503 puis nouvel essai avec le même formulaire réussi ; rejeu ou rôle identique sans doublon ; clés étrangères valides. La relecture des quatre méthodes publiques de journalisation et leurs tests de contrôleur confirment l'absence de mot de passe, cookie, jeton, e-mail saisi ou contenu libre dans les événements actuels ; les actions sont des constantes serveur et les cibles/auteurs des références contrôlées. Le tableau ci-dessus couvre les quatre actions demandées ; la restauration de la partie 3.2 nécessitera un événement supplémentaire. Base du projet inchangée ; serveur et copies temporaires supprimés. Écran du journal, filtres et pagination encore à faire ; jalons communs et démonstration humaine toujours ouverts.

**Sixième lot admin — consultation du journal (2026-12-13) :** route `GET /admin/journal` protégée par `AdminMiddleware`, avec contrôle administrateur dans le contrôleur avant les requêtes du journal et lien de menu réservé à ce rôle. Tableau avec date UTC, action, auteur et référence de cible ; auteurs désactivés conservés et actions non authentifiées explicitement identifiées. Pagination SQL de 20 événements, tri décroissant par date puis identifiant, filtres combinables par action, auteur (ou non authentifié) et dates inclusives à la seconde. Les paramètres validés restent dans les formulaires et URL précédent/suivant. Les filtres invalides produisent une erreur 422 près du champ, sans liste non filtrée ; une panne de lecture produit 503 sans détail technique. États vide et sans résultat avec consigne, fil d'Ariane et conteneur de tableau réutilisés. Seules les métadonnées et les noms d'auteurs sont sélectionnés ; aucun e-mail ni hachage n'est chargé. Consultation en lecture seule : POST refusé en 405.

**Vérifications de consultation :** `composer check` : 310 tests, 1 524 assertions, PHPStan niveau 8 sans erreur ; tous les templates compilent. Tests des droits avant accès au journal, ordre et pagination, filtres combinés et bornes de dates, acteur anonyme/désactivé, paramètres malformés, page invalide ou trop grande, données HTML échappées et stockage indisponible. Rendu réel Twig utilisé pour les états, les valeurs conservées, les libellés, le menu et l'échappement. HTTP sur copies temporaires : visiteur vers connexion, utilisateur/gestionnaire 403, administrateur 200 ; 46 événements paginés, filtre de 23 résultats avec liens précédent/suivant et actualisation conservant les critères ; filtres non authentifié/désactivé/vide, erreurs 422, POST 405 et panne 503 vérifiés. Consultation sans modification des événements, base du projet inchangée ; serveurs et copies supprimés. Le contrôle visuel via navigateur intégré n'était pas disponible dans cette session ; aucun test visuel, mobile ou extérieur n'est déclaré pour ce lot. Les fonctions et vérifications automatisées de l'étape 3 sont réalisées ; son statut reste en cours jusqu'à la relecture du binôme et au contrôle visuel. Les jalons communs restent ouverts.

---

## Étape 4 : Historique des changements de statut des commandes

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table d'historique (commande, ancien statut, nouveau statut, utilisateur, date) | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Enregistrement automatique à chaque changement de statut | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Affichage chronologique dans le détail d'une commande | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Transitions de statut autorisées définies et contrôlées côté serveur | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |

**Transitions autorisées (à compléter) :**

| Statut de départ | Statuts possibles ensuite | Rôle autorisé |
|---|---|---|
| En attente (`en_attente`) | Validée, si tous les départs sont actifs, programmés et à venir | Gestionnaire, administrateur |
| En attente (`en_attente`) | Annulée | Utilisateur propriétaire ; gestionnaire, administrateur |
| Validée (`validee`) | Effectuée, si tous les départs sont partis et aucun n'est annulé | Gestionnaire, administrateur |
| Validée (`validee`) | Annulée | Gestionnaire, administrateur |
| Effectuée (`effectuee`) ou annulée (`annulee`) | Aucun : statuts finaux | Aucun |

**Lot admin — historique (2026-12-13) :** nouvelle table `historique_statuts_reservation` dans le schéma et migration `20261213010000_create_reservation_status_history.sql` pour les bases SQLite existantes. Une ligne contient réservation, ancien/nouveau statut, auteur et date UTC. Les couples de statuts autorisés sont contraints en base ; les conditions de rôle, propriété et départ restent contrôlées par le serveur. Après acquisition du verrou d'écriture, les droits actuels, le propriétaire et les départs sont relus ; changement et historique sont validés ensemble. Panne d'écriture : annulation du changement et 503 sans détail technique ; requête périmée, transition interdite ou mise à jour sans effet : refus sans événement. Le CSRF est renouvelé après succès ; un rejeu ne crée pas de doublon. L'historique est lu uniquement après autorisation de la réservation, dans l'ordre date/identifiant croissant, avec noms échappés et auteurs désactivés identifiés. Une panne de lecture affiche une indisponibilité, pas un faux historique vide. Ni la création initiale ni les anciens statuts du seed ne produisent d'événement inventé.

**Vérifications :** `composer check` : 343 tests, 1 711 assertions, PHPStan niveau 8 sans erreur ; compilation et rendu Twig réussis. Les transitions existantes et leurs refus vérifient désormais aussi l'historique ; tests supplémentaires sur confidentialité, ordre, auteur/cible imposés, accès d'un autre utilisateur, relecture des droits et du statut, panne d'écriture/lecture, réessai, mise à jour sans effet et références FK. Schéma et migration testés en mémoire ; Runway exécuté sur une copie de l'ancien schéma puis réexécuté : trois migrations suivies, neuf réservations et neuf lignes conservées, historique conservé après réexécution de l’initialisation. Base neuve et migrations compatibles, historique initial vide ; intégrité et FK correctes. HTTP sur copie : création sans historique fictif, accès non-propriétaire/CSRF refusés, validation gestionnaire, annulation propriétaire avant validation, règles de date et transitions administrateur ; panne puis réessai avec le même formulaire, cinq événements corrects et aucun doublon ; auteur désactivé visible et échappé, table absente signalée. Base du projet inchangée ; serveurs et copies supprimés. Aucun contrôle visuel navigateur ni démonstration humaine déclaré. L'étape reste en cours jusqu'à la relecture du binôme et au contrôle visuel ; les fonctions et contrôles automatisés sont réalisés.

---

## Étape 5 : Tests de sécurité de la partie 1

| Test | Résultat attendu | Résultat constaté |
|---|---|---|
| Jeton de réinitialisation expiré | Refusé avec un message clair | Refus vérifié par AuthControllerTest, 2026-12-14. |
| Jeton de réinitialisation déjà utilisé | Refusé | Réutilisation refusée après premier emploi, AuthControllerTest, 2026-12-14. |
| Demande de réinitialisation pour une adresse inconnue | Même message que pour une adresse connue | Même message vérifié avec expéditeur simulé, AuthControllerTest, 2026-12-14. |
| Plusieurs demandes rapprochées | Limite appliquée | Limite par adresse vérifiée par AuthControllerTest, 2026-12-14. |
| Accès au journal avec un compte non administrateur | Refus (403) | Utilisateur et gestionnaire : 403 en tests unitaires et HTTP sur copie (2026-12-13). Visiteur : redirection vers connexion. |
| Changement de statut non autorisé par un utilisateur | Refus | Validation et passage à effectuée : 409 sans événement ; réservation d'un autre utilisateur : 403. Annulation de sa propre réservation en attente autorisée. Tests unitaires/HTTP sur copie, 2026-12-13. |

**Autres tests réalisés :** partie admin vérifiée : journal inaccessible aux non-administrateurs, historique limité à la réservation autorisée, transactions annulées sur panne d'audit/historique, champs d'auteur et de cible imposés par le serveur, rejouabilité sans doublon et valeurs HTML échappées. Les tests de récupération de compte et de vérification e-mail restent à réaliser côté client ; la partie 1 n'est pas validée globalement.

---

## Étape 6 : Jalon de la partie 1

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [x] `README` à jour (installation, lancement, comptes de démonstration, méthode d'envoi des e-mails)
- [x] `schema.sql` et `seed.sql` à jour
- [ ] Les trois fonctions (mot de passe oublié, vérification de l'e-mail, journal) présentables en démonstration

**Adresse du dernier commit :** `4943c6bfe97b65c6106d7f3e0fe8d22948eaa6f3`

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| Niveau 3.1, étape 4 (historique), 2026-12-13 | Codex | Enregistrer et afficher les changements de statut selon les transitions existantes | 343 tests, 1 711 assertions, PHPStan sans erreur ; schéma/migration, Runway sur copies et HTTP avec contrôles de droits, dates, panne/réessai et rendu Twig | Table/migration, statut et historique transactionnels, lecture chronologique autorisée, CSRF renouvelé et erreurs simples ; tableau des transitions et suivi remplis ; aucune donnée historique inventée |
| Niveau 3.1, étape 3 (consultation), 2026-12-13 | Codex | Regrouper écran administrateur, pagination et filtres du journal | 310 tests, 1 524 assertions, PHPStan sans erreur ; compilation/rendu Twig et HTTP sur copies : rôles, filtres, pages, absence de modification et pannes ; contrôle visuel non exécuté, outil indisponible | Contrôleur et vue audit, route protégée et menu admin ; paramètres validés/préparés, états accessibles et documentation ; relecture/visuel du binôme en attente |
| Niveau 3.1, étape 3 (changements de rôle), 2026-12-13 | Codex | Journaliser les changements de rôle puis vérifier la confidentialité des actions actuelles | 282 tests, 1 379 assertions, PHPStan sans erreur ; transitions, refus, conflits, panne/réessai et contrôle HTTP sur copie ; relecture des quatre méthodes d'audit | Événement account.role_changed, transaction et vérification des droits/rôle précédent à l'écriture ; tests, politique et suivi ; confidentialité et tableau des actions validés pour les quatre événements actuels |
| Niveau 3.1, étape 3 (archivages), 2026-12-13 | Codex | Journaliser les suppressions logiques après les suppressions définitives | 263 tests, 1 245 assertions, PHPStan sans erreur ; contrôle HTTP des six types sur copie avec droits, contraintes, rejeu et panne/réessai | Événement entity.archived, transactions et injection dans les contrôleurs ; règles métier relues dans la transaction ; fixtures et tests ajoutés ; README, sécurité et suivi actualisés |
| Niveau 3.1, étape 3 (suppressions définitives), 2026-12-13 | Codex | Continuer la journalisation par un lot relisible couvrant la corbeille | 219 tests, 855 assertions, PHPStan sans erreur ; six types de cible, auteur de session, refus, rejeu, contraintes et annulation sur panne d'audit ; HTTP sur copie avec conteneur réel | Suppression et événement dans la même transaction, exception d'audit dédiée, contrôles d'erreur et suivi ; archivages encore à faire |
| Niveau 3.1, étape 3 (connexions échouées), 2026-12-13 | Codex | Ajouter le service du journal et brancher une première action sensible | 203 tests, 743 assertions, PHPStan sans erreur ; HTTP réel sur copie : CSRF, comptes connus/inconnus/désactivés, absence de secrets et panne du journal ; base du projet inchangée | Service AuditLogger et injection, branchement des refus de connexion, tests de sécurité, politique d'échec documentée et suivi actualisé |
| Niveau 3.1, étape 3 (stockage), 2026-12-13 | Codex | Continuer le côté admin par un petit lot après le jalon technique niveau 2 | Schéma et migration testés sur bases isolées ; Runway exécuté et relancé ; intégrité/FK et conservation des données vérifiées ; `composer check` : 198 tests, 682 assertions, PHPStan sans erreur ; aucune migration sur la base du projet | Table journal_actions, migration SQLite, tests du stockage, README et suivi ; contrainte de cible facultative corrigée après le premier test ; service d'écriture et écran à venir |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

…

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-13 | Lot admin : historique des statuts | Table, migration, écriture atomique et affichage ; tests sécurité admin, schéma, Twig et HTTP réussis | Relecture/visuel et jalons communs ; corbeille auditée pour les restaurations, alertes | Aucun blocage technique sur les parcours contrôlés ; navigateur non disponible pour un contrôle visuel |
| 2026-12-13 | Lot admin : écran du journal | Consultation administrateur avec pagination et filtres ; tests unitaires, Twig et HTTP réussis | Relecture/visuel de l'écran, historique des statuts, restaurations ; validations communes | Outil de pilotage du navigateur intégré indisponible ; pas de test visuel déclaré |
| 2026-12-13 | Petit lot admin : changements de rôle | Changement effectif et événement atomiques ; conflits/refus/pannes testés ; confidentialité et tableau des quatre actions vérifiés | Écran /admin/journal, pagination et filtres ; restaurations ; validations communes niveau 2 | Aucun blocage identifié sur ce lot ; consultation du journal non livrée |
| 2026-12-13 | Petit lot admin : archivages | Archivages et désactivations journalisés et testés ; annulation sur conflit ou panne du journal | Changements de rôle, écran admin et filtres ; restaurations ; validations communes niveau 2 | Aucun blocage identifié sur les six types contrôlés ; journal complet non livré |
| 2026-12-13 | Petit lot admin : suppressions définitives | Événements avec auteur/cible, transactions et refus vérifiés pour la corbeille | Archivages, restaurations, changements de rôle, écran admin et filtres ; validations communes niveau 2 | Aucun blocage identifié sur ce périmètre ; journal complet non livré |
| 2026-12-13 | Petit lot admin : connexions échouées | Service du journal, première action branchée et vérifiée en tests unitaires/HTTP | Suppressions, changements de rôle, écran admin et filtres ; validations communes niveau 2 | Aucun blocage technique sur ce lot ; journal complet non livré |
| 2026-12-13 | Petit lot admin : stockage du journal | Schéma, migration SQLite, contraintes et conservation de l'historique testés | Service d'enregistrement, branchement des actions, écran admin et filtres ; validations communes niveau 2 | Aucun blocage technique sur le stockage vérifié ; journal complet non livré |

---

## Répartition du travail pour la partie 1

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | … |
| Membre 2 (ETU 2) | … |

---

## Bilan de la partie 1

**Points réussis :** …

**Difficultés principales :** …

**Notion de sécurité mieux comprise après cette partie, expliquée avec les mots du binôme :** …

**Points à reprendre avec l'enseignant :** …

**Contrôle complémentaire du 2026-12-14 :** les fonctions client de récupération et vérification e-mail sont maintenant intégrées et testées avec un expéditeur simulé. `AuthControllerTest` couvre jeton haché, expiration, usage unique, message uniforme, limite de demandes et compte non vérifié ; `ProfileControllerTest` vérifie la conservation de l’ancienne adresse jusqu’à confirmation et le refus de modification de rôle. Le renvoi de vérification est présent dans le contrôleur. L’envoi SMTP vers une boîte réelle et la démonstration commune ne sont pas déclarés validés. Les mentions antérieures « reste à réaliser côté client » décrivent les séances avant intégration.

**Nettoyage du 2026-12-14 :** tests PHPUnit, captures et documents de travail séparés retirés à la demande de l’utilisateur. Les références historiques aux tests ne décrivent plus une suite livrée ; `composer check` exécute désormais PHPStan seul. Les informations encore utiles sont regroupées dans le [README](../README.md). Les maquettes sources et le schéma métier sont conservés.
