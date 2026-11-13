<?php
/**
 * REST API Request Dispatcher
 * Implements all endpoints specified in System Architecture §2.7 & SRS §3.2.10.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/modules/products/ProductService.php';
require_once dirname(__DIR__) . '/modules/passport/PassportService.php';
require_once dirname(__DIR__) . '/modules/lifecycle/LifecycleService.php';
require_once dirname(__DIR__) . '/modules/ownership/OwnershipService.php';
require_once dirname(__DIR__) . '/modules/repairs/RepairService.php';
require_once dirname(__DIR__) . '/modules/recycling/RecyclingService.php';
require_once dirname(__DIR__) . '/modules/verification/VerificationService.php';

/**
 * Dispatches an API request and returns [statusCode, payloadArray].
 */
function dpp_handle_api_request(
    PDO $pdo,
    string $method,
    string $path,
    array $body = [],
    ?array $authenticatedUser = null
): array {
    $method = strtoupper($method);
    $path = '/' . ltrim($path, '/');

    // Normalize optional base prefix before /api
    $apiPos = strpos($path, '/api');
    if ($apiPos !== false) {
        $path = substr($path, $apiPos);
    }
    $path = rtrim($path, '/') ?: '/';

    try {
        if ($method === 'GET' && $path === '/api/health') {
            return [200, ['status' => 'ok', 'service' => 'dpp-api', 'timestamp' => dpp_utc_now()]];
        }

        // POST /api/products
        if ($method === 'POST' && $path === '/api/products') {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            if (!dpp_has_role(['MANUFACTURER', 'ADMIN'], $authenticatedUser)) {
                return [403, ['error' => 'Forbidden: MANUFACTURER or ADMIN role required.']];
            }
            $service = new ProductService($pdo);
            $product = $service->createProduct($body, $authenticatedUser);
            return [201, ['message' => 'Product registered.', 'product' => $product]];
        }

        // GET /api/passports/{productId}
        if ($method === 'GET' && preg_match('#^/api/passports/([^/]+)$#', $path, $m)) {
            $productId = rawurldecode($m[1]);
            $passportService = new PassportService($pdo);
            $passport = $passportService->getPassport($productId, $authenticatedUser, true, 'API');
            if ($passport === null) {
                return [404, ['error' => 'Product passport not found.', 'product_id' => $productId]];
            }
            return [200, ['passport' => $passport]];
        }

        // GET /api/products/{productId}/verify
        if ($method === 'GET' && preg_match('#^/api/products/([^/]+)/verify$#', $path, $m)) {
            $productId = rawurldecode($m[1]);
            $verService = new VerificationService($pdo);
            $result = $verService->verifyProduct($productId, $authenticatedUser, true);
            $status = $result['registered'] ? 200 : ($result['identifier_valid'] ? 404 : 400);
            return [$status, ['verification' => $result]];
        }

        // GET /api/products/{productId}
        if ($method === 'GET' && preg_match('#^/api/products/([^/]+)$#', $path, $m)) {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            $productId = rawurldecode($m[1]);
            $passportService = new PassportService($pdo);
            $passport = $passportService->getPassport($productId, $authenticatedUser, false, 'API');
            if ($passport === null) {
                return [404, ['error' => 'Product not found.', 'product_id' => $productId]];
            }
            return [200, [
                'product' => $passport['product'],
                'materials' => $passport['materials'],
                'documents' => $passport['documents'],
            ]];
        }

        // POST /api/products/{productId}/events
        if ($method === 'POST' && preg_match('#^/api/products/([^/]+)/events$#', $path, $m)) {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            $productId = rawurldecode($m[1]);
            $productRepo = new ProductRepository($pdo);
            if ($productRepo->findByProductId($productId) === null) {
                return [404, ['error' => 'Product not found.', 'product_id' => $productId]];
            }

            $eventType = strtoupper(trim((string) ($body['event_type'] ?? '')));
            $eventData = is_array($body['event_data'] ?? null) ? $body['event_data'] : [];
            $lifecycleService = new LifecycleService($pdo);
            $event = dpp_transaction($pdo, function () use ($lifecycleService, $productRepo, $productId, $authenticatedUser, $eventType, $eventData) {
                $ev = $lifecycleService->appendEventForUser($productId, $authenticatedUser, $eventType, $eventData);
                $productRepo->updateLifecycleState($productId, $eventType);
                return $ev;
            });
            return [201, ['message' => 'Lifecycle event recorded.', 'event' => $event]];
        }

        // POST /api/products/{productId}/ownership-transfers
        if ($method === 'POST' && preg_match('#^/api/products/([^/]+)/ownership-transfers$#', $path, $m)) {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            $productId = rawurldecode($m[1]);
            $toOwner = trim((string) ($body['to_owner'] ?? $body['to_owner_identifier'] ?? ''));
            if ($toOwner === '') {
                return [422, ['error' => 'Destination owner username or email (to_owner) is required.']];
            }
            $notes = (string) ($body['notes'] ?? '');
            $eventType = (string) ($body['event_type'] ?? 'SOLD');

            $service = new OwnershipService($pdo);
            $transfer = $service->transferOwnership($productId, $toOwner, $authenticatedUser, $notes, $eventType);
            return [201, ['message' => 'Ownership transferred.', 'transfer' => $transfer]];
        }

        // POST /api/products/{productId}/repairs
        if ($method === 'POST' && preg_match('#^/api/products/([^/]+)/repairs$#', $path, $m)) {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            if (!dpp_has_role(['REPAIRER', 'ADMIN'], $authenticatedUser)) {
                return [403, ['error' => 'Forbidden: REPAIRER or ADMIN role required.']];
            }
            $productId = rawurldecode($m[1]);
            $service = new RepairService($pdo);
            $repair = $service->recordRepair($productId, $body, $authenticatedUser);
            return [201, ['message' => 'Repair recorded.', 'repair' => $repair]];
        }

        // POST /api/products/{productId}/recycling
        if ($method === 'POST' && preg_match('#^/api/products/([^/]+)/recycling$#', $path, $m)) {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            if (!dpp_has_role(['RECYCLER', 'ADMIN'], $authenticatedUser)) {
                return [403, ['error' => 'Forbidden: RECYCLER or ADMIN role required.']];
            }
            $productId = rawurldecode($m[1]);
            $service = new RecyclingService($pdo);
            $record = $service->recordRecycling($productId, $body, $authenticatedUser);
            return [201, ['message' => 'Recycling record saved.', 'recycling' => $record]];
        }

        // POST /api/products/{productId}/resale
        if ($method === 'POST' && preg_match('#^/api/products/([^/]+)/resale$#', $path, $m)) {
            if ($authenticatedUser === null) {
                return [401, ['error' => 'Authentication required.']];
            }
            if (!dpp_has_role(['RESELLER', 'ADMIN'], $authenticatedUser)) {
                return [403, ['error' => 'Forbidden: RESELLER or ADMIN role required.']];
            }
            $productId = rawurldecode($m[1]);
            $service = new RecyclingService($pdo);
            $resale = $service->recordResale($productId, $body, $authenticatedUser);
            return [201, ['message' => 'Resale event recorded.', 'resale' => $resale]];
        }

        return [404, ['error' => 'API endpoint not found.', 'method' => $method, 'path' => $path]];
    } catch (InvalidArgumentException $e) {
        $msg = $e->getMessage();
        $code = str_contains(strtolower($msg), 'not found') ? 404 : (str_contains(strtolower($msg), 'already exists') ? 409 : 422);
        return [$code, ['error' => $msg]];
    } catch (RuntimeException $e) {
        return [403, ['error' => $e->getMessage()]];
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return [409, ['error' => 'Database integrity or uniqueness conflict.']];
        }
        return [500, ['error' => 'Database error processing request.']];
    }
}
