# Contrôles du design admin

## Contraste — 2026-12-13

Contrôle exécuté par Codex avec Python 3 à partir des couleurs de [app.css](../public/assets/css/app.css), sans modifier le CSS. Pour chaque composante sRGB normalisée `c` : conversion linéaire `c / 12.92` si `c <= 0.04045`, sinon `((c + 0.055) / 1.055) ** 2.4`. Luminance `L = 0.2126 R + 0.7152 G + 0.0722 B`, puis rapport `(L_claire + 0.05) / (L_sombre + 0.05)`. Une assertion vérifie un rapport d'au moins `4.5` pour chacune des 20 associations ci-dessous ; les nombres affichés sont arrondis à deux décimales.

| Texte / fond | Rapport |
|---|---:|
| Principal `#0f1f3a` / page `#f4f7fb` | 15,30:1 |
| Principal `#0f1f3a` / carte `#ffffff` | 16,44:1 |
| Principal `#0f1f3a` / surface `#eef3fa` | 14,75:1 |
| Secondaire `#5b6b85` / page `#f4f7fb` | 5,03:1 |
| Secondaire `#5b6b85` / carte `#ffffff` | 5,40:1 |
| En-tête `#5b6b85` / tableau `#eef3fa` | 4,85:1 |
| Lien `#1f5fd1` / page `#f4f7fb` | 5,41:1 |
| Lien `#1f5fd1` / carte `#ffffff` | 5,81:1 |
| Badge et navigation survolée `#1f5fd1` / `#e8f0fe` | 5,07:1 |
| Bouton principal `#ffffff` / `#1f5fd1` | 5,81:1 |
| Bouton principal survolé `#ffffff` / `#174ba8` | 8,05:1 |
| Bouton danger `#ffffff` / `#c62839` | 5,58:1 |
| Bouton danger survolé `#ffffff` / `#a51f2f` | 7,40:1 |
| Lien danger `#c62839` / page `#f4f7fb` | 5,19:1 |
| Lien danger `#c62839` / carte `#ffffff` | 5,58:1 |
| Succès `#14532d` / `#e7f6ee` | 8,16:1 |
| Erreur `#8a1c2b` / `#fdecee` | 8,07:1 |
| Erreur de champ `#8a1c2b` / carte `#ffffff` | 9,20:1 |
| Avertissement `#7a4b00` / `#fff4e0` | 6,80:1 |
| Placeholder `#66758f` / champ `#ffffff` | 4,66:1 |

Résultat : les 20 associations mesurées atteignent `4.5:1`, minimum observé `4,66:1`. Ce calcul porte sur les couleurs opaques listées : il ne vérifie ni toutes les superpositions, ni les contrôles désactivés, ni les bordures, ni le focus, ni l'accessibilité complète. Aucun nouveau test navigateur ou utilisateur extérieur n'a été exécuté pour ce lot documentaire. Les essais mobiles antérieurs restent décrits dans le suivi niveau 2.

## Test extérieur à réaliser

Utiliser une copie de la base avec des données fictives. Une personne extérieure au binôme réalise le parcours admin de prise de réservation, sur ordinateur puis sur téléphone si possible. Ne remplir les résultats qu'après observation.

1. Se connecter avec un compte gestionnaire et trouver les clients.
2. Créer un client avec un téléphone invalide, comprendre le message puis corriger.
3. Créer une réservation avec deux départs et vérifier places, prix et total.
4. Retrouver la réservation avec les filtres et ouvrir son détail.
5. Revenir à la liste puis actualiser, en vérifiant les filtres et l'absence de doublon.
6. Ouvrir le tableau de bord et suivre un lien vers la liste correspondante.

| Information à consigner | Résultat |
|---|---|
| Date et personne extérieure (prénom ou pseudonyme) | À renseigner |
| Appareil, navigateur et rôle utilisé | À renseigner |
| Étapes réussies et points de blocage | À renseigner |
| Remarques sur les libellés, la lisibilité et la navigation | À renseigner |
| Corrections apportées et résultat du nouvel essai | À renseigner |

Validation commune de la charte : **en attente**. Test extérieur : **non réalisé pour ce lot**. L'étape 9 reste en cours.
