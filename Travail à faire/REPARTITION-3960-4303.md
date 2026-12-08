# Répartition indépendante du projet — ETU 3960 / ETU 4303

## Identité

| Élément | Valeur |
|---|---|
| Membre 1 | maudeck — ETU 3960 |
| Membre 2 | taarriq-69 — ETU 4303 |
| Projet | taxi-brousse |
| Convention | une branche par fonctionnalité, puis revue croisée avant fusion |

Ce document répartit les fonctions encore à réaliser dans les documents [Flightphp-Avancement-1.md](Flightphp-Avancement-1.md) et [Flightphp-Avancement-2.md](Flightphp-Avancement-2.md).

## Règle principale : aucun chevauchement

- Chaque membre travaille dans des dossiers et fichiers dédiés.
- Aucun membre ne modifie les fichiers attribués à l'autre membre.
- Les fichiers transverses sont réservés au membre indiqué dans la colonne « Fichiers propres ».
- L'intégration finale des routes, du menu et des migrations est faite séparément, après revue croisée.
- Une branche doit être à jour avec `main` avant une fusion.
- Chaque commit doit être testé localement avant `push`.

## Adaptation du niveau 2 au contexte taxi-brousse

Le niveau 2 utilise les mots « produits », « catégories », « commandes » et « lignes ». Dans ce projet, ils sont interprétés ainsi :

| Terme du document niveau 2 | Équivalent taxi-brousse |
|---|---|
| Catégorie | Ligne ou trajet |
| Produit | Départ ou véhicule |
| Commande | Réservation |
| Ligne de commande | Ligne de réservation / plusieurs places |
| Prix unitaire | `prix_unitaire_ariary` copié depuis le départ |
| Chiffre d'affaires | Recettes des réservations effectuées, sans assimiler cela à un paiement |

## Répartition globale

| Domaine | ETU 3960 | ETU 4303 |
|---|---|---|
| Niveau 1 | Inscription, connexion, déconnexion, rôles, protection des routes | Liste avancée des clients déjà commencée : détail, 404, modification, suppression confirmée |
| Niveau 2 | Profil, mot de passe, tableau de bord, navigation transversale | Trajets/départs, réservations/lignes, tri/recherche/filtres, suppression logique/définitive |
| Fichiers communs | `app/config/routes.php`, `app/views/layout.twig`, intégration finale | Aucun fichier commun pendant son travail |
| Fichiers propres | Authentification, profil, tableau de bord | Clients restants, trajets/départs, réservations, filtres |

## Travail attribué à l'ETU 3960 — maudeck

### Niveau 1 — Étape 7

- Créer `app/Controller/AuthController.php`.
- Créer `app/views/auth/register.twig` et `app/views/auth/login.twig`.
- Ajouter l'inscription avec `password_hash()`.
- Ajouter la connexion avec `password_verify()`.
- Ajouter la déconnexion et la régénération de l'identifiant de session.
- Créer `app/Middleware/RoleMiddleware.php`.
- Protéger chaque route sensible côté serveur par rôle.
- Ajouter les tests unitaires d'authentification et d'autorisation.
- Ne pas modifier `app/Controller/ClientController.php` ni les vues `app/views/clients/` appartenant déjà à l'ETU 3960 pour la partie liste/création.

### Niveau 2 — Étape 7

- Ajouter la modification du nom et de l'e-mail depuis `ProfileController`.
- Exiger l'ancien mot de passe avant toute modification.
- Refuser tout champ `role` provenant du formulaire ou de la requête.
- Ajouter les tests montrant qu'un utilisateur ne peut pas modifier son propre rôle.

### Niveau 2 — Étape 6

- Créer `app/Controller/DashboardController.php`.
- Ajouter les réservations du jour, les réservations en attente et les recettes par période.
- Créer la requête SQL principale du tableau de bord.
- Ajouter `app/views/dashboard/index.twig` et un graphique adapté, par exemple une courbe pour les recettes journalières.
- Vérifier que les totaux sont identiques aux totaux des listes.

### Niveau 2 — Étape 8

