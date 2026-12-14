# Suivi d'avancement du binôme : niveau 3, partie 2 (confort et robustesse)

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

## Prérequis : niveau 3, partie 1 validée

- [x] Mot de passe oublié fonctionnel (jeton expirant et à usage unique)
- [x] Vérification de l'adresse e-mail fonctionnelle
- [x] Journal des actions sensibles consultable par l'administrateur
- [x] Historique des changements de statut visible dans le détail d'une commande
- [x] Les tests de sécurité de la partie 1 sont réussis

**Points de la partie 1 encore fragiles à corriger avant de continuer :** les fonctions admin du journal et de l'historique sont implémentées et testées ; leur relecture par le binôme et le contrôle visuel restent ouverts. Réinitialisation de mot de passe et vérification e-mail sont intégrées depuis le côté client et contrôlées avec expéditeur simulé ; démonstration commune encore attendue. Le présent lot complète la corbeille admin existante ; il ne déclare pas les prérequis ni le jalon commun validés.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Corbeille et restauration | En cours | … |
| 2 | Alertes du tableau de bord | En cours | … |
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

**Acquis des lots admin du 2026-12-13 :** la corbeille, les restaurations et les suppressions définitives existaient déjà. Les suppressions définitives ont été journalisées dans la partie 3.1 ; le lot restauration ajoute `entity.restored` pour les restaurations de clients, trajets, départs, véhicules, chauffeurs et comptes. La modification et l'événement partagent une transaction. Auteur de session, action fixe et cible de route contrôlée ; aucun champ d'audit soumis n'est utilisé. Les comptes restent réservés à l'administrateur et le rôle actif de l'auteur est revérifié au moment de l'écriture. Une panne du journal annule la restauration (503), un conflit métier annule la transaction (409), une mise à jour sans effet ne produit pas d'événement. Le CSRF est conservé sur erreur et renouvelé après succès. Le nouvel événement est lisible et filtrable dans le journal administrateur. Aucune nouvelle migration pour ce lot ; base locale inchangée. La règle du vidage est maintenant renseignée ci-dessous ; la relecture commune reste ouverte.

**Vérifications du lot restauration :** `composer check` : 368 tests, 1 951 assertions, PHPStan niveau 8 sans erreur ; compilation et rendu Twig réussis. Tests des six types, auteurs/cibles imposés, absence de secrets, panne du journal avec retour arrière puis réessai avec le même formulaire, refus de droits/CSRF, changement de rôle avant écriture, rejeu, mise à jour sans effet, dépendances et capacité du départ. Un déclencheur de test modifiant une dépendance pendant l'écriture vérifie que le contrôle s'effectue avant validation et annule toutes les modifications en conflit. HTTP sur copie temporaire avec le conteneur réel : visiteur/utilisateur refusés, comptes interdits au gestionnaire, CSRF invalide et dépendance refusés, panne 503 sans détail technique puis réessai réussi, six restaurations et six événements exacts, rejeu sans doublon, filtre du journal et clés étrangères valides. Base du projet inchangée ; serveur et copie supprimés. Aucun contrôle visuel navigateur ni démonstration humaine déclaré.

**Règle retenue pour les données liées (exemple : restaurer un client restaure-t-il ses commandes ?) et justification :**

Restauration de l'élément seul, sans cascade : les réservations, lignes et historiques liés sont conservés et ne changent pas de statut. Restaurer un trajet, véhicule ou chauffeur ne réactive pas automatiquement ses départs. Un départ exige d'abord un trajet, un véhicule et un chauffeur actifs, assez de capacité pour ses réservations non annulées et aucune affectation programmée chevauchante du véhicule ou du chauffeur. Ces vérifications ont lieu dans la transaction d'écriture ; un conflit laisse le départ archivé sans événement. Cette règle préserve l'historique et évite de remettre en service implicitement des ressources ou réservations archivées.

