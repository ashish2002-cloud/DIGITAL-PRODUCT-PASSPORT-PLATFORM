<?php
/**
 * Database Seeder Entrypoint (CLI or programmatic)
 */

declare(strict_types=1);

require_once __DIR__ . '/seed.sql.php';

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $pdo = dpp_db();
    dpp_bootstrap_sqlite_if_needed($pdo);
    $cfg = dpp_config();
    dpp_seed_database($pdo, $cfg['app_url']);
    echo "Seed completed.\n";
}