- Modifier uniquement les éléments transverses qui lui sont attribués : navigation du layout, messages de succès, état d'erreur global.
- Ajouter les retours utilisateur après les actions partagées dans l'application.
- Ajouter des tests ou validations manuels pour retour arrière, rafraîchissement et aucune trace technique affichée.

### Fichiers à créer ou modifier par l'ETU 3960

- `app/Controller/AuthController.php`
- `app/Controller/ProfileController.php`
- `app/Controller/DashboardController.php`
- `app/Middleware/RoleMiddleware.php`
- `app/views/auth/*`
- `app/views/profile/*`
- `app/views/dashboard/*`
- `app/config/routes.php` uniquement lors de l'intégration finale
- `app/views/layout.twig` uniquement lors de l'intégration finale
- `tests/Unit/AuthControllerTest.php`
- `tests/Unit/ProfileControllerTest.php`
- `tests/Unit/DashboardControllerTest.php`

### Commits proposés — ETU 3960

```text
feat(auth): implémenter l'inscription avec mot de passe haché
test(auth): valider les erreurs d'inscription
feat(auth): ajouter la connexion et la déconnexion
feat(auth): protéger les routes selon les rôles
feat(profile): modifier le profil avec vérification du mot de passe
feat(dashboard): afficher les indicateurs et la période choisie
test(dashboard): vérifier la cohérence des totaux
feat(ui): centraliser la navigation et les retours utilisateur
chore(docs): mettre à jour la démonstration et les comptes de test
```

## Travail attribué à l'ETU 4303 — taarriq-69

### Niveau 1 — Étape 6 : finir les clients sans modifier la liste/création de l'ETU 3960

- Créer `app/Controller/ClientCrudController.php` pour éviter de modifier le contrôleur déjà livré par l'ETU 3960.
- Ajouter la route du détail dans une fonction d'intégration préparée mais modifiée uniquement par l'ETU 3960.
- Ajouter `app/views/clients/show.twig` pour le détail.
- Ajouter une page 404 claire pour un identifiant inexistant.
- Ajouter `app/views/clients/edit.twig` pour la modification.
- Ajouter `app/views/clients/delete.twig` avec confirmation.
- Implémenter la suppression logique avec `deleted_at`, sans supprimer définitivement.
- Bloquer la suppression logique d'un client ayant des réservations liées.
- Ajouter les tests du détail, du 404, de la modification et de la suppression.

### Niveau 2 — Étape 1 : trajets, départs et véhicules

Interprétation adaptée : « catégories » devient ligne/trajet, « produits » devient véhicule ou départ.

- Créer `app/Controller/TripController.php`.
- Créer `app/Model/Trip.php` ou utiliser `SimplePdo` selon les règles du projet.
- Ajouter `app/views/trips/index.twig`, `show.twig`, `create.twig` et `edit.twig`.
- Ajouter la liste des trajets avec leurs départs.
- Valider ville de départ, ville d'arrivée, durée, date, véhicule, chauffeur, prix et places.
- Appliquer les règles de droit : lecture pour utilisateur, écriture pour gestionnaire.

### Niveau 2 — Étape 2 : réservations et lignes

- Créer `app/Controller/ReservationController.php`.
- Créer les vues de liste, détail et formulaire de réservation.
- Permettre plusieurs places dans une même réservation.
- Copier `prix_place_ariary` dans `prix_unitaire_ariary` lors de la création.
- Recalculer le total à chaque modification des lignes autorisée.
- Gérer les statuts `en_attente`, `validee`, `effectuee`, `annulee`.
- Un utilisateur ne peut modifier que ses propres réservations.
- La modification du statut d'annulation ou de validation reste réservée au gestionnaire.

### Niveau 2 — Étapes 3, 4 et 5

- Ajouter le tri serveur, la recherche textuelle et les filtres dans les contrôleurs propres à cet étudiant.
- Conserver tri, recherche et filtres dans l'adresse.
- Afficher un état « aucun résultat » avec une action de retour.
- Ajouter les erreurs près de chaque champ et conserver les valeurs après erreur.
- Ajouter la protection contre le double envoi dans les formulaires de réservation et de trajet.
- Exclure les lignes avec `deleted_at IS NOT NULL` des listes.
- Réserver toute suppression définitive à l'administrateur dans un mécanisme distinct.
- Documenter le blocage `RESTRICT` des données liées.

