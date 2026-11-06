<?php
/**
 * Repair & Service Management Page (REPAIRER / ADMIN — SRS FR-7)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/repairs/RepairService.php';
require_once __DIR__ . '/modules/products/ProductService.php';

$user = dpp_require_role(['REPAIRER', 'ADMIN']);
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$productId = trim((string) ($_GET['id'] ?? $_POST['product_id'] ?? ''));
$productService = new ProductService($pdo);
$repairService = new RepairService($pdo);

$product = $productId !== '' ? $productService->getProductDetails($productId) : null;
$repairs = $product !== null ? $repairService->getRepairs($productId) : [];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    try {
        $repairService->recordRepair($productId, [
            'repair_date' => $_POST['repair_date'] ?? '',
            'description' => $_POST['description'] ?? '',
            'parts_replaced' => $_POST['parts_replaced'] ?? '',
            'condition_after' => $_POST['condition_after'] ?? '',
        ], $user);
        dpp_flash('success', "Repair record added to product {$productId}.");
        dpp_redirect('product_passport.php?id=' . rawurlencode($productId));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

dpp_render_header('Record Repair', 'repair');
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2>Repair &amp; Service Center</h2></div>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= dpp_e($error) ?></div>
        <?php endif; ?>

        <form method="get" action="record_repair.php" style="margin-bottom:1.25rem;">
            <label for="rep-lookup">Find Product by ID</label>
            <div style="display:flex;gap:0.5rem;">
                <input id="rep-lookup" type="text" name="id" value="<?= dpp_e($productId) ?>" placeholder="e.g., DPP-20260815-ECOT0001" required>
                <button type="submit" class="btn btn-outline">Load</button>
            </div>
        </form>

        <?php if ($product !== null): ?>
            <div class="alert alert-info">
                <strong><?= dpp_e($product['name']) ?></strong> · Current Condition: <strong><?= dpp_e($product['condition_status']) ?></strong>
            </div>
            <form method="post" action="record_repair.php?id=<?= rawurlencode($productId) ?>">
                <?= dpp_csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= dpp_e($productId) ?>">
                <div class="form-group">
                    <label for="rep-date">Repair Date *</label>
                    <input id="rep-date" type="date" name="repair_date" value="<?= dpp_e($_POST['repair_date'] ?? gmdate('Y-m-d')) ?>" required>
                </div>
                <div class="form-group">
                    <label for="rep-desc">Repair Description *</label>
                    <textarea id="rep-desc" name="description" rows="3" required placeholder="Describe diagnostics and service performed..."><?= dpp_e($_POST['description'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label for="rep-parts">Replacement Parts</label>
                    <input id="rep-parts" type="text" name="parts_replaced" value="<?= dpp_e($_POST['parts_replaced'] ?? '') ?>" placeholder="e.g., OEM Battery Module v2">
                </div>
                <div class="form-group">
                    <label for="rep-cond">Condition After Service *</label>
                    <select id="rep-cond" name="condition_after" required>
                        <option value="EXCELLENT">EXCELLENT</option>
                        <option value="GOOD" selected>GOOD</option>
                        <option value="FAIR">FAIR</option>
                        <option value="REFURBISHED_GRADE_A">REFURBISHED_GRADE_A</option>
                        <option value="NEEDS_INSPECTION">NEEDS_INSPECTION</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Record Repair &amp; Append Event</button>
            </form>
        <?php elseif ($productId !== ''): ?>
            <div class="alert alert-warning">Product ID <code><?= dpp_e($productId) ?></code> was not found.</div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h3>Existing Service History</h3></div>
        <?php if ($product === null): ?>
            <p class="help-text">Load a product to inspect its repair records.</p>
        <?php elseif ($repairs === []): ?>
            <p class="help-text">No repairs recorded yet.</p>
        <?php else: ?>
            <?php foreach ($repairs as $r): ?>
                <div style="border-bottom:1px solid var(--border);padding-bottom:0.75rem;margin-bottom:0.75rem;">
                    <strong><?= dpp_e($r['repair_date']) ?></strong> · <?= dpp_e($r['repairer_org'] ?: $r['repairer_name']) ?>
                    <p class="help-text" style="margin:0.25rem 0;"><?= dpp_e($r['description']) ?></p>
                    <span class="badge">After: <?= dpp_e($r['condition_after']) ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>
<?php dpp_render_footer(); ?>
