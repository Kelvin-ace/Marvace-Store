<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = db();
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
foreach (glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [] as $path) {
    $name = basename($path);
    $check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE name = ?');
    $check->execute([$name]);
    if ($check->fetchColumn()) { echo "skip {$name}\n"; continue; }
    $statements = array_filter(array_map('trim', explode(';', (string)file_get_contents($path))));
    foreach ($statements as $statement) $pdo->exec($statement);
    $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
    echo "applied {$name}\n";
}
