# Vérification des cases Flightphp et de l’interface admin

Contrôle du 2026-12-14, après intégration de `dev` dans `dev-admin`. Périmètre : refonte admin et vérification des cases des quatre fichiers Flightphp, y compris les fonctions client intégrées. Aucune validation du binôme ou d’une personne extérieure n’est inventée.

## Résultat

Les fonctions admin existantes sont opérationnelles sur la base de démonstration : comptes/rôles, clients, trajets, départs, véhicules, chauffeurs, réservations et sièges, statuts, corbeille, journaux, historique et alertes. Le profil et la sécurité du compte côté client sont intégrés et passent leurs tests. **Toutes les cases du projet ne sont pas terminées** : préférences de langue/notifications et gestion de perte réseau restent absentes ; test extérieur, démonstrations, relectures communes et rédaction finale restent à effectuer.

La nouvelle interface reprend le logo et la palette actuels Soavadia (crème/blanc, noir, orange), les cartes arrondies et la hiérarchie des maquettes. Les anciens SVG bleu nuit sont des références de composition, pas les couleurs actuelles du client. La charte admin a été corrigée : elle indiquait encore le thème bleu clair d’une version précédente.

## Preuves et limites

- `composer check` : **431 tests, 2 302 assertions**, PHPStan niveau 8 sans erreur. Les dépréciations préexistantes du test de migration et l’avertissement de version de PHPStan ne font pas échouer les contrôles.
- Chrome local : **28 pages × deux tailles = 56 affichages**, à 1440 × 1000 et 390 × 844. Codes 200 attendus, pas d’erreur JavaScript ni débordement global de page. Menu mobile, page active, tableaux défilants et séparation du client vérifiés. Un débordement du tableau des comptes a été corrigé.
- **37 contrôles de droits répertoriés**, dont 19 routes POST admin, plus les refus visiteur/gestionnaire correspondants. Visiteur vers connexion, utilisateur refusé aux pages/actions de gestion, gestionnaire refusé à l’administration. Les POST de contrôle utilisent un CSRF invalide ; les mutations réussies et leurs refus sont couverts par les suites de contrôleur.
- Chrome : création d’un client avec téléphone invalide, saisie conservée, correction et création, ouverture du détail ; liste des départs filtrée, détail, retour et actualisation sans perdre les filtres.
- Contraste des textes : **20 associations, minimum 5,14:1**, formule sRGB et valeurs dans `Controles-design-admin.md`. Focus visible, lien d’évitement, dimensions de commandes et tableaux au clavier conservés. Ce contrôle n’est pas un audit exhaustif d’accessibilité.
- Schéma et seed chargés sur les copies des tests. L’intégration du 2026-12-14 a aussi exécuté deux fois les cinq migrations SQLite sur copie de la base admin, sans perte des neuf réservations ; intégrité et clés étrangères valides. Aucune migration supplémentaire pour la refonte.
- Récupération et vérification e-mail : expéditeur **simulé** dans les tests ; aucun message réel envoyé durant ce contrôle. SMTP réel à vérifier avec la configuration locale. Le renvoi de vérification est présent dans le code ; son parcours complet en boîte réelle n’a pas été exécuté.
- La base locale a été sauvegardée et conservée lors de la synchronisation. Le contrôle final a révélé dix tables manquantes : les cinq migrations existantes ont donc été répétées sur une copie de cette base, puis appliquées localement après une seconde sauvegarde privée. Les données des huit tables métier préexistantes sont strictement identiques avant/après ; intégrité et clés étrangères valides. Les contrôles de parcours utilisent des copies temporaires. Aucun commit ni push de la refonte n’est créé.

Captures du rendu contrôlé : [ordinateur](Preuves-admin-2026-12-14/tableau-de-bord-1440.png), [téléphone](Preuves-admin-2026-12-14/tableau-de-bord-390.png).

## Écarts et éléments à terminer

