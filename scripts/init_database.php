<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$databasePath = $root . '/database.sqlite';
$reset = in_array('--reset', $argv, true);

if ($reset && file_exists($databasePath)) {
    if (!unlink($databasePath)) {
        fwrite(STDERR, "Impossible de supprimer la base existante.\n");
        exit(1);
    }
}

if (!file_exists($databasePath)) {
    touch($databasePath);
}

try {
    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("PRAGMA foreign_keys = ON;");
    $pdo->exec(file_get_contents($root . '/schema.sql'));

    $clientCount = (int) $pdo->query('SELECT COUNT(*) FROM clients')->fetchColumn();
    if ($clientCount === 0) {
        $pdo->exec(file_get_contents($root . '/seed.sql'));
    }

    $total = (int) $pdo->query('SELECT COUNT(*) FROM clients WHERE deleted_at IS NULL')->fetchColumn();
    echo "Base SQLite prête : {$total} clients actifs.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Erreur SQLite : ' . $error->getMessage() . "\n");
    exit(1);
}
