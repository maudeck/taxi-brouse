# Suivi d'avancement du binôme

> Contrôle du 2026-12-14 : voir [synthèse du contrôle](../README.md#validation). Ce bilan distingue les preuves techniques actuelles des déclarations historiques et validations humaines encore ouvertes.

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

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

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | À faire | … |
| 2 | Environnement installé | À faire | … |
| 3 | Premier « Hello » avec Flight | À faire | … |
| 4 | Cahier des charges lu et note de recherche commencée | À faire | … |
| 5 | Modèle de données et base SQLite | À faire | … |
| 6 | Première entité de bout en bout (clients) | En cours | … |
| 7 | Authentification et rôles | À faire | … |
| 8 | Maquettes et retours visuels | À faire | … |
| 9 | Jalon de fin de séance | Terminé | 2026-12-11 |

---

## Étape 1 : Organisation du binôme

- [X] Contexte et nom du projet choisis
- [X] Dépôt Git partagé créé, les deux membres y ont accès
- [X] `.gitignore` en place (au minimum `vendor/`)
- [X] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :** …

**Difficultés rencontrées :** …

---

## Étape 2 : Environnement

- [X] PHP installé (version : …)
- [X] Composer installé (version : …)
- [X] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [X] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** …

---

## Étape 3 : Premier « Hello » avec Flight

- [X] FlightPHP installé
- [X] Une première route répond dans le navigateur
- [X] Choix de départ : minimal / squelette (barrer la mention inutile)
- [X] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

…

---

## Étape 4 : Cahier des charges et note de recherche

- [X] Cahier des charges lu par les deux membres
- [X] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [X] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| Voir la page d'accueil, les trajets et les horaires | Accueil seulement | Oui | Oui | Oui |
| Voir le détail d'un départ (places libres, prix) | Non | Oui | Oui | Oui |
| S'inscrire / se connecter | Oui | Non (déjà connecté) | Non | Non |
| Se déconnecter | Non | Oui | Oui | Oui |
| Modifier son profil et son mot de passe | Non | Oui | Oui | Oui |
| Réserver une ou plusieurs places | Non | Oui | Oui (pour un client au guichet) | Oui |
| Voir ses propres réservations | Non | Oui | Oui | Oui |
| Modifier ou annuler sa propre réservation (avant validation) | Non | Oui | Oui | Oui |
| Voir les réservations de tous les voyageurs | Non | Non | Oui | Oui |
| Valider, annuler ou marquer une réservation comme effectuée | Non | Non | Oui | Oui |
| Créer, modifier un trajet ou une ligne (ex. Tana – Antsirabe) | Non | Non | Oui | Oui |
| Créer, modifier un départ (date, heure, véhicule, prix, places) | Non | Non | Oui | Oui |
| Gérer les véhicules et les chauffeurs | Non | Non | Oui | Oui |
| Lister, créer, modifier les clients | Non | Non | Oui | Oui |
| Supprimer (logiquement) un trajet, un départ ou un client | Non | Non | Oui | Oui |
| Suppression définitive de données | Non | Non | Non | Oui |
| Voir le tableau de bord (réservations du jour, recettes) | Non | Non | Oui | Oui |
| Gérer les comptes et changer le rôle d'un utilisateur | Non | Non | Non | Oui |

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Comment stocker un mot de passe en sécurité ? | Le mot de passe n'est jamais enregistré en clair. On le transforme avec `password_hash()` (bcrypt ou argon2), qui ajoute un sel automatiquement, et on le vérifie à la connexion avec `password_verify()`. Le hachage est à sens unique : même si la base fuit, les mots de passe ne sont pas lisibles. | php.net, `password_hash` ; OWASP Password Storage Cheat Sheet |
| Session ou jeton : quelle différence ? | Avec une session, le serveur garde l'état de connexion et le navigateur ne conserve qu'un identifiant dans un cookie. Avec un jeton (JWT), les informations sont dans le jeton signé, stocké côté client, et il est plus difficile à révoquer. Nous choisissons la session PHP : plus simple avec Flight, et révocable à la déconnexion. | php.net, Sessions ; OWASP Session Management Cheat Sheet |
| Authentification et autorisation : quelle différence ? Où vérifier les droits ? | L'authentification vérifie qui est la personne (connexion). L'autorisation vérifie ce qu'elle a le droit de faire (rôle, propriété des données). Les droits se vérifient côté serveur sur chaque route : masquer un bouton ne protège rien. | OWASP Authorization Cheat Sheet |
| Que désigne une route ? Comment traiter une adresse inexistante ? | Une route associe une méthode HTTP et une adresse à une fonction, par exemple `Flight::route('GET /departs/@id', ...)`. Pour une adresse inconnue, Flight appelle le gestionnaire `notFound`, qui affiche une page 404 claire avec un lien de retour. | Documentation officielle de FlightPHP (Routing, Error Handling) |
| Pagination côté client ou côté serveur ? | Côté serveur dès que les données grossissent : la requête ne renvoie que la page demandée avec `LIMIT` et `OFFSET`, plus un `COUNT` pour le nombre de pages. Côté client, il faudrait charger toutes les lignes avant de découper, ce qui devient inutilisable avec 100 000 lignes. | Documentation SQLite, clause `LIMIT` |
| Comment trier et filtrer sans tout charger ? | Le tri et le filtre se font dans la requête SQL avec `ORDER BY` et `WHERE`, combinés à `LIMIT`. Les valeurs saisies passent par des requêtes préparées. Le nom de la colonne de tri ne peut pas être préparé : on le compare à une liste blanche. | Documentation SQLite ; OWASP SQL Injection Prevention Cheat Sheet |
| En quoi consiste le problème N+1 ? | On fait 1 requête pour la liste puis 1 requête de plus par ligne pour les données liées (par exemple le client de chaque réservation), soit N+1 requêtes. On l'évite avec un `JOIN` ou une seule requête `IN (...)` qui récupère tout d'un coup. | Documentation Laravel, Eloquent Relationships (Eager Loading) |
| Comment réagir à un identifiant inexistant ? | Si la requête ne renvoie aucune ligne, on ne plante pas et on n'affiche pas d'erreur technique : on répond par une page 404 avec un message clair. Pour une réservation d'un autre agent, la réponse est un refus (403 ou 404). | Documentation FlightPHP ; MDN, codes de statut HTTP |
| Où valider les données ? | Le client valide pour le confort de l'utilisateur, le serveur pour la sécurité, car une requête peut être envoyée sans passer par le formulaire. La validation serveur est donc obligatoire et au moins aussi stricte que celle du client. | OWASP Input Validation Cheat Sheet ; MDN, validation des formulaires |
| Comment éviter le double envoi ? | On désactive le bouton dès le clic, on ajoute un jeton à usage unique dans le formulaire que le serveur vérifie, et on redirige après le POST (Post/Redirect/Get) pour qu'un rafraîchissement ne renvoie pas le formulaire. | MDN, `<form>` ; OWASP CSRF Prevention Cheat Sheet |
| Suppression logique ou définitive ? Que devient une donnée liée ? | La suppression logique remplit `deleted_at` au lieu d'effacer la ligne, ce qui permet de restaurer. La suppression définitive est réservée à l'administrateur. Pour les données liées, on bloque la suppression d'un client qui a des réservations (`RESTRICT`). Dans SQLite, il faut activer `PRAGMA foreign_keys = ON`. | Documentation SQLite, Foreign Key Support |
| Quels indicateurs pour ce métier ? | Trois au maximum, avec leur période : réservations du jour, recettes de la période choisie, réservations en attente de validation. Le taux de remplissage des départs est une option. Les totaux doivent être identiques à ceux des listes. | Cahier des charges et support « Besoins fondamentaux », section 8 |
| Quel graphique pour quelle donnée ? | Une courbe pour une évolution dans le temps (recettes par jour), des barres pour comparer des catégories (réservations par trajet). Le camembert ne convient qu'à peu de parts. | Financial Times, Visual Vocabulary |
| Quelles modifications demandent une vérification supplémentaire ? | Le changement de mot de passe exige l'ancien mot de passe, et le changement d'e-mail demande une confirmation. Le rôle ne peut jamais être modifié depuis le profil : le serveur ignore tout champ « rôle ». | OWASP Authentication Cheat Sheet |
| Quels états prévoir pour chaque écran ? Comment présenter une erreur sans détail technique ? | Quatre états : chargement, succès, erreur, vide. L'erreur s'affiche avec un message simple et une action possible, et le détail technique va dans un journal côté serveur. Chaque message est accompagné d'un texte ou d'une icône, pas seulement de la couleur. | OWASP Error Handling Cheat Sheet ; WCAG 2.2, critère 1.4.1 |

---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [x] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [x] Fichier `schema.sql` écrit
- [x] Fichier `seed.sql` avec des données de démonstration
- [x] Base SQLite créée à partir des scripts
- [x] Connexion PDO fonctionnelle


**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**

Le modèle et ses contraintes sont définis dans [schema.sql](../schema.sql).

Schéma visuel : [image SVG](schema-modele.svg) et [source Mermaid](schema-modele.mmd).

**Difficultés rencontrées :** …

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [x] | 2026-12-08 | 3960 |
| Pagination | [x] | 2026-12-08 | 3960 |
| Détail | [x] | 2026-12-10 | 4303 |
| Page 404 pour un identifiant inexistant | [x] | 2026-12-10 | 3960 |
| Formulaire de création avec validation côté serveur | [x] | 2026-12-08 | 4303 |
| Modification | [x] | 2026-12-10 | 4303 |
| Suppression avec confirmation | [x] | 2026-12-10 | 3960 |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

La liste exclut les clients supprimés logiquement et utilise une pagination côté serveur (`COUNT`, `LIMIT`, `OFFSET`). Les écrans de détail et de modification chargent uniquement les clients actifs ; un identifiant inexistant ou supprimé affiche une page 404. La création et la modification valident côté serveur le nom, le téléphone et l’adresse e-mail facultative ; les requêtes SQL utilisent des paramètres préparés. Un jeton CSRF protège les formulaires qui modifient les données et les POST réussis utilisent une redirection Post/Redirect/Get. La suppression demande confirmation et est logique (`deleted_at`) ; elle est refusée lorsqu’une réservation référence le client.

---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [x] | 2026-12-10 | … |
| Connexion avec mot de passe haché | [x] | 2026-12-10 | … |
| Déconnexion | [x] | 2026-12-10 | … |
| Protection des pages selon le rôle | [x] | 2026-12-10 | … |
| Contrôle des droits sur chaque route | [x] | 2026-12-10 | … |
| Gestion des comptes et des rôles (administrateur) | [x] | 2026-12-11 | … |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

Nous avons tapé `/clients/1` puis `/clients/2` directement dans l'adresse :

- Visiteur : renvoyé vers la page de connexion.
- Utilisateur : accès refusé (403).
- Gestionnaire et administrateur : la page s'affiche.

---

## Étape 8 : Maquettes et retours visuels

- [x] Croquis ou maquettes des écrans principaux ajoutés au dépôt (dans le dossier travail a faire))
- [x] Messages de succès et d'erreur présents
- [x] État « liste vide » présent
- [x] Indicateur de chargement ou retour après une action

