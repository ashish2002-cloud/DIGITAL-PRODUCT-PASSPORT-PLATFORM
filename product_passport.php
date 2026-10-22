<?php
/**
 * Digital Product Passport View (Public + Role-Scoped Details & Actions)
 * Implements SRS FR-3, FR-4, FR-5, FR-9 & Architecture §2.5, §2.11.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/passport/PassportService.php';
require_once __DIR__ . '/modules/products/ProductService.php';
require_once __DIR__ . '/sql/seed.sql.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    dpp_seed_database($pdo, dpp_config()['app_url']);
}

$viewer = dpp_current_user();
$productId = trim((string) ($_GET['id'] ?? ''));

// Handle certificate upload from passport page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_doc') {
    $viewer = dpp_require_login();
    dpp_require_csrf();
    $productId = trim((string) ($_POST['product_id'] ?? $productId));
    try {
        if (empty($_FILES['certificate'])) {
            throw new InvalidArgumentException('Select a file to upload.');
        }
        $doc = dpp_handle_document_upload($_FILES['certificate'], $productId);
        if ($doc === null) {
            throw new InvalidArgumentException('Select a file to upload.');
        }
        $productService = new ProductService($pdo);
        $productService->attachDocument($productId, $viewer, $doc, (string) ($_POST['doc_type'] ?? 'CERTIFICATE'));
        dpp_flash('success', 'Certificate/document attached to product passport.');
    } catch (Throwable $e) {
        dpp_flash('danger', $e->getMessage());
    }
    dpp_redirect('product_passport.php?id=' . rawurlencode($productId));
}

if ($productId === '' || !dpp_is_valid_product_id_format($productId)) {
    http_response_code(404);
    dpp_render_header('Passport Not Found');
    echo '<div class="card"><h1>Invalid or Missing Product ID</h1><p>Provide a valid Product ID to view its Digital Product Passport.</p><a href="scan.php" class="btn btn-primary">Search / Scan</a></div>';
    dpp_render_footer();
    exit;
}

$passportService = new PassportService($pdo);
$passport = $passportService->getPassport($productId, $viewer, true, 'PASSPORT_VIEW');

if ($passport === null) {
    http_response_code(404);
    dpp_render_header('Passport Not Found');
    echo '<div class="card"><h1>Product Passport Not Found</h1><p>No registered product matches ID <code>' . dpp_e($productId) . '</code>.</p><a href="scan.php" class="btn btn-primary">Verify Another Product</a></div>';
    dpp_render_footer();
    exit;
}

$p = $passport['product'];
$ver = $passport['verification'];
$chain = $ver['chain_integrity'];
$qrSvg = QrCodeGenerator::toSvg($p['passport_url'], 210);

dpp_render_header($p['name'] . ' — Passport');
?>
<?php if ($ver['authenticity_status'] === 'VALID'): ?>
    <div class="alert alert-success">
        <strong>Authentic Registered Product</strong> · Provenance hash chain verified (<?= (int) $chain['event_count'] ?> events) · Scans logged: <?= (int) $ver['scan_metrics']['total_scans'] ?>
    </div>
<?php elseif ($ver['authenticity_status'] === 'TAMPER_DETECTED'): ?>
    <div class="alert alert-danger">
        <strong>Integrity Alert:</strong> Tamper-evident hash chain validation failed (event IDs: <?= dpp_e(implode(', ', $chain['tampered_event_ids'])) ?>).
    </div>
<?php else: ?>
    <div class="alert alert-warning">
        <strong>Suspicious Scan Activity:</strong> <?= dpp_e(implode(' ', $ver['scan_metrics']['reasons'])) ?>
    </div>
<?php endif; ?>

<div class="grid-passport">
    <div>
        <section class="card">
            <div class="card-header">
                <div>
                    <h1 style="margin:0;"><?= dpp_e($p['name']) ?></h1>
                    <div style="margin-top:0.3rem;display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
                        <code><?= dpp_e($p['product_id']) ?></code>
                        <span class="badge badge-<?= dpp_e($p['status']) ?>"><?= dpp_e($p['status']) ?></span>
                        <span class="badge">Condition: <?= dpp_e($p['condition_status']) ?></span>
                    </div>
                </div>
                <div class="no-print" style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                    <?php if ($viewer && (dpp_is_admin($viewer) || ($p['manufacturer_id'] === (int) $viewer['user_id'] && dpp_has_role('MANUFACTURER', $viewer)))): ?>
                        <a class="btn btn-sm btn-outline" href="edit_product.php?id=<?= rawurlencode($p['product_id']) ?>">Edit Product</a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline" onclick="window.print()">Print Passport</button>
                </div>
            </div>

            <div class="form-grid">
                <div><strong>Brand:</strong> <?= dpp_e($p['brand']) ?></div>
                <div><strong>Category:</strong> <?= dpp_e($p['category']) ?></div>
                <div><strong>Manufacturer:</strong> <?= dpp_e($p['manufacturer_name']) ?></div>
                <div><strong>Manufacture Date:</strong> <?= dpp_e($p['manufacture_date']) ?></div>
                <div><strong>Origin:</strong> <?= dpp_e($p['origin']) ?></div>
                <div>
                    <strong>Current Owner:</strong>
                    <?= dpp_e($p['current_owner_display']) ?>
                </div>
                <?php if (!empty($p['batch_info']['batch_code'])): ?>
                    <div><strong>Batch Code:</strong> <code><?= dpp_e($p['batch_info']['batch_code']) ?></code></div>
                <?php endif; ?>
                <?php if (!empty($p['batch_info']['facility'])): ?>
                    <div><strong>Facility (Restricted):</strong> <?= dpp_e($p['batch_info']['facility']) ?></div>
                <?php endif; ?>
            </div>

            <?php if (!empty($p['sustainability_notes'])): ?>
                <div style="margin-top:1rem;padding:0.85rem;background:#f0fdfa;border:1px solid #99f6e4;border-radius:8px;">
                    <strong>Sustainability &amp; Circularity:</strong> <?= dpp_e($p['sustainability_notes']) ?>
                </div>
            <?php endif; ?>

            <?php if ($p['internal_visible'] && !empty($p['internal_notes'])): ?>
                <div style="margin-top:0.75rem;padding:0.85rem;background:#fefce8;border:1px solid #fde047;border-radius:8px;">
                    <strong>Internal Manufacturer Notes (Authorized View):</strong> <?= dpp_e($p['internal_notes']) ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-header"><h2>Material Composition</h2></div>
            <?php if ($passport['materials'] === []): ?>
                <p class="help-text">No material composition rows recorded.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Material Type</th><th>Percentage</th><th>Source</th><th>Origin Class</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($passport['materials'] as $m): ?>
                                <tr>
                                    <td><strong><?= dpp_e($m['material_type']) ?></strong></td>
                                    <td style="min-width:120px;">
                                        <?= dpp_e(number_format((float) $m['percentage'], 2)) ?>%
                                        <div class="progress-track"><div class="progress-fill" style="width:<?= min(100, (float) $m['percentage']) ?>%;"></div></div>
                                    </td>
                                    <td><?= dpp_e($m['source']) ?></td>
                                    <td><?= !empty($m['is_recycled']) ? '<span class="badge badge-RECYCLED">Recycled</span>' : '<span class="badge">Primary</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-header">
                <h2>Chronological Provenance Timeline</h2>
                <span class="badge badge-<?= $chain['valid'] ? 'VALID' : 'TAMPER_DETECTED' ?>">
                    <?= $chain['valid'] ? 'Hash Chain Intact' : 'Tamper Detected' ?>
                </span>
            </div>
            <?php if ($passport['timeline'] === []): ?>
                <p class="help-text">No lifecycle events recorded yet.</p>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($passport['timeline'] as $ev): ?>
                        <div class="timeline-item">
                            <span class="timeline-dot"></span>
                            <div class="timeline-meta">
                                <span class="badge badge-<?= dpp_e($ev['event_type']) ?>"><?= dpp_e($ev['event_type']) ?></span>
                                <strong><?= dpp_e($ev['actor_name']) ?></strong>
                                <span class="help-text"><?= dpp_e($ev['event_timestamp']) ?> UTC</span>
                            </div>
                            <?php if ($ev['event_data'] !== []): ?>
                                <div class="help-text" style="margin-bottom:0.35rem;">
                                    <?php
                                    $parts = [];
                                    foreach ($ev['event_data'] as $k => $v) {
                                        if ($v !== null && $v !== '') {
                                            $parts[] = $k . ': ' . (is_scalar($v) ? (string) $v : json_encode($v));
                                        }
                                    }
                                    echo dpp_e(implode(' · ', $parts));
                                    ?>
                                </div>
                            <?php endif; ?>
                            <div class="hash-chip" title="SHA-256 Tamper-Evident Event Hash">
                                hash: <?= dpp_e(substr($ev['event_hash'], 0, 20)) ?>… · prev: <?= dpp_e(substr($ev['previous_hash'], 0, 12)) ?>…
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <p class="help-text" style="margin-top:1rem;">Note: Event hashing is tamper-evident; unauthorized edits to stored lifecycle records cause chain verification to fail.</p>
        </section>

        <div class="grid-2">
            <section class="card">
                <div class="card-header"><h3>Repair &amp; Service History</h3></div>
                <?php if ($passport['repairs'] === []): ?>
                    <p class="help-text">No repair records yet.</p>
                <?php else: ?>
                    <?php foreach ($passport['repairs'] as $r): ?>
                        <div style="border-bottom:1px solid var(--border);padding-bottom:0.65rem;margin-bottom:0.65rem;">
                            <div><strong><?= dpp_e($r['repair_date']) ?></strong> · <?= dpp_e($r['repairer_org'] ?: $r['repairer_name']) ?></div>
                            <div class="help-text"><?= dpp_e($r['description']) ?></div>
                            <?php if (!empty($r['parts_replaced'])): ?>
                                <div class="help-text"><strong>Parts:</strong> <?= dpp_e($r['parts_replaced']) ?></div>
                            <?php endif; ?>
                            <div class="help-text"><strong>Condition After:</strong> <?= dpp_e($r['condition_after']) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <section class="card">
                <div class="card-header"><h3>Ownership &amp; End-of-Life</h3></div>
                <h4>Ownership Transfers (<?= count($passport['ownership_history']) ?>)</h4>
                <?php if ($passport['ownership_history'] === []): ?>
                    <p class="help-text">No transfers recorded.</p>
                <?php else: ?>
                    <ul style="padding-left:1.1rem;margin-top:0.25rem;">
                        <?php foreach ($passport['ownership_history'] as $ot): ?>
                            <li class="help-text">
                                <?= dpp_e($ot['transfer_date']) ?>: <?= dpp_e($ot['from_owner']) ?> → <?= dpp_e($ot['to_owner']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <h4 style="margin-top:1rem;">Recycling / Disposal</h4>
                <?php if ($passport['recycling'] === []): ?>
                    <p class="help-text">Product has not entered end-of-life recycling.</p>
                <?php else: ?>
                    <?php foreach ($passport['recycling'] as $rec): ?>
                        <div class="help-text">
                            <strong><?= dpp_e($rec['recycling_date']) ?></strong> · <?= dpp_e($rec['recycler_org'] ?: $rec['recycler_name']) ?><br>
                            Method: <?= dpp_e($rec['method']) ?><br>
                            <?php if ($rec['recovery_percentage'] !== null): ?>
                                Recovery: <strong><?= dpp_e($rec['recovery_percentage']) ?>%</strong>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>

    <aside>
        <div class="card qr-box">
            <h3 style="margin-top:0;">Passport QR Code</h3>
            <?= $qrSvg ?>
            <p class="help-text" style="margin:0.75rem 0 0.5rem;">Scan with any smartphone camera to resolve this passport.</p>
            <input id="passport-url-copy" type="text" readonly value="<?= dpp_e($p['passport_url']) ?>" style="font-size:0.78rem;margin-bottom:0.5rem;">
            <div class="no-print" style="display:flex;gap:0.5rem;">
                <button type="button" class="btn btn-sm btn-outline" data-copy-target="passport-url-copy">Copy URL</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">Print QR</button>
            </div>
        </div>

        <div class="card">
            <h3 style="margin-top:0;">Certificates &amp; Documents</h3>
            <?php if ($passport['documents'] === []): ?>
                <p class="help-text">No certificates uploaded.</p>
            <?php else: ?>
                <ul style="padding-left:1.1rem;">
                    <?php foreach ($passport['documents'] as $doc): ?>
                        <li>
                            <a href="download_doc.php?id=<?= (int) $doc['document_id'] ?>" target="_blank" rel="noopener">
                                <?= dpp_e($doc['original_name']) ?>
                            </a>
                            <span class="help-text">(<?= dpp_e($doc['doc_type']) ?>)</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($viewer && (dpp_is_admin($viewer) || ($p['manufacturer_id'] === (int) $viewer['user_id'] && dpp_has_role('MANUFACTURER', $viewer)))): ?>
                <form class="no-print" method="post" action="product_passport.php?id=<?= rawurlencode($p['product_id']) ?>" enctype="multipart/form-data" style="margin-top:0.75rem;">
                    <?= dpp_csrf_field() ?>
                    <input type="hidden" name="action" value="upload_doc">
                    <input type="hidden" name="product_id" value="<?= dpp_e($p['product_id']) ?>">
                    <input type="file" name="certificate" accept=".pdf,.png,.jpg,.jpeg,.webp" required style="margin-bottom:0.5rem;">
                    <button type="submit" class="btn btn-sm btn-outline">Upload Certificate</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($viewer !== null): ?>
            <div class="card no-print">
                <h3 style="margin-top:0;">Authorized Lifecycle Actions</h3>
                <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    <?php if (dpp_is_admin($viewer) || dpp_has_role('RESELLER', $viewer) || ($p['current_owner_id'] !== null && $p['current_owner_id'] === (int) $viewer['user_id'])): ?>
                        <a class="btn btn-sm btn-primary" href="ownership_transfer.php?id=<?= rawurlencode($p['product_id']) ?>">Transfer Ownership</a>
                    <?php endif; ?>
                    <?php if (dpp_has_role(['REPAIRER', 'ADMIN'], $viewer)): ?>
                        <a class="btn btn-sm btn-secondary" href="record_repair.php?id=<?= rawurlencode($p['product_id']) ?>">Record Repair / Service</a>
                    <?php endif; ?>
                    <?php if (dpp_has_role(['RESELLER', 'RECYCLER', 'ADMIN'], $viewer)): ?>
                        <a class="btn btn-sm btn-outline" href="record_lifecycle.php?id=<?= rawurlencode($p['product_id']) ?>">Record Resale / Recycling</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </aside>
</div>
<?php dpp_render_footer(); ?>
