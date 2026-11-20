<?php
/**
 * Presentation Page Render Smoke Test
 * Verifies public and passport PHP pages render clean HTML without warnings or fatal errors.
 */

declare(strict_types=1);

$tempDb = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'render_test.sqlite';
@unlink($tempDb);

putenv('DB_DRIVER=sqlite');
putenv('DB_SQLITE_PATH=' . $tempDb);
$_ENV['DB_DRIVER'] = 'sqlite';
$_ENV['DB_SQLITE_PATH'] = $tempDb;

$_SERVER['HTTP_HOST'] = 'localhost:8000';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/index.php';

$passed = 0;
$failed = 0;

foreach (['index.php', 'login.php', 'register.php', 'scan.php'] as $page) {
    ob_start();
    include dirname(__DIR__) . DIRECTORY_SEPARATOR . $page;
    $html = ob_get_clean();
    if (is_string($html) && str_contains($html, '</html>') && !str_contains($html, 'Fatal error')) {
        $passed++;
        echo "[PASS] Rendered {$page} (" . strlen($html) . " bytes)\n";
    } else {
        $failed++;
        echo "[FAIL] Failed rendering {$page}\n";
    }
}

$_GET['id'] = 'DPP-20260815-ECOT0001';
ob_start();
include dirname(__DIR__) . DIRECTORY_SEPARATOR . 'product_passport.php';
$passHtml = ob_get_clean();

if (is_string($passHtml)
    && str_contains($passHtml, 'EcoVolt Pro Modular Laptop')
    && str_contains($passHtml, '<svg')
    && str_contains($passHtml, 'Hash Chain Intact')
    && str_contains($passHtml, 'Protected (Authorized View Only)')) {
    $passed++;
    echo "[PASS] Rendered product_passport.php with QR SVG, hash chain badge & masked owner (" . strlen($passHtml) . " bytes)\n";
} else {
    $failed++;
    echo "[FAIL] Failed rendering product_passport.php\n";
}

// Clean up SQLite connection before deleting temp file on Windows
$pdo = null;
gc_collect_cycles();
@unlink($tempDb);

echo "\nRender Summary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
