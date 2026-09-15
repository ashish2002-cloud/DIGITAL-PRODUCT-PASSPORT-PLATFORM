<?php
/**
 * Database Connection Manager (PDO)
 * Enforces prepared statements, exception error mode, and transaction support.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function dpp_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }
    return $config;
}

function dpp_db(?array $overrideConfig = null): PDO
{
    static $pdo = null;

    if ($overrideConfig === null && $pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = $overrideConfig ?? dpp_config()['db'];
    $driver = $cfg['driver'] ?? 'mysql';

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($driver === 'sqlite') {
        $path = $cfg['sqlite_path'] ?? 'storage/dpp_local.sqlite';
        if ($path !== ':memory:' && !preg_match('/^[A-Za-z]:\\\\|^\//', $path)) {
            $path = DPP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        }
        if ($path !== ':memory:') {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }
        $conn = new PDO('sqlite:' . $path, null, null, $options);
        $conn->exec('PRAGMA foreign_keys = ON;');
    } else {
        $host = $cfg['host'] ?? '127.0.0.1';
        $port = $cfg['port'] ?? '3306';
        $name = $cfg['name'] ?? 'dpp_platform';
        $user = $cfg['user'] ?? 'root';
        $pass = $cfg['pass'] ?? '';

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $conn = new PDO($dsn, $user, $pass, $options);
    }

    if ($overrideConfig === null) {
        $pdo = $conn;
    }
    return $conn;
}

/**
 * Executes a callback inside a database transaction.
 */
function dpp_transaction(PDO $pdo, callable $fn): mixed
{
    $inTx = $pdo->inTransaction();
    if (!$inTx) {
        $pdo->beginTransaction();
    }
    try {
        $result = $fn($pdo);
        if (!$inTx && $pdo->inTransaction()) {
            $pdo->commit();
        }
        return $result;
    } catch (Throwable $e) {
        if (!$inTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
