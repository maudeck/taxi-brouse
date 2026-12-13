# Charte visuelle des écrans admin

Version du 2026-12-13 — proposition documentée à partir de l'interface existante, à valider par le binôme. Périmètre : gestionnaire et administrateur ; le parcours client reste suivi par le binôme.

## Identité et couleurs

La marque est « Taxi-brousse », affichée en texte dans l'en-tête ; aucun logo graphique supplémentaire n'est introduit. Le thème admin actuel est clair. Sa référence technique est [app.css](../public/assets/css/app.css).

| Usage | Couleur |
|---|---|
| Fond de page / carte / surface secondaire | `#f4f7fb` / `#ffffff` / `#eef3fa` |
| Texte principal / secondaire | `#0f1f3a` / `#5b6b85` |
| Action et liens / survol | `#1f5fd1` / `#174ba8` |
| Accent ponctuel | `#f5b942` — décoration, sans porter seul une information |
| Danger / survol | `#c62839` / `#a51f2f` |
| Succès : texte / fond | `#14532d` / `#e7f6ee` |
| Erreur : texte / fond | `#8a1c2b` / `#fdecee` |
| Avertissement : texte / fond | `#7a4b00` / `#fff4e0` |

## Typographie et composants

- Texte et formulaires : police système (`system-ui`, puis les polices de repli du CSS), taille de base `1rem`, interligne `1.55`. Titres et marque : Georgia, puis serif.
- Trois styles de boutons : principal bleu, secondaire clair, danger rouge. Les liens servent à naviguer ; les boutons soumettent une action. Les actions d'archivage, de désactivation et de suppression définitive passent par leur écran de confirmation.
- Cartes blanches à coins arrondis ; tableaux avec en-têtes sur fond secondaire, libellés de colonnes explicites et actions nommées. Les tableaux larges défilent dans leur conteneur.
- Champs avec libellé associé ; erreurs près du champ, saisie conservée après erreur et indication accessible de l'erreur. Le fil d'Ariane relie formulaires et détails à leur liste.

## Messages et navigation

Ton direct, poli et concret : « Client créé avec succès. », « Choisissez un trajet actif. ». Préciser la conséquence avant une action destructive. Une liste vide explique quoi faire ensuite. Les messages de succès et d'erreur sont textuels et utilisent `role="status"` ou `role="alert"` ; la couleur seule ne suffit pas.

Pendant l'envoi, désactiver le bouton et afficher « Traitement en cours… ». Après succès, rediriger et afficher le résultat. Les détails SQL et les traces techniques restent hors des messages destinés à l'utilisateur.

## Téléphone et lisibilité

À `768px` et moins, la navigation se replie au-dessus du contenu et les cartes passent sur une colonne. Les boutons ont une hauteur minimale de `44px`. Les tableaux et le graphique peuvent défiler horizontalement dans leur conteneur. Conserver un focus visible au clavier et respecter la préférence de réduction des animations.

Le contrôle du 2026-12-13 donne un contraste minimal de **4,66:1 sur les 20 associations de texte mesurées**. Le détail, les limites du contrôle et le protocole de test extérieur figurent dans [Controles-design-admin.md](Controles-design-admin.md). La validation commune et le test extérieur restent à effectuer.