### Fichiers à créer ou modifier par l'ETU 4303

- `app/Controller/ClientCrudController.php`
- `app/Controller/TripController.php`
- `app/Controller/ReservationController.php`
- `app/Model/Trip.php`
- `app/Model/Reservation.php`
- `app/views/clients/show.twig`
- `app/views/clients/edit.twig`
- `app/views/clients/delete.twig`
- `app/views/trips/*`
- `app/views/reservations/*`
- `tests/Unit/ClientCrudControllerTest.php`
- `tests/Unit/TripControllerTest.php`
- `tests/Unit/ReservationControllerTest.php`

L'ETU 4303 ne modifie pas `app/Controller/ClientController.php`, `app/config/routes.php`, `app/views/layout.twig` ni les fichiers d'authentification.

### Commits proposés — ETU 4303

```text
feat(clients): ajouter le détail du client et la page 404
feat(clients): permettre la modification d'un client
feat(clients): ajouter la suppression logique avec confirmation
feat(trips): ajouter les trajets, départs et leur liste avec catégorie
feat(trips): créer et modifier un trajet ou un départ
feat(reservations): créer une réservation avec plusieurs lignes
feat(reservations): calculer le total et copier le prix unitaire
feat(reservations): gérer les statuts et les droits de propriété
feat(search): ajouter le tri, la recherche et les filtres serveur
feat(delete): appliquer la suppression logique aux entités concernées
test(reservations): vérifier les droits et les recalculs du total
```

## Ordre d'intégration recommandé

1. L'ETU 3960 finit l'authentification et les rôles sur sa branche.
2. L'ETU 4303 travaille en parallèle sur les contrôleurs, vues et tests qui lui sont attribués.
3. L'ETU 4303 ouvre une première revue sans modifier les fichiers d'intégration communs.
4. L'ETU 3960 fusionne sa branche d'authentification dans `main`.
5. L'ETU 4303 rebase sa branche sur `main` et vérifie que ses tests passent.
6. L'ETU 3960 effectue le commit d'intégration des routes, du menu, des tests transverses et des éventuelles migrations communes.
7. La branche finale est vérifiée avec `composer check` avant le commit de livraison.

## Branches conseillées

```text
3960/auth-roles
3960/profile-dashboard
4303/client-crud
4303/trips-reservations
4303/search-filter-delete
```

Chaque branche doit contenir seulement les fichiers propres à son membre. Les commits d'intégration sont identifiés par le préfixe `integration()` ou `chore(routes):`.

## Vérification croisée minimale

| Test | Responsable du test | Responsable de l'intégration |
|---|---|---|
| Authentification, rôles et droits | 3960 | 3960 |
| Clients : détail, modification, suppression | 4303 | 3960 |
| Trajets/départs | 4303 | 3960 |
| Réservations, plusieurs places, statuts | 4303 | 3960 |
| Tableau de bord et cohérence des totaux | 3960 | 3960 |
| Navigation, listes vides, erreurs | Les deux | 3960 |
| Tests complets et PHPStan | Les deux | 3960 |

## Points à remplir dans les documents d'avancement

Après chaque fonctionnalité terminée :

- Cocher uniquement les lignes réellement terminées dans [Flightphp-Avancement-1.md](Flightphp-Avancement-1.md).
- Cocher uniquement les lignes réellement terminées dans [Flightphp-Avancement-2.md](Flightphp-Avancement-2.md).
- Indiquer `3960` ou `4303` dans la colonne « Réalisé par ».
- Renseigner la date du jour au format `YYYY-MM-DD`.
- Ne pas cocher une fonction dont l'intégration commune n'a pas été testée.

## Commit final attendu

```text
git commit -m "chore: finaliser l'intégration du niveau 1 et du niveau 2"
```
