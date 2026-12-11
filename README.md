# Taxi-brousse

Application de réservation et de gestion de trajets en taxi-brousse, développée avec PHP, FlightPHP et SQLite.

## Prérequis

- PHP 8.1 ou supérieur avec PDO SQLite (`pdo_sqlite`)
- Composer

## Installation et lancement

Depuis la racine du projet, exécuter :

```bash
composer install
cp app/config/config_sample.php app/config/config.php
php scripts/init_database.php
composer start
```

Ouvrir ensuite <http://localhost:8000>.

Le script initialise `database.sqlite` à partir de `schema.sql` et ajoute les données de démonstration depuis `seed.sql` si la base ne contient pas encore de clients.

Pour repartir de zéro, réinitialiser la base puis la recréer :

```bash
php scripts/init_database.php --reset
```

**Attention :** cette commande efface la base SQLite existante avant de la recréer.
