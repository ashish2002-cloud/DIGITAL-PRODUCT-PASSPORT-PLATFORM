<?php
/**
 * REST API HTTP Front Controller
 */

declare(strict_types=1);

require_once __DIR__ . '/handler.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

try {
    $body = in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true) ? dpp_read_json_body() : [];
} catch (InvalidArgumentException $e) {
    dpp_json_error($e->getMessage(), 400);
}

$user = dpp_authenticate_api_request($pdo);
[$status, $payload] = dpp_handle_api_request($pdo, $method, $uriPath, $body, $user);

dpp_json_response($payload, $status);
