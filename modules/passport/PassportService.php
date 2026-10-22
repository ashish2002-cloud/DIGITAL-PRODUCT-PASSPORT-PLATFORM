<?php
/**
 * Digital Product Passport & Verification Service
 * Enforces RBAC field visibility, logs QR scans, detects suspicious scan patterns,
 * and aggregates passport timeline, materials, repairs, recycling, and chain integrity.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/products/ProductService.php';
require_once dirname(__DIR__) . '/lifecycle/LifecycleService.php';
require_once dirname(__DIR__) . '/ownership/OwnershipService.php';
require_once dirname(__DIR__) . '/repairs/RepairService.php';
require_once dirname(__DIR__) . '/recycling/RecyclingService.php';
require_once __DIR__ . '/QrCodeGenerator.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class PassportService
{
    private ProductService $productService;
    private LifecycleService $lifecycleService;
    private OwnershipService $ownershipService;
    private RepairService $repairService;
    private RecyclingService $recyclingService;

    public function __construct(private PDO $pdo)
    {
        $this->productService = new ProductService($pdo);
        $this->lifecycleService = new LifecycleService($pdo);
        $this->ownershipService = new OwnershipService($pdo);
        $this->repairService = new RepairService($pdo);
        $this->recyclingService = new RecyclingService($pdo);
    }

    public function recordScan(string $productId, ?array $viewer = null, string $source = 'WEB'): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO qr_scans (product_id, viewer_id, ip_address, user_agent, scan_source, scanned_at)
             VALUES (:pid, :vid, :ip, :ua, :src, :at)'
        );
        $stmt->execute([
            ':pid' => $productId,
            ':vid' => $viewer !== null ? (int) $viewer['user_id'] : null,
            ':ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45),
            ':ua' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'php'), 0, 255),
            ':src' => $source,
            ':at' => dpp_utc_now(),
        ]);
    }

    public function getScanMetrics(string $productId): array
    {
        $cfg = dpp_config()['security'];
        $threshold = (int) $cfg['scan_anomaly_threshold'];
        $windowMins = (int) $cfg['scan_anomaly_window_minutes'];
        $windowStart = gmdate('Y-m-d H:i:s', time() - ($windowMins * 60));

        $totalStmt = $this->pdo->prepare('SELECT COUNT(*) FROM qr_scans WHERE product_id = :pid');
        $totalStmt->execute([':pid' => $productId]);
        $totalScans = (int) $totalStmt->fetchColumn();

        $recentStmt = $this->pdo->prepare('SELECT COUNT(*) FROM qr_scans WHERE product_id = :pid AND scanned_at >= :win');
        $recentStmt->execute([':pid' => $productId, ':win' => $windowStart]);
        $recentScans = (int) $recentStmt->fetchColumn();

        $suspicious = $recentScans >= $threshold;
        $reasons = [];
        if ($suspicious) {
            $reasons[] = "High scan frequency detected: {$recentScans} scans within the last {$windowMins} minutes (threshold: {$threshold}).";
        }

        return [
            'total_scans' => $totalScans,
            'recent_scans' => $recentScans,
            'window_minutes' => $windowMins,
            'threshold' => $threshold,
            'suspicious' => $suspicious,
            'reasons' => $reasons,
        ];
    }

    public function canViewOwnerIdentity(array $product, ?array $viewer): bool
    {
        if ($viewer === null) {
            return false;
        }
        if (dpp_is_admin($viewer)) {
            return true;
        }
        if ($product['current_owner_id'] !== null && (int) $product['current_owner_id'] === (int) $viewer['user_id']) {
            return true;
        }
        return false;
    }

    public function canViewInternalManufacturerInfo(array $product, ?array $viewer): bool
    {
        if ($viewer === null) {
            return false;
        }
        if (dpp_is_admin($viewer)) {
            return true;
        }
        return (int) $product['manufacturer_id'] === (int) $viewer['user_id'] && dpp_has_role('MANUFACTURER', $viewer);
    }

    public function getPassport(string $productId, ?array $viewer = null, bool $logScan = false, string $scanSource = 'WEB'): ?array
    {
        $product = $this->productService->getProductDetails($productId);
        if ($product === null) {
            return null;
        }

        if ($logScan) {
            $this->recordScan($productId, $viewer, $scanSource);
        }

        $canSeeOwner = $this->canViewOwnerIdentity($product, $viewer);
        $canSeeInternal = $this->canViewInternalManufacturerInfo($product, $viewer);

        $timeline = $this->lifecycleService->getTimeline($productId);
        $chain = $this->lifecycleService->verifyChain($productId);
        $repairs = $this->repairService->getRepairs($productId);
        $recycling = $this->recyclingService->getRecyclingRecords($productId);
        $ownershipHistory = $this->ownershipService->getHistory($productId);
        $scanMetrics = $this->getScanMetrics($productId);

        // Enforce privacy on owner identity in public/unauthorized views (SRS FR-1.4, FR-4.5, FR-6.4, NFR-3.5)
        $maskedOwnership = [];
        foreach ($ownershipHistory as $row) {
            $maskedOwnership[] = [
                'transfer_id' => (int) $row['transfer_id'],
                'transfer_date' => $row['transfer_date'],
                'from_owner' => $canSeeOwner ? ($row['from_owner_name'] ?? 'Manufacturer') : 'Protected Party',
                'to_owner' => $canSeeOwner ? $row['to_owner_name'] : 'Protected Owner',
                'notes' => $canSeeOwner ? $row['notes'] : null,
            ];
        }

        $maskedTimeline = [];
        foreach ($timeline as $ev) {
            $data = $ev['event_data_parsed'] ?? [];
            if (!$canSeeOwner) {
                unset($data['from_owner_id'], $data['to_owner_id']);
            }
            $maskedTimeline[] = [
                'event_id' => (int) $ev['event_id'],
                'event_type' => $ev['event_type'],
                'actor_name' => $ev['actor_org'] ?: $ev['actor_role'],
                'actor_role' => $ev['actor_role'],
                'event_data' => $data,
                'event_timestamp' => $ev['event_timestamp'],
                'previous_hash' => $ev['previous_hash'],
                'event_hash' => $ev['event_hash'],
            ];
        }

        $passportUrl = dpp_passport_url($productId);
        $authenticityStatus = 'VALID';
        if (!$chain['valid']) {
            $authenticityStatus = 'TAMPER_DETECTED';
        } elseif ($scanMetrics['suspicious']) {
            $authenticityStatus = 'SUSPICIOUS_SCAN_ACTIVITY';
        }

        return [
            'product' => [
                'product_id' => $product['product_id'],
                'name' => $product['name'],
                'category' => $product['category'],
                'brand' => $product['brand'],
                'manufacturer_name' => $product['manufacturer_org'] ?: $product['manufacturer_name'],
                'manufacture_date' => $product['manufacture_date'],
                'origin' => $product['origin'],
                'status' => $product['status'],
                'condition_status' => $product['condition_status'],
                'sustainability_notes' => $product['sustainability_notes'],
                'passport_url' => $passportUrl,
                'current_owner_display' => $canSeeOwner
                    ? ($product['owner_name'] ? $product['owner_name'] . ' (' . $product['owner_username'] . ')' : 'Manufacturer')
                    : 'Protected (Authorized View Only)',
                'owner_identity_visible' => $canSeeOwner,
                'batch_info' => $canSeeInternal ? [
                    'batch_code' => $product['batch_code'],
                    'facility' => $product['batch_facility'],
                    'production_date' => $product['batch_date'],
                    'notes' => $product['batch_notes'],
                ] : ($product['batch_code'] ? ['batch_code' => $product['batch_code']] : null),
                'internal_notes' => $canSeeInternal ? $product['internal_notes'] : null,
                'internal_visible' => $canSeeInternal,
                'manufacturer_id' => (int) $product['manufacturer_id'],
                'current_owner_id' => $product['current_owner_id'] !== null ? (int) $product['current_owner_id'] : null,
            ],
            'materials' => $product['materials'],
            'documents' => $product['documents'],
            'timeline' => $maskedTimeline,
            'ownership_history' => $maskedOwnership,
            'repairs' => $repairs,
            'recycling' => $recycling,
            'verification' => [
                'registered' => true,
                'identifier_valid' => dpp_is_valid_product_id_format($productId),
                'authenticity_status' => $authenticityStatus,
                'chain_integrity' => $chain,
                'scan_metrics' => $scanMetrics,
            ],
        ];
    }
}
