# Suivi d'avancement du binôme : niveau 3, partie 2 (confort et robustesse)

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | … |
| ETU 1 (numéro étudiant du membre 1) | … |
| Membre 2 (nom, prénom) | … |
| ETU 2 (numéro étudiant du membre 2) | … |
| Contexte choisi (gargote, papeterie, autre) | … |
| Nom du projet | … |
| Adresse du dépôt Git | … |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Prérequis : niveau 3, partie 1 validée

- [ ] Mot de passe oublié fonctionnel (jeton expirant et à usage unique)
- [ ] Vérification de l'adresse e-mail fonctionnelle
- [ ] Journal des actions sensibles consultable par l'administrateur
- [ ] Historique des changements de statut visible dans le détail d'une commande
- [ ] Les tests de sécurité de la partie 1 sont réussis

**Points de la partie 1 encore fragiles à corriger avant de continuer :** les fonctions admin du journal et de l'historique sont implémentées et testées ; leur relecture par le binôme et le contrôle visuel restent ouverts. Réinitialisation de mot de passe, vérification e-mail et démonstration commune relèvent du travail partagé avec le côté client. Le présent lot complète la corbeille admin existante ; il ne déclare pas les prérequis ni le jalon commun validés.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Corbeille et restauration | En cours | … |
| 2 | Alertes du tableau de bord | À faire | … |
| 3 | Préférences de l'utilisateur | À faire | … |
| 4 | Gestion de la perte de connexion | À faire | … |
| 5 | Contrôle qualité final | À faire | … |
| 6 | Jalon final du niveau 3 et démonstration | À faire | … |

---

## Étape 1 : Corbeille et restauration

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Écran de la corbeille (éléments dont `deleted_at` est rempli) | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Restauration d'un élément | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Suppression définitive depuis la corbeille, réservée à l'administrateur | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Restauration et suppression définitive écrites dans le journal | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Règle appliquée aux données liées lors d'une restauration | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |

**Acquis des lots admin du 2026-12-13 :** la corbeille, les restaurations et les suppressions définitives existaient déjà. Les suppressions définitives ont été journalisées dans la partie 3.1 ; ce lot ajoute `entity.restored` pour les restaurations de clients, trajets, départs, véhicules, chauffeurs et comptes. La modification et l'événement partagent une transaction. Auteur de session, action fixe et cible de route contrôlée ; aucun champ d'audit soumis n'est utilisé. Les comptes restent réservés à l'administrateur et le rôle actif de l'auteur est revérifié au moment de l'écriture. Une panne du journal annule la restauration (503), un conflit métier annule la transaction (409), une mise à jour sans effet ne produit pas d'événement. Le CSRF est conservé sur erreur et renouvelé après succès. Le nouvel événement est lisible et filtrable dans le journal administrateur. Aucune nouvelle migration pour ce lot ; base locale inchangée. L'étape reste en cours tant que la question du vidage automatique et la relecture commune restent ouvertes.

**Vérifications du lot restauration :** `composer check` : 368 tests, 1 951 assertions, PHPStan niveau 8 sans erreur ; compilation et rendu Twig réussis. Tests des six types, auteurs/cibles imposés, absence de secrets, panne du journal avec retour arrière puis réessai avec le même formulaire, refus de droits/CSRF, changement de rôle avant écriture, rejeu, mise à jour sans effet, dépendances et capacité du départ. Un déclencheur de test modifiant une dépendance pendant l'écriture vérifie que le contrôle s'effectue avant validation et annule toutes les modifications en conflit. HTTP sur copie temporaire avec le conteneur réel : visiteur/utilisateur refusés, comptes interdits au gestionnaire, CSRF invalide et dépendance refusés, panne 503 sans détail technique puis réessai réussi, six restaurations et six événements exacts, rejeu sans doublon, filtre du journal et clés étrangères valides. Base du projet inchangée ; serveur et copie supprimés. Aucun contrôle visuel navigateur ni démonstration humaine déclaré.

**Règle retenue pour les données liées (exemple : restaurer un client restaure-t-il ses commandes ?) et justification :**

Restauration de l'élément seul, sans cascade : les réservations, lignes et historiques liés sont conservés et ne changent pas de statut. Restaurer un trajet, véhicule ou chauffeur ne réactive pas automatiquement ses départs. Un départ exige d'abord un trajet, un véhicule et un chauffeur actifs, assez de capacité pour ses réservations non annulées et aucune affectation programmée chevauchante du véhicule ou du chauffeur. Ces vérifications ont lieu dans la transaction d'écriture ; un conflit laisse le départ archivé sans événement. Cette règle préserve l'historique et évite de remettre en service implicitement des ressources ou réservations archivées.