**Question à trancher et réponse du binôme : faut-il vider la corbeille automatiquement après un certain délai ? Pourquoi ?**

Non. Règle acceptée par l'utilisateur côté admin le 2026-12-13 : conservation sans limite de durée et suppression manuelle réservée à l'administrateur. Cela permet une restauration ultérieure et préserve les données liées sans purge implicite ; une suppression physique reste refusée si des dépendances l'interdisent. La corbeille affiche cette règle. Relecture par le binôme encore à faire, sans déclaration de validation commune.

---

## Étape 2 : Alertes du tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Alerte de stock bas, avec un seuil défini | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Alerte de commandes en retard | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Alertes affichées avec un texte et une icône, pas la couleur seule | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Lien de chaque alerte vers la liste filtrée correspondante | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |
| Calcul des alertes réalisé côté base de données | [x] | 2026-12-13 | Côté admin (ETU à renseigner) |

**Définitions retenues :**

- Seuil de stock bas (valeur fixe ou propre à chaque produit) : adaptation transport, départ programmé à venir et non archivé, trajet actif, remplissage d'au moins **80 %**, complets inclus. Seuil global documenté dans `TransportAlerts::NEARLY_FULL_PERCENT`. Places des réservations `en_attente`, `validee` et `effectuee` additionnées ; `annulee` exclue. Comparaison entière `100 * places_réservées >= 80 * capacité`, sans arrondi. À l'heure exacte du départ, la règle reste celle de la liste existante (`>= CURRENT_TIMESTAMP`).
- Critère d'une commande en retard : réservation `en_attente` avec au moins une ligne dont le départ non annulé a une heure prévue strictement passée (`< CURRENT_TIMESTAMP`, UTC). Un `EXISTS` compte chaque réservation une fois ; les réservations validées/effectuées/annulées et celles sans ligne sont exclues. Départs et clients archivés restent inclus pour traiter l'historique. Aucun statut n'est changé automatiquement.

Règles acceptées par l'utilisateur côté admin le 2026-12-13 après explication par exemples. Les alertes décrivent la situation actuelle, indépendamment du filtre de période du graphique. Les liens ouvrent `/departs?availability=nearly_full` et `/reservations?attention=late_pending`. Les formulaires et liens de pagination conservent ces critères et permettent de les combiner avec recherche, dates, statut et tri. Une combinaison contradictoire (retard et statut validé) donne une liste vide. Les calculs communs du serveur sont regroupés dans `app/Utils/TransportAlerts.php`.

**Requête SQL de l'alerte de stock bas (à coller) :**

```sql
SELECT COUNT(*) AS total
FROM (
    SELECT d.id
    FROM departs d
    INNER JOIN trajets t ON t.id = d.trajet_id AND t.deleted_at IS NULL
    LEFT JOIN lignes_reservation l ON l.depart_id = d.id
    LEFT JOIN reservations r ON r.id = l.reservation_id
    WHERE d.deleted_at IS NULL AND d.statut = 'programme'
      AND d.date_depart >= CURRENT_TIMESTAMP
    GROUP BY d.id
    HAVING 100 * COALESCE(SUM(CASE
        WHEN r.statut IN ('en_attente', 'validee', 'effectuee')
        THEN l.nombre_places ELSE 0 END), 0) >= 80 * d.capacite
) AS nearly_full_departures;
```

**Vérifications du lot alertes :** 29 nouveaux tests PHPUnit sur les seuils 7/10 et 8/10, les fractions, les complets et surcapacités historiques, les annulations/archivages, l'heure exacte et la seconde suivante, les réservations à plusieurs lignes, les filtres combinés et la pagination, le rendu Twig et les droits du propriétaire. `composer check` : 397 tests, 2 091 assertions ; PHPStan niveau 8 sans erreur. HTTP sur une copie temporaire avec le conteneur réel : visiteur vers connexion, utilisateur refusé au tableau de bord, gestionnaire et administrateur autorisés ; état vide, 13 départs et 12 réservations à traiter malgré plusieurs lignes, changement de période sans modifier les alertes, liens et pagination conservés, paramètres malformés sans erreur SQL, filtre client limité à ses réservations et règle de conservation visible. Consultation sans mutation, clés étrangères valides, base locale inchangée ; serveur et copie supprimés. Aucune migration supplémentaire. Le contrôle visuel navigateur et la relecture commune restent à faire ; les jalons partagés ne sont pas déclarés validés.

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

