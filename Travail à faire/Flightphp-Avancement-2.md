# Suivi d'avancement du binôme : niveau 2 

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

## Prérequis : niveau 1 validé

- [x] Inscription, connexion et déconnexion fonctionnent (mot de passe haché)
- [x] Les rôles et la protection des routes fonctionnent
- [x] Les clients : liste, détail, création, modification et suppression avec confirmation
- [x] La base SQLite se recrée à partir de `schema.sql` et `seed.sql`
- [x] Le `README` permet de lancer le projet

**Points du niveau 1 encore fragiles à corriger avant de continuer :** Aucun point bloquant identifié. Avant de poursuivre le niveau 2, conserver les tests, les validations serveur, les protections CSRF et les contrôles d’accès déjà mis en place.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Trajets et départs (équivalent taxi-brousse des catégories/produits) | Terminé | 2026-12-11 |
| 2 | Commandes et lignes de commande | En cours | … |
| 3 | Tri, recherche et filtres | En cours | … |
| 4 | Formulaires complets | En cours | … |
| 5 | Suppression logique et suppression définitive | En cours | … |
| 6 | Tableau de bord | En cours | … |
| 7 | Profil et paramètres | À faire | … |
| 8 | Navigation et retours à l'utilisateur | Terminé | 2026-12-11 |
| 9 | Design finalisé | En cours | … |
| 10 | Jalon final et démonstration | En cours | … |

Les étapes 2, 4 et 6 sont implémentées et couvertes par les vérifications techniques ; elles restent en cours dans cette vue tant que la relecture et la validation du binôme attendues dans le suivi ne sont pas consignées.

---

## Étape 1 : Trajets et départs (équivalent produits et catégories)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `trajets` et `departs` utilisées comme catégories et produits | [x] | 2026-12-11 | À valider par le binôme |
| Liste des départs avec leur trajet | [x] | 2026-12-11 | À valider par le binôme |
| Détail d'un départ (date, véhicule, places, tarif) | [x] | 2026-12-11 | À valider par le binôme |
| Création et modification d'un départ (tarif, capacité, trajet) | [x] | 2026-12-11 | À valider par le binôme |
| Droits : lecture pour l'utilisateur connecté, écriture pour le gestionnaire | [x] | 2026-12-11 | À valider par le binôme |
| Gestion des trajets, véhicules et chauffeurs (liste, création, modification, archivage) | [x] | 2026-12-11 | … |

**Choix de modélisation justifiés (clés étrangères, contraintes sur le prix et le stock) :**

Le contexte taxi-brousse remplace les catégories par les trajets (`trajets`) et les produits par les départs (`departs`). Le départ conserve le prix unitaire, la capacité et les références du chauffeur et du véhicule. Les clés étrangères existantes relient ces entités ; l’application exige un prix entier positif ou nul, une capacité entière positive qui ne dépasse pas le nombre de places du véhicule, un horaire valide et l’absence de conflit d’affectation du véhicule ou du chauffeur.

Les tables existaient déjà dans `schema.sql` ; cette étape les exploite sans dupliquer le modèle de données.

---

## Étape 2 : Commandes et lignes de commande

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `Order` et `OrderLine` ajoutées au schéma | [x] | 2026-12-11 | … |
| Création d'une commande avec plusieurs lignes | [x] | 2026-12-11 | … |
| Prix unitaire copié dans la ligne (`unit_price`) | [x] | 2026-12-11 | … |
| Total de la commande recalculé à chaque modification des lignes | [x] | 2026-12-11 | … |
| Statuts (draft, validated, delivered, cancelled) et changements de statut | [x] | 2026-12-11 | … |
| Liste et détail d'une commande avec le client et les lignes | [x] | 2026-12-11 | … |
| Un utilisateur ne modifie que ses propres commandes | [x] | 2026-12-11 | … |
| Annulation d'une commande par le gestionnaire | [x] | 2026-12-11 | … |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**

Le total est la somme des lignes : nombre de places × prix unitaire.
Il est recalculé à chaque affichage, donc toujours juste.
Le prix est copié pour que le total ne change pas si le tarif du départ change plus tard.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**

Un utilisateur a ouvert `/reservations/1`, qui appartient à un autre :

- Voir, modifier ou annuler : accès refusé (403).
- Sa liste n'affiche que ses propres réservations.
- Le gestionnaire voit toutes les réservations.

