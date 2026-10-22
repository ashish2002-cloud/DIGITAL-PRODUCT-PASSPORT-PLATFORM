<?php
/**
 * QR Code Scanner & Product Authenticity Verifier (SRS FR-3.4, FR-9)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/verification/VerificationService.php';
require_once __DIR__ . '/sql/seed.sql.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    dpp_seed_database($pdo, dpp_config()['app_url']);
}

$lookupRaw = trim((string) ($_GET['id'] ?? $_GET['q'] ?? ''));
// Support pasting a full QR passport URL into lookup box
if ($lookupRaw !== '' && preg_match('/(?:id=|\/passport\/)([A-Za-z0-9_-]+)/', $lookupRaw, $m)) {
    $lookupId = $m[1];
} else {
    $lookupId = $lookupRaw;
}

$verificationResult = null;
if ($lookupId !== '') {
    $verService = new VerificationService($pdo);
    $verificationResult = $verService->verifyProduct($lookupId, dpp_current_user(), true);
}

dpp_render_header('Scan & Verify', 'scan');
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2>QR Camera Scanner</h2></div>
        <div class="scanner-box">
            <video id="qr-video" style="display:none;" playsinline muted></video>
            <span id="qr-scan-status">Press "Start Camera" to scan a Digital Product Passport QR code.</span>
        </div>
        <div style="margin-top:1rem;display:flex;gap:0.65rem;flex-wrap:wrap;">
            <button type="button" id="start-qr-scan" class="btn btn-primary">Start Camera</button>
            <button type="button" id="stop-qr-scan" class="btn btn-outline" style="display:none;">Stop Camera</button>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2>Verify by Product ID or Passport URL</h2></div>
        <form method="get" action="scan.php">
            <div class="form-group">
                <label for="verify-id">Product ID or Scanned URL</label>
                <input id="verify-id" type="text" name="id" value="<?= dpp_e($lookupRaw) ?>" placeholder="e.g., DPP-20260815-ECOT0001" required>
            </div>
            <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary">Verify Authenticity</button>
                <?php if ($lookupId !== ''): ?>
                    <a href="product_passport.php?id=<?= rawurlencode($lookupId) ?>" class="btn btn-secondary">Open Full Passport</a>
                <?php endif; ?>
            </div>
        </form>
        <p class="help-text" style="margin-top:1rem;">
            Quick test IDs:
            <a href="scan.php?id=DPP-20260815-ECOT0001"><code>DPP-20260815-ECOT0001</code></a> ·
            <a href="scan.php?id=DPP-20260701-ECOT0002"><code>DPP-20260701-ECOT0002</code></a>
        </p>
    </section>
</div>

<?php if ($verificationResult !== null): ?>
    <section class="card">
        <div class="card-header">
            <h2>Verification Result</h2>
            <span class="badge badge-<?= dpp_e($verificationResult['authenticity_status']) ?>">
                <?= dpp_e($verificationResult['authenticity_status']) ?>
            </span>
        </div>
        <?php if (!$verificationResult['registered']): ?>
            <div class="alert alert-danger">
                <?= dpp_e($verificationResult['message'] ?? 'Product is not registered.') ?>
            </div>
        <?php else: ?>
            <?php if ($verificationResult['authenticity_status'] === 'VALID'): ?>
                <div class="alert alert-success">
                    Authentic Registered Product — Identifier valid and provenance hash chain verified (<?= (int) $verificationResult['chain_integrity']['event_count'] ?> events).
                </div>
            <?php elseif ($verificationResult['authenticity_status'] === 'TAMPER_DETECTED'): ?>
                <div class="alert alert-danger">
                    Warning: Tamper-evident hash chain mismatch detected in lifecycle events!
                </div>
            <?php else: ?>
                <div class="alert alert-warning">
                    Suspicious scan activity detected: <?= dpp_e(implode(' ', $verificationResult['scan_metrics']['reasons'])) ?>
                </div>
            <?php endif; ?>

            <div class="form-grid">
                <div><strong>Product ID:</strong> <code><?= dpp_e($verificationResult['product_id']) ?></code></div>
                <div><strong>Product Name:</strong> <?= dpp_e($verificationResult['product_name']) ?></div>
                <div><strong>Brand:</strong> <?= dpp_e($verificationResult['brand']) ?></div>
                <div><strong>Lifecycle Status:</strong> <span class="badge badge-<?= dpp_e($verificationResult['status']) ?>"><?= dpp_e($verificationResult['status']) ?></span></div>
                <div><strong>Origin:</strong> <?= dpp_e($verificationResult['origin']) ?></div>
                <div><strong>Total Scans Logged:</strong> <?= (int) $verificationResult['scan_metrics']['total_scans'] ?></div>
            </div>
            <div style="margin-top:1rem;">
                <a class="btn btn-primary" href="product_passport.php?id=<?= rawurlencode((string) $verificationResult['product_id']) ?>">View Full Digital Product Passport</a>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php dpp_render_footer(); ?>
