<?php
declare(strict_types=1);

$vendorAutoload=dirname(__DIR__).'/vendor/autoload.php';
if (is_file($vendorAutoload)) require_once $vendorAutoload;

spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'Edaps\\')) return;
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 6)) . '.php';
    if (is_file($file)) require $file;
});

function env_value(string $key, ?string $default = null): ?string {
    static $values = null;
    if ($values === null) {
        $values = [];
        $file = dirname(__DIR__) . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) continue;
                [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
                $values[trim($name)] = trim($value, " \t\n\r\0\x0B\"'");
            }
        }
    }
    return getenv($key) !== false ? (string)getenv($key) : ($values[$key] ?? $default);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $host = env_value('DB_HOST', '127.0.0.1');
    $port = env_value('DB_PORT', '3306');
    $name = env_value('DB_NAME', 'marvace_store_dev');
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", env_value('DB_USER', 'root'), env_value('DB_PASS', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function e(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

