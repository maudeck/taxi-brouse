# Charte visuelle des écrans admin

Version du 2026-12-14 — harmonisation avec le client Soavadia demandée par l’utilisateur. Relecture finale par le binôme encore attendue.

## Identité et références

Même marque **Soavadia** et même logo orange/noir que le côté client. La référence actuelle est le site client : fond crème, cartes blanches, accents orange et texte foncé. Les SVG `maquette-reservation-trajet.svg`, `maquette-reservation-place.svg` et `maquettes-clients.svg` servent de référence de composition (cartes arrondies, hiérarchie, états et regroupements) ; leur ancienne palette bleu nuit n’est pas la palette actuelle du client.

Styles communs dans `public/assets/css/app.css`, adaptation de gestion dans `public/assets/css/admin.css`, chargée uniquement pour gestionnaire/administrateur. Le client conserve sa navigation et son habillage.

## Couleurs et typographie

| Usage | Couleur |
|---|---|
| Fond / carte / surface secondaire | `#FFFAF5` / `#FFFFFF` / `#FFF4E7` |
| Texte / texte secondaire | `#171717` / `#62584E` |
| Bouton principal / texte | `#171717` / `#FFFFFF` |
| Accent du logo et repère de navigation | `#F59A2E` — décoration |
| Sélection de navigation | texte `#171717`, fond `#FFF0D8` |
| Danger | `#c62839` |
| Succès / erreur / avertissement | `#14532d` / `#8a1c2b` / `#7a4b00`, avec fonds dédiés |

Texte et formulaires en police système ; titres en Georgia comme le client. Interligne 1,55, texte courant 1rem. Contraste calculé sur 20 associations : **5,14:1 minimum** ; pas de texte blanc sur orange. Détails dans `Controles-design-admin.md`.

## Composants et navigation

Cartes blanches à coins arrondis, en-têtes avec titre, courte description et action principale. Trois niveaux d’actions : principal noir, secondaire clair, danger rouge. Messages polis et concrets, avec texte et états accessibles ; les erreurs restent près des champs et la saisie est conservée. Les actions destructives demandent confirmation et expliquent la conservation des données liées.

Navigation de gestion groupée en « Au quotidien », « Organisation » et « Administration ». Cette dernière n’apparaît que pour l’administrateur. Le rôle affiché sert de repère, les permissions restent contrôlées par le serveur. Page active indiquée par texte renforcé, fond et repère orange. Un lien « Aller au contenu » permet d’éviter la navigation au clavier.

## Téléphone et vérification

Sous 1024px, menu de gestion repliable ; sous 600px, indicateurs et filtres sur une colonne. Boutons d’au moins 44px ; tableaux larges défilants et accessibles au clavier. Focus visible et préférence de réduction des animations conservés.

Chrome local : 28 pages contrôlées à 1440 × 1000 et 390 × 844, sans débordement global. Menu mobile, liens actifs, tableaux, formulaires et retour/actualisation vérifiés. Test extérieur et validation commune à effectuer.
