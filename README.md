# Soavadia

Application de réservation et de gestion de trajets en taxi-brousse, développée avec PHP, FlightPHP et SQLite.

## Prérequis

- PHP 8.1 ou supérieur avec PDO SQLite (`pdo_sqlite`)
- Composer

## Installation

Depuis la racine du projet, exécuter :

```bash
composer install
cp app/config/config_sample.php app/config/config.php
php scripts/init_database.php
```

Le script crée `database.sqlite` à partir de `schema.sql` et charge les données de `seed.sql` lorsque la base ne contient pas encore de clients.
Pour une base existante, appliquer les nouvelles évolutions du schéma avec `php runway migrate` avant de relancer l'application.

## Lancement

```bash
composer start
```

Ouvrir <http://localhost:8000>.

## Comptes de démonstration

`seed.sql` crée ces comptes fictifs :

| Rôle | Adresse de connexion |
|---|---|
| Administrateur | `admin@example.test` |
| Gestionnaire | `gestionnaire@example.test` |
| Utilisateur | `aina@example.test` |
| Utilisateur | `soa@example.test` |

Les mots de passe ne sont volontairement pas enregistrés dans le dépôt : `seed.sql` ne contient que leurs hachages, et un clone ne reçoit pas les mots de passe locaux. Après l'initialisation, définissez un mot de passe local pour le compte à tester avec cette commande :

```bash
php -r '
$emails = ["admin@example.test", "gestionnaire@example.test", "aina@example.test", "soa@example.test"];
$email = trim(readline("Adresse du compte de démonstration : "));
if (!in_array($email, $emails, true)) {
    fwrite(STDERR, "Cette adresse ne fait pas partie des comptes de démonstration.\n");
    exit(1);
}
$password = readline("Nouveau mot de passe local (8 caractères minimum) : ");
if (strlen($password) < 8) {
    fwrite(STDERR, "Le mot de passe doit contenir au moins 8 caractères.\n");
    exit(1);
}
$pdo = new PDO("sqlite:" . __DIR__ . "/database.sqlite");
$statement = $pdo->prepare("UPDATE utilisateurs SET mot_de_passe_hash = ? WHERE email = ?");
$statement->execute([password_hash($password, PASSWORD_DEFAULT), $email]);
if ($statement->rowCount() !== 1) {
    fwrite(STDERR, "Compte introuvable. Vérifiez que la base de démonstration est initialisée.\n");
    exit(1);
}
echo "Mot de passe local défini pour " . $email . ".\n";
'
```

La saisie du mot de passe est visible dans le terminal. Utilisez un mot de passe fictif, réservé à cette démonstration, et ne le réutilisez pas ailleurs.

## Réinitialiser la base

Pour repartir de zéro :

```bash
php scripts/init_database.php --reset
```

**Attention :** cette commande efface `database.sqlite` avant de la recréer.