**Question à trancher et réponse du binôme : faut-il vider la corbeille automatiquement après un certain délai ? Pourquoi ?**

À décider par le binôme. Aucun vidage automatique n'est actuellement implémenté ; seule la suppression explicite par un administrateur est disponible et les données liées peuvent la bloquer.

---

## Étape 2 : Alertes du tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Alerte de stock bas, avec un seuil défini | [ ] | … | … |
| Alerte de commandes en retard | [ ] | … | … |
| Alertes affichées avec un texte et une icône, pas la couleur seule | [ ] | … | … |
| Lien de chaque alerte vers la liste filtrée correspondante | [ ] | … | … |
| Calcul des alertes réalisé côté base de données | [ ] | … | … |

**Définitions retenues :**

- Seuil de stock bas (valeur fixe ou propre à chaque produit) : …
- Critère d'une commande en retard : …

**Requête SQL de l'alerte de stock bas (à coller) :**

```sql
…
```

---

## Étape 3 : Préférences de l'utilisateur

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table des préférences (par exemple `UserPreference`) ajoutée au schéma | [ ] | … | … |
| Choix de la langue (au moins deux langues pour les libellés principaux) | [ ] | … | … |
| Activation et désactivation des notifications | [ ] | … | … |
| Préférences enregistrées côté serveur | [ ] | … | … |
| Préférences retrouvées après déconnexion puis connexion depuis un autre navigateur | [ ] | … | … |

**Organisation retenue pour les textes traduits (fichiers de langue, tableau, autre) et justification :**

…

---

## Étape 4 : Gestion de la perte de connexion

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Message clair lorsqu'une requête échoue faute de réseau | [ ] | … | … |
| Saisie du formulaire conservée après l'échec | [ ] | … | … |
| Bouton pour réessayer | [ ] | … | … |
| Détection de l'état en ligne ou hors ligne | [ ] | … | … |
| Aucun doublon créé lorsque l'utilisateur réessaie | [ ] | … | … |

**Méthode du test (par exemple coupure du réseau dans les outils du navigateur) et résultat :**

…

**Explication en 3 lignes : pourquoi un nouvel essai peut créer un doublon et comment l'éviter :**

…

---

## Étape 5 : Contrôle qualité final

- [ ] Aucun secret (mot de passe, clé, identifiant de messagerie) dans le dépôt Git
- [ ] Droits vérifiés sur chaque route, y compris les nouvelles (corbeille, journal, préférences)
- [ ] Base SQLite recréée de zéro à partir des scripts, sans erreur
- [ ] Parcours principaux relus par le binôme sur téléphone et sur ordinateur
- [ ] Liste des fonctions non terminées, avec leur état, rédigée dans le `README`
- [ ] (Optionnel) Tests automatisés sur les parcours critiques

**Faiblesses connues du projet, expliquées honnêtement :** …

---

## Étape 6 : Jalon final du niveau 3 et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` à jour (installation, lancement, comptes de démonstration)
- [ ] `schema.sql` et `seed.sql` à jour
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration du niveau 3 réalisé sans erreur :**

- [ ] Demander la réinitialisation d'un mot de passe et suivre le lien reçu
- [ ] Vérifier une adresse e-mail à l'inscription
- [ ] Changer le statut d'une commande et consulter son historique
- [ ] Supprimer un élément, le retrouver dans la corbeille, puis le restaurer
- [ ] Montrer une alerte de stock bas et suivre son lien vers la liste filtrée
- [ ] Changer la langue et vérifier qu'elle est conservée après reconnexion
- [ ] Consulter le journal en tant qu'administrateur et y retrouver les actions précédentes
- [ ] Simuler une perte de connexion pendant un envoi de formulaire

**Adresse du dernier commit : …**

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| 1 — Restaurations journalisées | Codex | Continuer le prochain lot admin selon Todo-admin | Relecture, PHPUnit, PHPStan, Twig et parcours HTTP sur copie | Écriture transactionnelle, contrôle des dépendances sous verrou et du rôle actuel, réessai sans doublon, filtre et documentation ; relecture humaine encore à faire |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

…

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

…

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-13 | Non mesurée | Restauration/réactivation journalisée, filtre, vérifications automatisées et documentation | Décider du vidage automatique, relire à deux ; puis définir les alertes | Jalons communs et fonctions client non validés par ce lot |

---

## Répartition du travail pour la partie 2

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | … |
| Membre 2 (ETU 2) | … |

---

## Bilan final du projet

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Évolution de la façon de travailler avec l'IA entre le niveau 1 et le niveau 3 :** …

**Points à reprendre avec l'enseignant :** …