| Point | Constat / suite |
|---|---|
| Préférences (niveau 3.2, étape 3) | Pas de stockage de langue/notifications ni traduction ; laisser les cases ouvertes, côté client. |
| Perte réseau (niveau 3.2, étape 4) | Désactivation des boutons et jetons déjà présents, mais pas de détection hors ligne, conservation/reprise de formulaire après coupure ni bouton réessayer dédié. Le CSRF ne valide pas à lui seul ce lot. |
| E-mails | Fonctions et tests simulés présents ; la réception SMTP réelle dépend des paramètres locaux et n’est pas attestée. |
| Accès visiteur aux départs (niveau 1) | Le tableau des rôles annonçait une lecture publique ; les routes exigent une connexion. Tableau corrigé pour refléter le code. |
| Cases et statuts anciens | Des étapes restent « À faire » ou « En cours » malgré des fonctions cochées. Les cases techniques de sécurité intégrées ont été actualisées ; les jalons communs restent ouverts. Les anciens comptes rendus gardent leur date et ne prouvent pas un nouveau test humain. |
| Modèle visuel de données | Diagramme métier présent, mais à compléter pour les nouvelles tables techniques de sécurité/journal/historique ; le schéma SQL et les migrations font foi. |
| `vendor/` | `.gitignore` contient `vendor/`, mais des fichiers sont déjà suivis par Git. Nettoyage du dépôt à décider séparément ; la présence de l’ignore ne retire pas ces fichiers de l’historique. |
| Secrets / dépôt propre | Audit complet des secrets dans tout l’historique non effectué. Dépôt local volontairement modifié pour ce lot et base locale préexistante modifiée : ne pas déclarer le jalon final « dépôt propre » terminé avant le commit utilisateur. |
| Tests humains | Relecture de la charte/code par le binôme, test extérieur, explications avec vos mots, démonstrations et bilans non remplacés par Chrome/PHPUnit. |

## Correspondance avec les tests

| Fonctions | Preuve principale |
|---|---|
| Authentification, réinitialisation, vérification e-mail | `AuthControllerTest`, `RoleMiddlewareTest` ; jetons hachés, expiration, usage unique, limite de demandes et message uniforme. |
| Profil, mot de passe, changement d’adresse et refus du rôle soumis | `ProfileControllerTest` ; ancienne adresse conservée jusqu’à confirmation. |
| Clients et ressources | `ClientControllerTest`, `ResourceControllerTest`, `DepartureControllerTest` ; validation, dépendances, listes et archivages. |
| Réservations, sièges, transitions et historique | `ReservationControllerTest`, `ReservationStatusHistorySchemaTest` ; propriété, places, statut/audit/historiques/libération atomiques, erreurs et rejouabilité. |
| Comptes, journaux et corbeille | `AccountControllerTest`, `AuditControllerTest`, `ArchiveAuditTest`, `TrashControllerTest`, `AuditLogSchemaTest` ; autorisations, confidentialité et retours arrière. |
| Tableau de bord et alertes | `DashboardControllerTest`, `DashboardAlertsTest` ; seuil 80 %, bornes de temps, compteurs cohérents avec les listes. |
| Interface et sécurité de la navigation | `TemplatesTest`, `AdminNavigationTemplateTest`, `BootstrapHardeningTest`, Chrome ; liens par rôle, nonce CSP, marque et menu mobile. |

## Inventaire de toutes les cases

Chaque case ci-dessous est reprise avec sa ligne dans le fichier source au moment de ce contrôle. « Technique OK » signifie que la fonction est couverte par le code et les contrôles ci-dessus ; « À confirmer » ne devient pas vrai parce que la case source était cochée. Les validations historiques de séance sont distinctes du dépôt actuellement modifié.

### Flightphp-Avancement-1.md

43 cases relues.