**Décisions de design prises (couleurs, polices, composants) :**

La maquette utilise le thème sombre actuel : fond `#0f1419`, cartes `#1a2332`, texte clair `#e7ecf3` et bleu d’action `#3d8bfd`. La police est la police système sans dépendance externe (`system-ui, Segoe UI, sans-serif`). Les composants principaux sont des cartes, des tableaux, des formulaires avec libellés associés, des boutons et des messages avec `role="status"` ou `role="alert"`. Les erreurs sont en rouge, les succès en vert et les textes secondaires sont gris. Le bouton soumis est désactivé pendant l’envoi et affiche « Traitement en cours… » ; après un POST réussi, une redirection (Post/Redirect/Get) affiche un message flash de succès. Une liste sans client actif affiche son état vide.

---

## Étape 9 : Jalon de fin de séance

- [x] Dépôt Git propre, avec un historique de commits lisible
- [x] `README` expliquant comment installer et lancer le projet
- [x] Base SQLite créée par script
- [x] Liste des clients affichée depuis la base

**Vérification finale :**

Le dépôt contient un historique organisé par fonctionnalités et documentation. Le `README.md` explique l’installation, la création de la base et le lancement avec `composer start`. `scripts/init_database.php` crée ou réinitialise `database.sqlite`, applique `schema.sql`, puis importe `seed.sql` uniquement si la table des clients est vide. Les données sont vérifiées depuis l’écran `/clients`, qui affiche les clients actifs lus directement dans SQLite.

