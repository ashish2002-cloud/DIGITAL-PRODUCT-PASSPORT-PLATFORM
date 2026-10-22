<?php
/**
 * Authenticity & Integrity Verification Service
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/passport/PassportService.php';

class VerificationService
{
    private PassportService $passportService;

    public function __construct(private PDO $pdo)
    {
        $this->passportService = new PassportService($pdo);
    }

    public function verifyProduct(string $productId, ?array $viewer = null, bool $logScan = true): array
    {
        $trimmed = trim($productId);
        $validFormat = dpp_is_valid_product_id_format($trimmed);
        if (!$validFormat) {
            return [
                'registered' => false,
                'identifier_valid' => false,
                'authenticity_status' => 'INVALID_IDENTIFIER',
                'product_id' => $trimmed,
                'message' => 'Product ID format is invalid.',
            ];
        }

        $passport = $this->passportService->getPassport($trimmed, $viewer, $logScan, 'VERIFY');
        if ($passport === null) {
            return [
                'registered' => false,
                'identifier_valid' => true,
                'authenticity_status' => 'UNREGISTERED',
                'product_id' => $trimmed,
                'message' => 'No registered Digital Product Passport matches this Product ID.',
            ];
        }

        $ver = $passport['verification'];
        $summary = [
            'registered' => true,
            'identifier_valid' => true,
            'authenticity_status' => $ver['authenticity_status'],
            'product_id' => $passport['product']['product_id'],
            'product_name' => $passport['product']['name'],
            'brand' => $passport['product']['brand'],
            'status' => $passport['product']['status'],
            'manufacture_date' => $passport['product']['manufacture_date'],
            'origin' => $passport['product']['origin'],
            'chain_integrity' => $ver['chain_integrity'],
            'scan_metrics' => $ver['scan_metrics'],
        ];

        if ($viewer !== null) {
            $summary['event_count'] = count($passport['timeline']);
            $summary['passport_url'] = $passport['product']['passport_url'];
        }

        return $summary;
    }

    public function listSuspiciousProducts(): array
    {
        $cfg = dpp_config()['security'];
        $threshold = (int) $cfg['scan_anomaly_threshold'];
        $windowMins = (int) $cfg['scan_anomaly_window_minutes'];
        $windowStart = gmdate('Y-m-d H:i:s', time() - ($windowMins * 60));

        $stmt = $this->pdo->prepare(
            'SELECT qs.product_id, p.name, p.status, COUNT(*) AS recent_scans
             FROM qr_scans qs
             JOIN products p ON p.product_id = qs.product_id
             WHERE qs.scanned_at >= :win
             GROUP BY qs.product_id, p.name, p.status
             HAVING COUNT(*) >= :thresh
             ORDER BY recent_scans DESC'
        );
        $stmt->execute([':win' => $windowStart, ':thresh' => $threshold]);
        return $stmt->fetchAll();
    }
}