| Ligne | Déclaration | Case | Constat |
|---|---|---|---|
| 6 | Cochée | `. | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 42 | Cochée | Contexte et nom du projet choisis | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 43 | Cochée | Dépôt Git partagé créé, les deux membres y ont accès | À confirmer à deux — Déclaration d’organisation/connaissance des membres ; non prouvable par ce contrôle technique. |
| 44 | Cochée | `.gitignore` en place (au minimum `vendor/`) | Présent, réserve — Ignore présent, mais vendor est encore suivi dans Git. |
| 45 | Cochée | Règles de travail écrites (branches, messages de commit) | À confirmer à deux — Déclaration d’organisation/connaissance des membres ; non prouvable par ce contrôle technique. |
| 55 | Cochée | PHP installé (version : …) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 56 | Cochée | Composer installé (version : …) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 57 | Cochée | Extension `pdo_sqlite` présente (vérifiée avec `php -m`) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 58 | Cochée | Environnement identique ou comparable chez les deux membres | À confirmer à deux — Déclaration d’organisation/connaissance des membres ; non prouvable par ce contrôle technique. |
| 66 | Cochée | FlightPHP installé | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 67 | Cochée | Une première route répond dans le navigateur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 68 | Cochée | Choix de départ : minimal / squelette (barrer la mention inutile) | À confirmer à deux — Déclaration d’organisation/connaissance des membres ; non prouvable par ce contrôle technique. |
| 69 | Cochée | Le rôle de chaque dossier ou fichier principal est compris | À confirmer à deux — Déclaration d’organisation/connaissance des membres ; non prouvable par ce contrôle technique. |
| 79 | Cochée | Cahier des charges lu par les deux membres | À confirmer à deux — Déclaration d’organisation/connaissance des membres ; non prouvable par ce contrôle technique. |
| 80 | Cochée | Rôles et droits de chaque rôle définis (tableau ci-dessous) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 81 | Cochée | Réponses aux pistes de recherche commencées | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 130 | Cochée | Attributs, types, clés et contraintes définis pour chaque entité | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 131 | Cochée | Schéma du modèle dessiné (image ou fichier ajouté au dépôt) | Présent, incomplet — Diagramme métier existant, nouvelles tables techniques à reporter. |
| 132 | Cochée | Fichier `schema.sql` écrit | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 133 | Cochée | Fichier `seed.sql` avec des données de démonstration | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |
| 134 | Cochée | Base SQLite créée à partir des scripts | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 135 | Cochée | Connexion PDO fonctionnelle | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 152 | Cochée | Liste | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 153 | Cochée | Pagination | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 154 | Cochée | Détail | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 155 | Cochée | Page 404 pour un identifiant inexistant | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 156 | Cochée | Formulaire de création avec validation côté serveur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 157 | Cochée | Modification | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 158 | Cochée | Suppression avec confirmation | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 170 | Cochée | Inscription | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 171 | Cochée | Connexion avec mot de passe haché | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 172 | Cochée | Déconnexion | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 173 | Cochée | Protection des pages selon le rôle | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 174 | Cochée | Contrôle des droits sur chaque route | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 175 | Cochée | Gestion des comptes et des rôles (administrateur) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 189 | Cochée | Croquis ou maquettes des écrans principaux ajoutés au dépôt (dans le dossier travail a faire)) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 190 | Cochée | Messages de succès et d'erreur présents | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 191 | Cochée | État « liste vide » présent | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 192 | Cochée | Indicateur de chargement ou retour après une action | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 202 | Cochée | Dépôt Git propre, avec un historique de commits lisible | Non acquis actuellement — Lot en cours et base locale préexistante modifiée ; ancien jalon daté conservé. |
| 203 | Cochée | `README` expliquant comment installer et lancer le projet | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 204 | Cochée | Base SQLite créée par script | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 205 | Cochée | Liste des clients affichée depuis la base | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |

### Flightphp-Avancement-2.md

70 cases relues.

| Ligne | Déclaration | Case | Constat |
|---|---|---|---|
| 6 | Cochée | `. | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 27 | Cochée | Inscription, connexion et déconnexion fonctionnent (mot de passe haché) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 28 | Cochée | Les rôles et la protection des routes fonctionnent | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 29 | Cochée | Les clients : liste, détail, création, modification et suppression avec confirmation | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 30 | Cochée | La base SQLite se recrée à partir de `schema.sql` et `seed.sql` | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 31 | Cochée | Le `README` permet de lancer le projet | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 60 | Cochée | Tables `trajets` et `departs` utilisées comme catégories et produits | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 61 | Cochée | Liste des départs avec leur trajet | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 62 | Cochée | Détail d'un départ (date, véhicule, places, tarif) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 63 | Cochée | Création et modification d'un départ (tarif, capacité, trajet) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 64 | Cochée | Droits : lecture pour l'utilisateur connecté, écriture pour le gestionnaire | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 65 | Cochée | Gestion des trajets, véhicules et chauffeurs (liste, création, modification, archivage) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 79 | Cochée | Tables `Order` et `OrderLine` ajoutées au schéma | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 80 | Cochée | Création d'une commande avec plusieurs lignes | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 81 | Cochée | Prix unitaire copié dans la ligne (`unit_price`) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 82 | Cochée | Total de la commande recalculé à chaque modification des lignes | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 83 | Cochée | Statuts (draft, validated, delivered, cancelled) et changements de statut | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 84 | Cochée | Liste et détail d'une commande avec le client et les lignes | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 85 | Cochée | Un utilisateur ne modifie que ses propres commandes | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 86 | Cochée | Annulation d'une commande par le gestionnaire | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 108 | Cochée | Tri par colonne sur l'ensemble des données (côté serveur) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 109 | Cochée | Recherche textuelle avec délai de déclenchement | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 110 | Cochée | Filtres (statut, date, catégorie) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 111 | Cochée | Paramètres de tri, de recherche et de filtre conservés dans l'adresse | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 112 | Cochée | Message clair quand aucun résultat ne correspond | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 130 | Cochée | Message d'erreur affiché près du champ concerné | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 131 | Cochée | Saisie conservée après une erreur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 132 | Cochée | Protection contre le double envoi (bouton désactivé ou jeton) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 133 | Cochée | Validation côté serveur au moins aussi stricte que côté client | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 134 | Cochée | Règles de validation de chaque formulaire listées dans le tableau ci-dessous | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 163 | Cochée | Champ `deleted_at` présent sur les entités concernées | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 164 | Cochée | La suppression normale remplit `deleted_at` au lieu d'effacer la ligne | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 165 | Cochée | Les listes et les recherches ignorent les lignes supprimées | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 166 | Cochée | Suppression définitive réservée à l'administrateur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 167 | Cochée | Règle appliquée aux données liées (blocage, cascade ou autre) documentée | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 179 | Cochée | Commandes du jour | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 180 | Cochée | Chiffre d'affaires | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 181 | Cochée | Commandes en attente | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 182 | Cochée | Choix de la période | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 183 | Cochée | Graphique d'évolution adapté à la donnée | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 184 | Cochée | Totaux identiques à ceux des listes | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 204 | Cochée | Modification du nom et de l'e-mail | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 205 | Cochée | Changement de mot de passe avec saisie de l'ancien | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 206 | Cochée | Aucun champ « rôle » accepté dans une requête de profil | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 207 | Cochée | Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 215 | Cochée | Fil d'Ariane sur les écrans de détail et de formulaire | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 216 | Cochée | Retour arrière et rafraîchissement sans perte de contexte | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 217 | Cochée | Message de succès et d'erreur après chaque action | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 218 | Cochée | Indicateur de chargement ou retour visuel après une action | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 219 | Cochée | État « liste vide » avec consigne | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 220 | Cochée | Aucune trace technique affichée à l'utilisateur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 221 | Cochée | Messages accompagnés d'un texte ou d'une icône, pas seulement de la couleur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 229 | Cochée | Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages) | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 230 | Cochée | Composants cohérents (trois niveaux de boutons au maximum, champs et tableaux homogènes) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 231 | Cochée | Contraste du texte vérifié avec un outil (valeur mesurée : 5,14:1 minimum, contrôle Soavadia du 2026-12-14) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 232 | Cochée | Affichage correct sur téléphone | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 233 | Ouverte | Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |
| 251 | Ouverte | Dépôt Git propre, avec un historique de commits lisible | Non acquis actuellement — Lot en cours et base locale préexistante modifiée ; ancien jalon daté conservé. |
| 252 | Cochée | `README` à jour (installation, lancement, comptes de démonstration) | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 253 | Cochée | `schema.sql` et `seed.sql` à jour | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 254 | Cochée | Maquettes et charte ajoutées au dépôt | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 255 | Ouverte | Note de recherche complète, sources incluses | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |
| 259 | Cochée | S'inscrire, puis se connecter | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 260 | Cochée | Créer un client avec une erreur volontaire dans le formulaire, puis la corriger | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 261 | Ouverte | Créer une commande de deux lignes pour ce client | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 262 | Ouverte | Filtrer et trier la liste des commandes, puis ouvrir le détail de l'une d'elles | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 263 | Ouverte | Tenter une action interdite avec un compte utilisateur et obtenir un refus clair | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 264 | Ouverte | Supprimer un élément avec confirmation et vérifier le comportement des données liées | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 265 | Ouverte | Consulter le tableau de bord et vérifier la cohérence des totaux avec les listes | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 266 | Ouverte | Changer son mot de passe en saisissant l'ancien | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |

### Flightphp-Avancement-3-1.md

34 cases relues.

| Ligne | Déclaration | Case | Constat |
|---|---|---|---|
| 6 | Cochée | `. | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 27 | Cochée | Produits, commandes et lignes de commande fonctionnent, avec le total recalculé | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 28 | Cochée | Tri, recherche et filtres fonctionnent côté serveur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 29 | Cochée | La suppression logique (`deleted_at`) fonctionne | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 30 | Cochée | Le tableau de bord, le profil et les retours à l'utilisateur sont en place | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 31 | Cochée | Le `README` et les scripts `schema.sql` et `seed.sql` sont à jour | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 54 | Cochée | Page de demande de réinitialisation | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 55 | Cochée | Jeton aléatoire stocké avec une date d'expiration | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 56 | Cochée | Lien de réinitialisation envoyé (envoi réel ou simulé) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 57 | Cochée | Page de saisie du nouveau mot de passe | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 58 | Cochée | Jeton à usage unique, invalidé après emploi | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 59 | Cochée | Message identique que le compte existe ou non | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 60 | Cochée | Limite du nombre de demandes par adresse ou par période | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 78 | Cochée | Champ de suivi de la vérification (par exemple `email_verified_at`) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 79 | Cochée | Lien de vérification envoyé à l'inscription | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 80 | Cochée | Renvoi possible du lien | Code présent — resendVerification existe ; réception réelle non testée, expéditeur simulé pour les autres parcours. |
| 81 | Cochée | Accès limité tant que l'adresse n'est pas vérifiée | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 82 | Cochée | Changement d'adresse : nouvelle adresse vérifiée avant remplacement | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 83 | Cochée | Ancienne adresse conservée jusqu'à la confirmation | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 95 | Cochée | Table `AuditLog` ajoutée au schéma | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 96 | Cochée | Connexions échouées enregistrées | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 97 | Cochée | Suppressions (logiques et définitives) enregistrées | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 98 | Cochée | Changements de rôle enregistrés | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 99 | Cochée | Écran `/admin/journal` réservé à l'administrateur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 100 | Cochée | Liste paginée avec filtre par action, utilisateur et date | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 101 | Cochée | Aucune donnée sensible écrite dans le journal (mots de passe, jetons) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 145 | Cochée | Table d'historique (commande, ancien statut, nouveau statut, utilisateur, date) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 146 | Cochée | Enregistrement automatique à chaque changement de statut | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 147 | Cochée | Affichage chronologique dans le détail d'une commande | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 148 | Cochée | Transitions de statut autorisées définies et contrôlées côté serveur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 183 | Ouverte | Dépôt Git propre, avec un historique de commits lisible | Non acquis actuellement — Lot en cours et base locale préexistante modifiée ; ancien jalon daté conservé. |
| 184 | Cochée | `README` à jour (installation, lancement, comptes de démonstration, méthode d'envoi des e-mails) | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 185 | Cochée | `schema.sql` et `seed.sql` à jour | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 186 | Ouverte | Les trois fonctions (mot de passe oublié, vérification de l'e-mail, journal) présentables en démonstration | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |

### Flightphp-Avancement-3-2.md

44 cases relues.

| Ligne | Déclaration | Case | Constat |
|---|---|---|---|
| 6 | Cochée | `. | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 27 | Cochée | Mot de passe oublié fonctionnel (jeton expirant et à usage unique) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 28 | Cochée | Vérification de l'adresse e-mail fonctionnelle | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 29 | Cochée | Journal des actions sensibles consultable par l'administrateur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 30 | Cochée | Historique des changements de statut visible dans le détail d'une commande | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 31 | Cochée | Les tests de sécurité de la partie 1 sont réussis | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 54 | Cochée | Écran de la corbeille (éléments dont `deleted_at` est rempli) | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 55 | Cochée | Restauration d'un élément | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 56 | Cochée | Suppression définitive depuis la corbeille, réservée à l'administrateur | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 57 | Cochée | Restauration et suppression définitive écrites dans le journal | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 58 | Cochée | Règle appliquée aux données liées lors d'une restauration | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 78 | Cochée | Alerte de stock bas, avec un seuil défini | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 79 | Cochée | Alerte de commandes en retard | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 80 | Cochée | Alertes affichées avec un texte et une icône, pas la couleur seule | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 81 | Cochée | Lien de chaque alerte vers la liste filtrée correspondante | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 82 | Cochée | Calcul des alertes réalisé côté base de données | Technique OK — Code et tests de la section ; voir correspondance ci-dessus. |
| 118 | Ouverte | Table des préférences (par exemple `UserPreference`) ajoutée au schéma | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 119 | Ouverte | Choix de la langue (au moins deux langues pour les libellés principaux) | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 120 | Ouverte | Activation et désactivation des notifications | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 121 | Ouverte | Préférences enregistrées côté serveur | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 122 | Ouverte | Préférences retrouvées après déconnexion puis connexion depuis un autre navigateur | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 134 | Ouverte | Message clair lorsqu'une requête échoue faute de réseau | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 135 | Ouverte | Saisie du formulaire conservée après l'échec | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 136 | Ouverte | Bouton pour réessayer | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 137 | Ouverte | Détection de l'état en ligne ou hors ligne | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 138 | Ouverte | Aucun doublon créé lorsque l'utilisateur réessaie | Non implémenté — Préférences et reprise réseau absentes ; ne pas confondre avec les jetons et boutons existants. |
| 152 | Ouverte | Aucun secret (mot de passe, clé, identifiant de messagerie) dans le dépôt Git | Audit restant — Pas de contrôle exhaustif de tout l’historique Git durant ce lot. |
| 153 | Ouverte | Droits vérifiés sur chaque route, y compris les nouvelles (corbeille, journal, préférences) | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |
| 154 | Ouverte | Base SQLite recréée de zéro à partir des scripts, sans erreur | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 155 | Ouverte | Parcours principaux relus par le binôme sur téléphone et sur ordinateur | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |
| 156 | Ouverte | Liste des fonctions non terminées, avec leur état, rédigée dans le `README` | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 157 | Ouverte | (Optionnel) Tests automatisés sur les parcours critiques | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 165 | Ouverte | Dépôt Git propre, avec un historique de commits lisible | Non acquis actuellement — Lot en cours et base locale préexistante modifiée ; ancien jalon daté conservé. |
| 166 | Ouverte | `README` à jour (installation, lancement, comptes de démonstration) | Document présent — Relecture effectuée ; validation commune/notes personnelles restent à votre charge. |
| 167 | Ouverte | `schema.sql` et `seed.sql` à jour | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 168 | Ouverte | Note de recherche complète, sources incluses | À confirmer à deux — Organisation, rédaction ou validation humaine non attestée par les tests. |
| 172 | Ouverte | Demander la réinitialisation d'un mot de passe et suivre le lien reçu | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 173 | Ouverte | Vérifier une adresse e-mail à l'inscription | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 174 | Ouverte | Changer le statut d'une commande et consulter son historique | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 175 | Ouverte | Supprimer un élément, le retrouver dans la corbeille, puis le restaurer | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 176 | Ouverte | Montrer une alerte de stock bas et suivre son lien vers la liste filtrée | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 177 | Ouverte | Changer la langue et vérifier qu'elle est conservée après reconnexion | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 178 | Ouverte | Consulter le journal en tant qu'administrateur et y retrouver les actions précédentes | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |
| 179 | Ouverte | Simuler une perte de connexion pendant un envoi de formulaire | À terminer / confirmer — Case laissée ouverte : aucune preuve de fin déclarée. |

## Comptage de l’inventaire

191 cases examinées. Le comptage ne constitue pas un pourcentage de travail : une validation humaine, une fonction et une simple présence de fichier n’ont pas le même poids.

- Technique OK : 133.
- À confirmer à deux : 13.
- Présent, réserve : 1.
- Présent, incomplet : 1.
- Non acquis actuellement : 4.
- Document présent : 10.
- À terminer / confirmer : 17.
- Code présent : 1.
- Non implémenté : 10.
- Audit restant : 1.
