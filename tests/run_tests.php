<?php
/**
 * Automated Test Suite for the Digital Product Passport Platform
 * Covers SRS FR-1 through FR-10, RBAC, DB constraints, hash-chain tamper detection,
 * privacy masking, QR SVG generation, scan anomaly detection, and REST API endpoints.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/modules/users/UserService.php';
require_once dirname(__DIR__) . '/modules/products/ProductService.php';
require_once dirname(__DIR__) . '/modules/passport/PassportService.php';
require_once dirname(__DIR__) . '/modules/ownership/OwnershipService.php';
require_once dirname(__DIR__) . '/modules/repairs/RepairService.php';
require_once dirname(__DIR__) . '/modules/recycling/RecyclingService.php';
require_once dirname(__DIR__) . '/modules/verification/VerificationService.php';
require_once dirname(__DIR__) . '/api/handler.php';

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assert_throws(callable $fn, string $expectedClass, string $label): void
{
    global $passed, $failed;
    try {
        $fn();
        $failed++;
        echo "[FAIL] {$label} (expected {$expectedClass}, nothing thrown)\n";
    } catch (Throwable $e) {
        if ($e instanceof $expectedClass) {
            $passed++;
            echo "[PASS] {$label}\n";
        } else {
            $failed++;
            echo "[FAIL] {$label} (expected {$expectedClass}, got " . get_class($e) . ": {$e->getMessage()})\n";
        }
    }
}

// Create isolated in-memory SQLite PDO instance using our exact SQLite schema
$pdo = dpp_db(['driver' => 'sqlite', 'sqlite_path' => ':memory:']);
dpp_bootstrap_sqlite_if_needed($pdo);

$userService = new UserService($pdo);
$productService = new ProductService($pdo);
$passportService = new PassportService($pdo);
$ownershipService = new OwnershipService($pdo);
$repairService = new RepairService($pdo);
$recyclingService = new RecyclingService($pdo);
$lifecycleService = new LifecycleService($pdo);
$verificationService = new VerificationService($pdo);

// 1. User registration, multi-role, and authentication (FR-1)
$admin = $userService->register([
    'name' => 'Test Admin',
    'username' => 't_admin',
    'email' => 't_admin@dpp.test',
    'password' => 'StrongPass123!',
    'roles' => ['ADMIN'],
], true);

$mfg = $userService->register([
    'name' => 'Eco Mfg',
    'username' => 't_mfg',
    'email' => 't_mfg@dpp.test',
    'password' => 'StrongPass123!',
    'organization' => 'Eco Mfg Corp',
    'roles' => ['MANUFACTURER'],
]);

$consumer1 = $userService->register([
    'name' => 'Alice Consumer',
    'username' => 't_alice',
    'email' => 'alice@dpp.test',
    'password' => 'StrongPass123!',
    'roles' => ['CONSUMER'],
]);

$consumer2 = $userService->register([
    'name' => 'Bob Consumer',
    'username' => 't_bob',
    'email' => 'bob@dpp.test',
    'password' => 'StrongPass123!',
    'roles' => ['CONSUMER'],
]);

$repairer = $userService->register([
    'name' => 'FixIt Pro',
    'username' => 't_repair',
    'email' => 'repair@dpp.test',
    'password' => 'StrongPass123!',
    'organization' => 'FixIt Service Center',
    'roles' => ['REPAIRER', 'RESELLER'], // Multi-role test (FR-1.2)
]);

$recycler = $userService->register([
    'name' => 'CycleGreen',
    'username' => 't_recycle',
    'email' => 'recycle@dpp.test',
    'password' => 'StrongPass123!',
    'organization' => 'CycleGreen Recovery',
    'roles' => ['RECYCLER'],
]);

assert_true(in_array('REPAIRER', $repairer['roles'], true) && in_array('RESELLER', $repairer['roles'], true), 'Multi-role assignment supported (FR-1.2)');

$authUser = $userService->authenticate('t_mfg', 'StrongPass123!');
assert_true((int) $authUser['user_id'] === (int) $mfg['user_id'], 'User authentication succeeds with valid password');
assert_throws(fn() => $userService->authenticate('t_mfg', 'WrongPassword'), RuntimeException::class, 'Authentication rejects invalid password');

// 2. RBAC enforcement on product creation & lifecycle operations (FR-1.3)
assert_throws(
    fn() => $productService->createProduct([
        'name' => 'Unauthorized Widget',
        'category' => 'Gadgets',
        'brand' => 'X',
        'manufacture_date' => '2026-10-01',
        'origin' => 'Delhi',
    ], $consumer1),
    RuntimeException::class,
    'RBAC blocks CONSUMER from creating products'
);

// 3. Product registration with batch, materials, unique ID & initial MANUFACTURED event (FR-2, FR-5)
$created = $productService->createProduct([
    'name' => 'SolarCore Power Bank',
    'category' => 'Energy',
    'brand' => 'Eco Mfg',
    'manufacture_date' => '2026-10-05',
    'origin' => 'Chennai, India',
    'batch_code' => 'BATCH-SC-01',
    'batch_facility' => 'Chennai Plant 1',
    'sustainability_notes' => '90% recyclable enclosure',
    'internal_notes' => 'Secret QA calibration note #77',
    'materials' => [
        ['material_type' => 'Recycled Aluminum', 'percentage' => 65, 'source' => 'Hindalco', 'is_recycled' => true],
        ['material_type' => 'LiFePO4 Cells', 'percentage' => 35, 'source' => 'GreenCells', 'is_recycled' => false],
    ],
], $mfg);

$pid = $created['product_id'];
assert_true(dpp_is_valid_product_id_format($pid), 'Generated unique Product ID matches DPP format (FR-2.4)');
assert_true(count($created['materials']) === 2, 'Materials saved for product (FR-2.3)');

assert_throws(
    fn() => $productService->createProduct([
        'product_id' => $pid,
        'name' => 'Duplicate Product',
        'category' => 'Energy',
        'brand' => 'Eco Mfg',
        'manufacture_date' => '2026-10-05',
        'origin' => 'Chennai',
    ], $mfg),
    InvalidArgumentException::class,
    'Duplicate Product ID rejected (FR-2.5)'
);

assert_throws(
    fn() => $productService->createProduct([
        'name' => 'Bad Material Sum',
        'category' => 'Energy',
        'brand' => 'Eco Mfg',
        'manufacture_date' => '2026-10-05',
        'origin' => 'Chennai',
        'materials' => [
            ['material_type' => 'Steel', 'percentage' => 70, 'source' => 'Mill A'],
            ['material_type' => 'Plastic', 'percentage' => 40, 'source' => 'Poly B'],
        ],
    ], $mfg),
    InvalidArgumentException::class,
    'Material percentage total > 100% rejected'
);

// 4. QR code SVG generation (FR-3)
$qrSvg = QrCodeGenerator::toSvg($created['qr_payload'], 200);
assert_true(str_contains($qrSvg, '<svg') && str_contains($qrSvg, '<path d="M'), 'Pure-PHP QR code SVG generator produces valid SVG');

// 5. Public vs Authorized Privacy Masking (FR-1.4, FR-4.5, NFR-3.5)
$publicPassport = $passportService->getPassport($pid, null, false);
assert_true($publicPassport !== null, 'Public passport lookup succeeds');
assert_true($publicPassport['product']['owner_identity_visible'] === false, 'Public view hides owner identity');
assert_true($publicPassport['product']['internal_visible'] === false && $publicPassport['product']['internal_notes'] === null, 'Public view hides internal manufacturer notes');

$mfgPassport = $passportService->getPassport($pid, $mfg, false);
assert_true($mfgPassport['product']['internal_visible'] === true && $mfgPassport['product']['internal_notes'] === 'Secret QA calibration note #77', 'Creating manufacturer sees internal notes');

// 6. Ownership transfer workflow & privacy (FR-6)
assert_throws(
    fn() => $ownershipService->transferOwnership($pid, 't_bob', $consumer1, 'Unauthorized transfer'),
    RuntimeException::class,
    'RBAC prevents non-owner consumer from transferring product'
);

$ownershipService->transferOwnership($pid, 't_alice', $mfg, 'First sale to Alice', 'SOLD');
$alicePassport = $passportService->getPassport($pid, $consumer1, false);
assert_true($alicePassport['product']['owner_identity_visible'] === true, 'Current owner Alice can see owner identity');
assert_true(str_contains($alicePassport['product']['current_owner_display'], 'Alice Consumer'), 'Owner display shows Alice');

$bobPassport = $passportService->getPassport($pid, $consumer2, false);
assert_true($bobPassport['product']['owner_identity_visible'] === false, 'Unrelated user Bob cannot see Alice owner identity');

// 7. Repair management (FR-7)
assert_throws(
    fn() => $repairService->recordRepair($pid, ['repair_date' => '2026-10-15', 'description' => 'Test', 'condition_after' => 'GOOD'], $mfg),
    RuntimeException::class,
    'RBAC blocks MANUFACTURER from recording repairs'
);
$repairService->recordRepair($pid, [
    'repair_date' => '2026-10-15',
    'description' => 'Replaced USB-C charging controller board',
    'parts_replaced' => 'USB-C Controller IC',
    'condition_after' => 'GOOD',
], $repairer);

// 8. Resale & Recycling management (FR-8)
$recyclingService->recordResale($pid, ['condition_grade' => 'REFURBISHED_GRADE_A', 'to_owner' => 't_bob', 'notes' => 'Circular resale'], $repairer);
$recyclingService->recordRecycling($pid, [
    'recycling_date' => '2026-11-20',
    'method' => 'Mechanical & Hydrometallurgical Recovery',
    'recovery_percentage' => 91.5,
    'notes' => 'Full end-of-life disassembly',
], $recycler);

$finalPassport = $passportService->getPassport($pid, $admin, false);
assert_true($finalPassport['product']['status'] === 'RECYCLED', 'Product status updated to RECYCLED');
assert_true(count($finalPassport['timeline']) === 5, 'Chronological timeline contains all 5 lifecycle events (MANUFACTURED, SOLD, REPAIRED, RESOLD, RECYCLED)');
assert_true($finalPassport['verification']['chain_integrity']['valid'] === true, 'SHA-256 provenance hash chain is intact across all 5 events');

assert_throws(
    fn() => $repairService->recordRepair($pid, ['repair_date' => '2026-11-21', 'description' => 'Late repair', 'condition_after' => 'GOOD'], $repairer),
    InvalidArgumentException::class,
    'Cannot repair an already RECYCLED product'
);

// 9. REST API Dispatcher Tests (FR-10)
[$s401, ] = dpp_handle_api_request($pdo, 'POST', '/api/products', [], null);
assert_true($s401 === 401, 'API POST /api/products returns 401 when unauthenticated');

[$s403, ] = dpp_handle_api_request($pdo, 'POST', '/api/products', ['name' => 'X'], $consumer1);
assert_true($s403 === 403, 'API POST /api/products returns 403 for CONSUMER');

[$s201, $apiCreated] = dpp_handle_api_request($pdo, 'POST', '/api/products', [
    'name' => 'API Test Smart Lamp',
    'category' => 'Lighting',
    'brand' => 'Eco Mfg',
    'manufacture_date' => '2026-11-01',
    'origin' => 'Hyderabad, India',
    'materials' => [['material_type' => 'Recycled Glass', 'percentage' => 80, 'source' => 'GlassLoop', 'is_recycled' => true]],
], $mfg);
assert_true($s201 === 201 && !empty($apiCreated['product']['product_id']), 'API POST /api/products creates product (201)');
$apiPid = $apiCreated['product']['product_id'];

[$sGetPass, $apiPass] = dpp_handle_api_request($pdo, 'GET', "/api/passports/{$apiPid}", [], null);
assert_true($sGetPass === 200 && $apiPass['passport']['product']['owner_identity_visible'] === false, 'API GET /api/passports/{id} returns masked public passport (200)');

[$sVerify, $apiVer] = dpp_handle_api_request($pdo, 'GET', "/api/products/{$apiPid}/verify", [], null);
assert_true($sVerify === 200 && $apiVer['verification']['registered'] === true && $apiVer['verification']['authenticity_status'] === 'VALID', 'API GET /api/products/{id}/verify validates authentic product');

[$s404, ] = dpp_handle_api_request($pdo, 'GET', '/api/products/DPP-DOESNOTEXIST99/verify', [], null);
assert_true($s404 === 404, 'API verify returns 404 for unknown Product ID');

[$sTransfer, ] = dpp_handle_api_request($pdo, 'POST', "/api/products/{$apiPid}/ownership-transfers", ['to_owner' => 't_alice'], $mfg);
assert_true($sTransfer === 201, 'API POST ownership-transfers succeeds (201)');

[$sRepair, ] = dpp_handle_api_request($pdo, 'POST', "/api/products/{$apiPid}/repairs", [
    'repair_date' => '2026-11-15',
    'description' => 'LED driver replaced',
    'condition_after' => 'EXCELLENT',
], $repairer);
assert_true($sRepair === 201, 'API POST repairs succeeds (201)');

[$sRecycle, ] = dpp_handle_api_request($pdo, 'POST', "/api/products/{$apiPid}/recycling", [
    'recycling_date' => '2026-11-25',
    'method' => 'Glass & copper recovery',
    'recovery_percentage' => 88,
], $recycler);
assert_true($sRecycle === 201, 'API POST recycling succeeds (201)');

// 10. Tamper-evident hash-chain failure detection (Architecture §2.11, Priority #6)
$pdo->exec("UPDATE lifecycle_events SET event_data = '{\"tampered\":true}' WHERE product_id = " . $pdo->quote($pid) . " AND event_type = 'SOLD'");
$tamperCheck = $lifecycleService->verifyChain($pid);
assert_true($tamperCheck['valid'] === false && count($tamperCheck['tampered_event_ids']) >= 1, 'Modifying a stored lifecycle event causes tamper-evident hash chain validation to fail');

// 11. Suspicious scan anomaly detection (FR-9.4)
$threshold = dpp_config()['security']['scan_anomaly_threshold'];
for ($i = 0; $i < $threshold; $i++) {
    $passportService->recordScan($apiPid, null, 'TEST');
}
$anomalyResult = $verificationService->verifyProduct($apiPid, null, false);
assert_true($anomalyResult['authenticity_status'] === 'SUSPICIOUS_SCAN_ACTIVITY', 'High scan frequency triggers SUSPICIOUS_SCAN_ACTIVITY alert (FR-9.4)');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
