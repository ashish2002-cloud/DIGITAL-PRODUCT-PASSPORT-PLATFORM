<?php
/**
 * Application Configuration Loader
 * Reads settings from environment variables or a local .env file.
 * Keeps database credentials outside version-controlled source code.
 */

declare(strict_types=1);

if (!function_exists('dpp_load_env')) {
    function dpp_load_env(string $envPath): void
    {
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
            }
        }
    }
}

$rootDir = dirname(__DIR__);
dpp_load_env($rootDir . DIRECTORY_SEPARATOR . '.env');

if (!function_exists('dpp_env')) {
    function dpp_env(string $key, ?string $default = null): ?string
    {
        $val = getenv($key);
        if ($val === false) {
            return $_ENV[$key] ?? $default;
        }
        return $val;
    }
}

if (!defined('DPP_ROOT')) {
    define('DPP_ROOT', $rootDir);
}

$detectedBaseUrl = 'http://localhost:8000';
if (!empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    // Handle subdirectory deployment under XAMPP htdocs (e.g., /DPP)
    $dir = str_replace('\\', '/', dirname($scriptName));
    if ($dir === '/' || $dir === '.' || str_ends_with($dir, '/api')) {
        $dir = str_ends_with($dir, '/api') ? substr($dir, 0, -4) : '';
    }
    $detectedBaseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim($dir, '/');
}

return [
    'app_name' => dpp_env('APP_NAME', 'Digital Product Passport Platform'),
    'app_env' => dpp_env('APP_ENV', 'development'),
    'app_url' => rtrim((string) dpp_env('APP_URL', $detectedBaseUrl), '/'),
    'db' => [
        'driver' => strtolower((string) dpp_env('DB_DRIVER', 'mysql')),
        'host' => (string) dpp_env('DB_HOST', '127.0.0.1'),
        'port' => (string) dpp_env('DB_PORT', '3306'),
        'name' => (string) dpp_env('DB_NAME', 'dpp_platform'),
        'user' => (string) dpp_env('DB_USER', 'root'),
        'pass' => (string) dpp_env('DB_PASS', ''),
        'sqlite_path' => (string) dpp_env('DB_SQLITE_PATH', 'storage/dpp_local.sqlite'),
    ],
    'security' => [
        'scan_anomaly_threshold' => max(2, (int) dpp_env('SCAN_ANOMALY_THRESHOLD', '10')),
        'scan_anomaly_window_minutes' => max(1, (int) dpp_env('SCAN_ANOMALY_WINDOW_MINUTES', '60')),
        'upload_max_bytes' => max(1024, (int) dpp_env('UPLOAD_MAX_BYTES', '5242880')),
    ],
    'upload_dir' => DPP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
];