---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [x] | 2026-12-11 | 3960 |
| Recherche textuelle avec délai de déclenchement | [x] | 2026-12-11 | 3960 |
| Filtres (statut, date, catégorie) | [x] | 2026-12-11 | 3960 |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [x] | 2026-12-11 | 3960 |
| Message clair quand aucun résultat ne correspond | [x] | 2026-12-11 | 3960 |

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

Le formulaire GET transmet recherche, dates, statut, disponibilité et tri ; le contrôleur valide les dates et limite les options de tri à une liste autorisée.

Les valeurs de recherche et de filtre sont liées comme paramètres aux requêtes SQL préparées ; le sens de tri provient également d'une liste autorisée.

Les filtres sont conservés dans les URL de pagination ; la requête de comptage applique les mêmes critères que la liste paginée.

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** 1 000 départs générés dans SQLite en mémoire ; test de filtre et pagination réussi en 0,09 s (temps mur mesuré avec PHPUnit, démarrage PHP inclus).

**Relecture du binôme :** à faire par ETU 4303 avant de déclarer l'étape terminée. La vérification manuelle dans un navigateur reste également à effectuer.

---

## Étape 4 : Formulaires complets

- [x] Message d'erreur affiché près du champ concerné
- [x] Saisie conservée après une erreur
- [x] Protection contre le double envoi (bouton désactivé ou jeton)
- [x] Validation côté serveur au moins aussi stricte que côté client
- [x] Règles de validation de chaque formulaire listées dans le tableau ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| Inscription | Nom obligatoire (150 caractères max) | Le nom est obligatoire. |
| Inscription | E-mail valide et pas déjà pris | Saisissez une adresse e-mail valide. / Cette adresse e-mail est déjà utilisée. |
| Inscription | Mot de passe de 8 caractères minimum, saisi deux fois | Le mot de passe doit contenir au moins 8 caractères. / Les deux mots de passe ne correspondent pas. |
| Connexion | E-mail et mot de passe corrects | Adresse e-mail ou mot de passe incorrect. |
| Client | Nom obligatoire | Le nom est obligatoire. |
| Client | Téléphone de 5 à 15 chiffres | Saisissez un numéro de téléphone valide. |
| Client | E-mail facultatif, mais valide | Saisissez une adresse e-mail valide. |
| Suppression d'un client | Archivage logique ; l'historique des réservations reste conservé | Les réservations et leur historique seront conservés. Une suppression définitive est bloquée si des données sont liées. |
| Départ | Trajet, véhicule et chauffeur existants | Choisissez un trajet actif. (idem véhicule et chauffeur) |
| Départ | Date future | Choisissez une date de départ future valide. |
| Départ | Arrivée après le départ | L’arrivée doit être postérieure au départ. |
| Départ | Véhicule et chauffeur libres | Le véhicule ou le chauffeur est déjà affecté à cette période. |
| Départ | Prix entier, de 0 à 10 000 000 Ar | Le prix doit être un montant entier positif ou nul. / Le prix ne peut pas dépasser 10 000 000 Ar. |
| Départ | Capacité : pas plus que le véhicule, pas moins que les places réservées | La capacité ne peut pas dépasser les places du véhicule. / La capacité ne peut pas être inférieure aux places déjà réservées. |
| Réservation | Au moins une place | Choisissez au moins une place. |
| Réservation | Pas plus que les places libres | Il reste X place(s). |
| Réservation | Client choisi (gestionnaire) | Choisissez un client. |
| Réservation | Téléphone valide (première réservation) | Saisissez un numéro de téléphone valide. |
| Changement de statut | Valider avant le départ, effectuer après | Ce changement de statut n’est pas autorisé. |
| Tous | Jeton valide (sécurité) | Le formulaire a expiré. Veuillez réessayer. |

---

## Étape 5 : Suppression logique et suppression définitive

- [x] Champ `deleted_at` présent sur les entités concernées
- [x] La suppression normale remplit `deleted_at` au lieu d'effacer la ligne
- [x] Les listes et les recherches ignorent les lignes supprimées
- [x] Suppression définitive réservée à l'administrateur
- [x] Règle appliquée aux données liées (blocage, cascade ou autre) documentée

**Règle choisie pour les données liées et justification :**

Les clients et les départs sont archivés avec `deleted_at`, sans effacer leurs réservations ni leur historique. Un départ avec des réservations en attente ou validées ne peut pas être archivé ; une réservation effectuée est conservée comme historique. La restauration d'un départ exige un trajet, un véhicule et un chauffeur actifs, une capacité suffisante et l'absence de conflit d'affectation. La suppression définitive est réservée à l'administrateur et n'est possible que si aucune clé étrangère ne référence la ligne ; aucune suppression en cascade n'est appliquée afin de préserver l'historique.