**Adresse du dernier commit :** `4943c6bfe97b65c6106d7f3e0fe8d22948eaa6f3`

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-10 | Non notée | Installation, première route, clients et rôles | Finir les écrans et vérifier les accès | Pas de blocage important |
| 2026-12-11 | Non notée | Base SQLite, données de test, maquettes et README | Relire le projet et préparer la suite | Durée de séance non notée |
| 2026-12-14 | Non notée | Suivi complété avec l'aide d'une IA | Relire et confirmer les contributions à deux | Durées non notées |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (Maude) | Modèle de données, base SQLite, schéma et échanges Git |
| Membre 2 (Miranto) | Écrans admin, authentification, maquettes et documentation |

---

## Bilan du binôme

**Points réussis :** On a réussi à faire une application qui affiche et gère les clients.

**Difficultés principales du projet :** Comprendre les rôles et faire fonctionner les données avec SQLite.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Une route reçoit la demande. Le contrôleur vérifie les données et utilise la base. Ensuite, une page est affichée.

**Points à reprendre avec l'enseignant :** Vérifier que les rôles et les droits correspondent bien aux consignes.

**Nettoyage du 2026-12-14 :** tests PHPUnit, captures et documents de travail séparés retirés à la demande de l’utilisateur. Les références historiques aux tests ne décrivent plus une suite livrée ; `composer check` exécute désormais PHPStan seul. Les informations encore utiles sont regroupées dans le [README](../README.md). Les maquettes sources et le schéma métier sont conservés.
