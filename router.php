<?php
/**
 * Router for PHP Built-in Web Server (`php -S localhost:8000 router.php`)
 * Routes /api/* requests to api/index.php and /passport/{id} to product_passport.php.
 */

declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$fullPath = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $uriPath);

if ($uriPath !== '/' && is_file($fullPath)) {
    return false;
}

if (str_starts_with($uriPath, '/api')) {
    require __DIR__ . '/api/index.php';
    return true;
}

if (preg_match('#^/passport/([^/]+)$#', $uriPath, $m)) {
    $_GET['id'] = rawurldecode($m[1]);
    require __DIR__ . '/product_passport.php';
    return true;
}

if ($uriPath === '/' || $uriPath === '') {
    require __DIR__ . '/index.php';
    return true;
}

http_response_code(404);
echo '404 Not Found';
return true;