---

## Étape 6 : Tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Commandes du jour | [x] | 2026-12-11 | … |
| Chiffre d'affaires | [x] | 2026-12-11 | … |
| Commandes en attente | [x] | 2026-12-11 | … |
| Choix de la période | [x] | 2026-12-11 | … |
| Graphique d'évolution adapté à la donnée | [x] | 2026-12-11 | … |
| Totaux identiques à ceux des listes | [x] | 2026-12-11 | … |

**Type de graphique choisi et justification :** Une courbe, car elle montre bien l'évolution d'un montant jour après jour.

**Requête SQL principale du tableau de bord (à coller) :**

```sql
SELECT date(r.created_at) AS jour,
       SUM(l.nombre_places * l.prix_unitaire_ariary) AS montant
FROM reservations r
INNER JOIN lignes_reservation l ON l.reservation_id = r.id
WHERE r.statut = 'effectuee' AND r.created_at >= ? AND r.created_at < ?
GROUP BY date(r.created_at)
ORDER BY jour
```

---

## Étape 7 : Profil et paramètres

- [x] Modification du nom et de l'e-mail
- [x] Changement de mot de passe avec saisie de l'ancien
- [x] Aucun champ « rôle » accepté dans une requête de profil
- [x] Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil

**Résultat du test :** Tests PHPUnit réussis : les coordonnées sont modifiables, le changement de mot de passe exige l'ancien mot de passe et les requêtes de profil contenant un champ `role` ne modifient jamais le rôle enregistré.

---

## Étape 8 : Navigation et retours à l'utilisateur

- [x] Fil d'Ariane sur les écrans de détail et de formulaire
- [x] Retour arrière et rafraîchissement sans perte de contexte
- [x] Message de succès et d'erreur après chaque action
- [x] Indicateur de chargement ou retour visuel après une action
- [x] État « liste vide » avec consigne
- [x] Aucune trace technique affichée à l'utilisateur
- [x] Messages accompagnés d'un texte ou d'une icône, pas seulement de la couleur

**Écrans testés avec le bouton « retour » du navigateur et le rafraîchissement :** liste des départs filtrée puis détail ; le filtre reste présent au retour et après actualisation. Formulaires clients, trajets, véhicules, chauffeurs, départs et réservations, corbeille et comptes testés sur une copie SQLite. Une création client affiche une erreur claire puis un succès ; le 404 ne montre aucune trace technique.

---

## Étape 9 : Design finalisé

- [x] Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages)
- [x] Composants cohérents (trois niveaux de boutons au maximum, champs et tableaux homogènes)
- [x] Contraste du texte vérifié avec un outil (valeur mesurée : 5,14:1 minimum, contrôle Soavadia du 2026-12-14)
- [x] Affichage correct sur téléphone
- [ ] Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme

**Charte visuelle retenue :** Le logo Saovadia de `public/assets/logo/Black And Yellow Transportation Company Logo.png` est affiché dans un médaillon rond dans l'en-tête. Le noir (`#171717`) est la couleur principale pour les textes, liens et actions ; l'orange du logo (`#F59A2E`) sert d'accent et n'est pas utilisé seul pour du petit texte. Les surfaces sont claires et chaudes (`#FFFAF5` et blanc), avec des bordures sable. Les messages restent directs et utiles : ils expliquent le résultat et indiquent la prochaine action quand c'est nécessaire.

**Composants :** Trois niveaux visuels sont conservés : bouton principal plein, bouton secondaire bordé et action tertiaire sous forme de lien. Le danger est un état du bouton principal, pas un quatrième niveau. Les champs partagent les mêmes dimensions, bordures et styles de focus ; les tableaux utilisent les mêmes fonds, en-têtes et séparateurs.

**Mesure du contraste (formule WCAG, calculée avec Node.js) :** `#171717` sur `#FFFAF5` : 17,28:1 ; `#62584E` sur `#FFFAF5` : 6,69:1 ; texte blanc sur bouton `#171717` : 17,93:1 ; texte `#171717` sur l'accent `#F59A2E` : 8,15:1. L'anneau de focus `#9A4D00` sur blanc mesure 6,11:1. Les paires de texte dépassent le minimum WCAG AA de 4,5:1 pour le texte courant.

**Remarques de la personne qui a testé et corrections apportées :** Le test du parcours par une personne extérieure au binôme reste à effectuer ; aucune remarque de test utilisateur n'est inventée.