- [x] On a vérifié que `.env` n'est pas envoyé sur Git.
- [x] On a regardé les droits dans les routes. Les préférences ne sont pas encore faites.
- [x] On a recréé une base SQLite temporaire avec le schéma et les données. Pas d'erreur.
- [ ] Parcours principaux relus par le binôme sur téléphone et sur ordinateur
- [x] Les fonctions qui restent sont notées dans le `README`.
- [ ] (Optionnel) Tests automatisés sur les parcours critiques

**Problèmes qu'on connaît :**

- Les préférences ne sont pas faites.
- Le formulaire ne reprend pas après une coupure réseau.
- On a galéré avec SMTP. Le test Gmail est arrivé, mais pas le lien de réinitialisation.
- Les identifiants restent dans le fichier local `.env`.
- Il n'y a plus de tests PHPUnit dans le projet.

---

## Étape 6 : Jalon final du niveau 3 et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` à jour (installation, lancement, comptes de démonstration)
- [ ] `schema.sql` et `seed.sql` à jour
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration du niveau 3 réalisé sans erreur :**

- [X] Demander la réinitialisation d'un mot de passe et suivre le lien reçu
- [X] Vérifier une adresse e-mail à l'inscription
- [ ] Changer le statut d'une commande et consulter son historique
- [ ] Supprimer un élément, le retrouver dans la corbeille, puis le restaurer
- [ ] Montrer une alerte de stock bas et suivre son lien vers la liste filtrée
- [ ] Changer la langue et vérifier qu'elle est conservée après reconnexion
- [ ] Consulter le journal en tant qu'administrateur et y retrouver les actions précédentes
- [ ] Simuler une perte de connexion pendant un envoi de formulaire

**Adresse du dernier commit :** `4943c6bfe97b65c6106d7f3e0fe8d22948eaa6f3`

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|

|  — Alertes et conservation | Codex | Continuer après acceptation des règles 80 %, attente après départ et corbeille manuelle | Tests aux limites, SQL SQLite, PHPStan, Twig et HTTP sur copie | Critères partagés avec les listes, filtres persistants, texte/icône, conservation documentée ; relecture et contrôle visuel humains encore à faire |
|  — Contrôle qualité | Assistant IA | Vérifier quelques points | Composer, PHPStan et SQLite temporaire | La relecture et le test sur téléphone restent à faire |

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
| 2026-12-13 | Non mesurée | Règles acceptées côté admin ; alertes SQL, liens filtrés, tests et conservation manuelle documentée | Contrôle final des routes admin ; relecture/visuel et démonstration commune | Fonctions client et jalons communs restent ouverts |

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

**Contrôle complémentaire du 2026-12-14 :** corbeille, alertes, journaux et historique revus dans Chrome sur ordinateur/téléphone. Les droits des pages admin existantes et de 19 routes POST ont été contrôlés sur copie, en complément des tests de mutation. Les préférences de langue/notifications et la reprise après perte réseau ne sont pas implémentées et leurs cases restent ouvertes. Les jalons humains ne sont pas validés automatiquement.

**Nettoyage du 2026-12-14 :** tests PHPUnit, captures et documents de travail séparés retirés à la demande de l’utilisateur. Les références historiques aux tests ne décrivent plus une suite livrée ; `composer check` exécute désormais PHPStan seul. Les informations encore utiles sont regroupées dans le [README](../README.md). Les maquettes sources et le schéma métier sont conservés.