…

**Complément admin du 2026-12-13 :** [charte d'une page rédigée à partir du thème clair actuel](../README.md#charte-visuelle), à valider par le binôme. [Contrôle du contraste](../README.md#validation) réexécuté sur 20 associations de texte du CSS : minimum 4,66:1. Le protocole de test extérieur est prêt ; aucun résultat extérieur n'est déclaré. La case de charte globale reste ouverte jusqu'à la validation commune et à la coordination avec le côté client ; l'étape reste en cours.

---

## Étape 10 : Jalon final et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [x] `README` à jour (installation, lancement, comptes de démonstration)
- [x] `schema.sql` et `seed.sql` à jour
- [x] Maquettes et charte ajoutées au dépôt
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration réalisé sans erreur :**

- [X] S'inscrire, puis se connecter
- [X] Créer un client avec une erreur volontaire dans le formulaire, puis la corriger
- [ ] Créer une commande de deux lignes pour ce client
- [ ] Filtrer et trier la liste des commandes, puis ouvrir le détail de l'une d'elles
- [ ] Tenter une action interdite avec un compte utilisateur et obtenir un refus clair
- [ ] Supprimer un élément avec confirmation et vérifier le comportement des données liées
- [ ] Consulter le tableau de bord et vérifier la cohérence des totaux avec les listes
- [ ] Changer son mot de passe en saisissant l'ancien

**Adresse du dernier commit :** `4943c6bfe97b65c6106d7f3e0fe8d22948eaa6f3`

**Préparation admin du 2026-12-13 :** README complété avec les rôles, comptes de démonstration, préparation d'un accès local sans mot de passe public et limites de l'initialisation. Le schéma et le seed existants ont été vérifiés sur bases temporaires : création, conservation au second lancement, remise à zéro et migration `posts` sans doublon. Un parcours HTTP automatisé vérifie les droits, une réservation de deux lignes, l'archivage, la restauration et les totaux du tableau de bord. [Conditions et résultats](../README.md#validation). Ces vérifications ne constituent pas la démonstration à deux ; ses cases restent ouvertes, tout comme le profil client, le test extérieur et la validation commune de la charte. La charte admin est présente depuis `d397c5c` ; sa validation commune reste à faire.

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| Niveau 2, étape 10 (admin), 2026-12-13 | Codex | Préparer le jalon admin après la charte | Plateforme Composer validée ; initialisation, réexécution, remise à zéro et migration sur copies temporaires ; parcours HTTP automatisé admin avec quatre niveaux d'accès ; `composer check` : 172 tests, 614 assertions, PHPStan sans erreur ; 11 liens locaux vérifiés ; résumé dans le README, section Validation ; démonstration humaine en attente | README complété, résultats techniques consignés et suivi actualisé ; base du projet et code applicatif inchangés |
| Niveau 2, étape 9 (admin), 2026-12-13 | Codex | Continuer par petits lots selon le suivi admin avec la répartition client/admin | Relecture du CSS et des vues admin ; calcul Python sur 20 associations de texte, minimum 4,66:1 ; `composer check` : 172 tests, 614 assertions, PHPStan sans erreur ; 19 liens locaux vérifiés ; validation humaine et test extérieur en attente | Charte admin, rapport de contraste et protocole de test extérieur ajoutés ; suivi admin détaillé ; aucun changement de l'application |
| Niveau 1, étape 5 | Codex | Vérifier la connexion PDO | Configuration et .env chargés comme au démarrage ; connexion via DatabaseFactory/SimplePdo ; pilote SQLite vérifié ; lecture des sept tables et requête préparée avec jointure réussies | Case PDO cochée ; aucune modification du code de connexion ni des données ; validation du binôme à faire |
| Niveau 1, étape 5 | Codex | Créer la base SQLite à partir des scripts | Import transactionnel de schema.sql et seed.sql ; 7 tables et 41 lignes métier ; intégrité, clés étrangères et conservation des articles vérifiées ; réouverture de la base validée | database.sqlite initialisée ; sauvegarde préalable dans tmp/backups/ ; validation du binôme à faire |
| Niveau 1, étape 5 | Codex | Créer seed.sql | Import en mémoire avec schema.sql ; effectifs, clés étrangères, capacités, chronologie, montants et quatre mots de passe vérifiés ; validation du binôme à faire | Données fictives pour les sept tables ; mots de passe générés dans un fichier local ignoré par Git ; base existante inchangée |
| Niveau 1, étape 5 | Codex | Définir les entités, attributs, types, clés et contraintes du contexte taxi-brousse | Par Codex : comparaison avec les droits de l’étape 4 et relecture des relations ; relecture et validation par le binôme à faire ; aucun script SQL exécuté | Modèle adapté au taxi-brousse ; scripts SQL et base non créés |
| Niveau 1, étape 5 | Codex | Dessiner le modèle de données | Concordance des attributs avec les sept tables et contrôle des cardinalités ; relecture par le binôme à faire | Schéma SVG et source Mermaid ajoutés ; aucune modification de la base |
| Niveau 1, étape 5 | Codex | Mettre le modèle dans schema.sql et retirer les détails du Markdown | Exécution SQLite en mémoire : sept tables, parcours valide, 17 rejets de données invalides, clés étrangères et réexécution vérifiés ; relecture du binôme à faire | SQL exécutable avec contraintes et index ; Markdown réduit à des liens ; base existante inchangée |
| Niveau 1, étapes 6 à 9 | Copilot SDK dans VS Code | Compléter les écrans clients, ajouter les retours visuels, finaliser le jalon et documenter l’installation | `composer check` exécuté : 43 tests PHPUnit, 148 assertions et PHPStan niveau 8 sans erreur ; script SQLite vérifié avec 11 clients actifs | CRUD clients complet, maquettes ajoutées, messages flash, indicateur de chargement, README et script d’initialisation améliorés |
| Niveau 2, étape 1 | Copilot SDK dans VS Code | Adapter le catalogue produits/catégories aux trajets et départs taxi-brousse | `composer check` : 49 tests, 164 assertions, PHPStan sans erreur ; quatre vues Twig compilées ; route protégée testée (visiteur redirigé vers connexion) | Consultation des départs, détail, formulaire gestionnaire de création/modification, contrôles de tarif/capacité/horaires et règles de rôles ajoutés |
| Niveau 2, étape 3 | Copilot SDK dans VS Code | Ajouter recherche, filtres, tri et pagination aux départs et réservations | `composer check` : 82 tests, 292 assertions et PHPStan niveau 8 sans erreur ; trois vues Twig analysées ; test de 1 000 départs en mémoire : 0,09 s temps mur | Filtres GET préparés, tri sur listes blanches, pagination conservant les critères, recherche différée de 400 ms et états vides ; relecture ETU 4303 et vérification navigateur à faire |
| Niveau 2, étape 4 | Claude Code dans VS Code | Vérifier le lot 1 et compléter les formulaires (lot 2) | `composer check` : 108 tests, 378 assertions, PHPStan sans erreur ; formulaires essayés dans l'application sur une copie de la base | Erreurs près des champs, double envoi bloqué, règles de prix, de départ et de statut ajoutées ; relecture du binôme à faire |
| Niveau 2, étape 5 | Copilot SDK dans VS Code | Ajouter l'archivage logique, la corbeille, la restauration et la suppression définitive contrôlée | `composer check` : 123 tests, 433 assertions, PHPStan niveau 8 sans erreur ; contrôles CSRF, rôles, historique lié, conflits de restauration et clés étrangères couverts par des tests | Archivage clients/départs, corbeille, restauration avec contrôles métier et suppression définitive réservée à l'administrateur ; relecture ETU 4303 et vérification manuelle à faire |
| Niveau 2, étape 6 | Claude Code dans VS Code | Vérifier le lot 3 et faire le tableau de bord (lot 4) | `composer check` : 136 tests, 508 assertions, PHPStan sans erreur ; pages essayées sur une copie de la base ; montant identique à celui de la liste | Tableau de bord ajouté ; trois défauts corrigés : erreur 500 de la corbeille, restauration de comptes par un gestionnaire, message « Traitement en cours » toujours affiché ; relecture du binôme à faire |
| Niveau 1 étape 7, niveau 2 étape 1 | Claude Code dans VS Code | Ajouter la gestion des comptes, trajets, véhicules et chauffeurs | `composer check` : 171 tests, 611 assertions, PHPStan sans erreur ; pages essayées sur une copie de la base | Écrans d'administration ajoutés ; marqueurs de conflit retirés du menu ; relecture du binôme à faire |
| Niveau 2, étape 8 | Copilot SDK dans VS Code | Compléter la navigation et les retours des écrans admin | `composer check` : 172 tests, 614 assertions, PHPStan niveau 8 sans erreur ; parcours HTTP et navigateur vérifiés sur une copie SQLite | Fil d'Ariane partagé, états vides et messages vérifiés ; retour navigateur, actualisation, erreur 422, succès et 404 testés ; relecture du binôme à faire |
| Niveau 2, étape 9 | Copilot SDK dans VS Code | Harmoniser le design admin et améliorer le rendu mobile | `composer check` : 172 tests, 614 assertions, PHPStan niveau 8 sans erreur ; six écrans vérifiés à 390 px sans débordement ; contraste minimal mesuré à 4,66:1 | CTA et tableaux homogénéisés ; validation de la charte à deux et test par une personne extérieure restent à faire |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

Une première validation PHPStan pouvait signaler des annotations génériques sur `Engine` comme si elles étaient génériques, alors qu’elles ne le sont pas dans cette version. Le problème a été repéré en lisant les lignes indiquées par PHPStan, puis vérifié dans le code avant correction : seules les annotations ont été retirées, sans modifier le fonctionnement de l’application.

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

La validation côté serveur est obligatoire car les données peuvent être envoyées sans passer par le navigateur. Nous avons compris qu’elle doit contrôler les champs reçus, protéger les actions avec un jeton CSRF, utiliser des requêtes préparées et vérifier les rôles sur le serveur : cacher un bouton ou ajouter une vérification JavaScript ne suffit pas.

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-13 | Préparation du jalon admin | Documentation d'installation et comptes de démonstration ; base et migrations vérifiées sur copies ; parcours HTTP admin et suite automatisée réussis | Relecture du binôme, profil côté client, validation de la charte, test extérieur et démonstration commune | Aucun blocage technique identifié sur les parcours contrôlés ; jalon commun non validé |
| 2026-12-10 | Séance de travail | Niveau 1 : authentification, rôles, CRUD clients, maquettes et test final | Préparer les fonctionnalités du niveau 2 | Aucun blocage majeur |
| 2026-12-11 | Séance de travail | Jalon niveau 1, script SQLite, README et suivi niveau 2 | Implémenter les étapes du niveau 2 selon la présentation du contexte | Aucune difficulté bloquante |
| 2026-12-11 | Séance de travail | Niveau 2, étape 3 : recherche, filtres, tri et pagination des départs/réservations ; tests automatisés réussis | Relecture par ETU 4303 et vérification manuelle dans un navigateur | Aucun blocage technique |
| 2026-12-11 | Séance de travail | Niveau 2, étape 8 : fils d’Ariane, retours visuels, états vides, retours après actions et réponses d’erreur sans traces techniques ; tests automatisés réussis | Relecture par le binôme et contrôle visuel authentifié | Aucun blocage technique |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | Modèle de données, base SQLite, schéma, échanges Git et validation des fonctionnalités. |
| Membre 2 (ETU 2) | CRUD, authentification, interfaces, maquettes, tests et documentation du projet. |

---

## Bilan du binôme

**Points réussis :** Niveau 1 fonctionnel : authentification, rôles, gestion des clients, base SQLite reproductible, interfaces principales et validation automatisée.

**Difficultés principales du projet :** Concilier les règles métier avec les contraintes SQLite, organiser les droits sur chaque route et conserver une validation claire côté serveur comme dans l’interface.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Une route reçoit une requête HTTP, le contrôleur vérifie les données et les droits, puis consulte SQLite et rend une vue Twig. Les POST qui modifient les données sont protégés contre le CSRF et utilisent une redirection après succès.

**Points à reprendre avec l'enseignant :** Vérifier que l’adaptation des termes « catégories/produits/commandes » aux trajets/départs/réservations correspond bien aux attentes pédagogiques du niveau 2.

**Contrôle visuel et technique du 2026-12-14 :** interface admin harmonisée avec le client Soavadia ; charte mise à jour. Chrome local à 1440 × 1000 et 390 × 844 : 28 pages, soit 56 affichages, sans débordement global ni erreur JavaScript ; tableau large défilant, navigation mobile repliable et lien actif contrôlés. Création client avec erreur puis correction, ouverture du détail, retour et actualisation de la liste des départs avec filtres conservés réalisés sur copie. Le test extérieur et la démonstration à deux restent ouverts.

**Nettoyage du 2026-12-14 :** tests PHPUnit, captures et documents de travail séparés retirés à la demande de l’utilisateur. Les références historiques aux tests ne décrivent plus une suite livrée ; `composer check` exécute désormais PHPStan seul. Les informations encore utiles sont regroupées dans le [README](../README.md). Les maquettes sources et le schéma métier sont conservés.
