<?php
/**
 * Product Registration Page (MANUFACTURER / ADMIN)
 * Implements SRS Appendix 4.1 Use Case & FR-2 / FR-3 / FR-5.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/products/ProductService.php';

$user = dpp_require_role(['MANUFACTURER', 'ADMIN']);
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    try {
        $uploadedDoc = null;
        if (!empty($_FILES['certificate']) && ($_FILES['certificate']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $tempPid = 'DPP-' . gmdate('Ymd');
            $uploadedDoc = dpp_handle_document_upload($_FILES['certificate'], $tempPid);
        }

        $service = new ProductService($pdo);
        $product = $service->createProduct([
            'name' => $_POST['name'] ?? '',
            'category' => $_POST['category'] ?? '',
            'brand' => $_POST['brand'] ?? '',
            'manufacture_date' => $_POST['manufacture_date'] ?? '',
            'origin' => $_POST['origin'] ?? '',
            'batch_code' => $_POST['batch_code'] ?? '',
            'batch_facility' => $_POST['batch_facility'] ?? '',
            'batch_notes' => $_POST['batch_notes'] ?? '',
            'sustainability_notes' => $_POST['sustainability_notes'] ?? '',
            'internal_notes' => $_POST['internal_notes'] ?? '',
            'materials' => $_POST['materials'] ?? [],
        ], $user, $uploadedDoc);

        dpp_flash('success', "Product '{$product['name']}' registered with Product ID {$product['product_id']} and QR passport generated.");
        dpp_redirect('product_passport.php?id=' . rawurlencode((string) $product['product_id']));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

dpp_render_header('Register Product', 'create');
?>
<section class="card">
    <div class="card-header">
        <div>
            <h1 style="margin:0;">Register New Product</h1>
            <p class="help-text" style="margin:0.25rem 0 0;">Generates a globally unique Product ID, QR passport link, material breakdown, and initial MANUFACTURED provenance event.</p>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= dpp_e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="create_product.php" enctype="multipart/form-data">
        <?= dpp_csrf_field() ?>
        <h3>1. Core Product Information</h3>
        <div class="form-grid">
            <div class="form-group">
                <label for="prod-name">Product Name *</label>
                <input id="prod-name" type="text" name="name" value="<?= dpp_e($_POST['name'] ?? '') ?>" required placeholder="e.g., EcoVolt Modular Laptop">
            </div>
            <div class="form-group">
                <label for="prod-category">Category *</label>
                <input id="prod-category" type="text" name="category" value="<?= dpp_e($_POST['category'] ?? '') ?>" required placeholder="e.g., Electronics / Computing">
            </div>
            <div class="form-group">
                <label for="prod-brand">Brand / Manufacturer *</label>
                <input id="prod-brand" type="text" name="brand" value="<?= dpp_e($_POST['brand'] ?? ($user['organization'] ?: $user['name'])) ?>" required>
            </div>
            <div class="form-group">
                <label for="prod-date">Manufacturing Date *</label>
                <input id="prod-date" type="date" name="manufacture_date" value="<?= dpp_e($_POST['manufacture_date'] ?? gmdate('Y-m-d')) ?>" required>
            </div>
            <div class="form-group">
                <label for="prod-origin">Manufacturing Origin *</label>
                <input id="prod-origin" type="text" name="origin" value="<?= dpp_e($_POST['origin'] ?? '') ?>" required placeholder="e.g., Bengaluru, India">
            </div>
            <div class="form-group">
                <label for="prod-cert">Product Certificate / Image (Optional: PDF, PNG, JPG, WEBP)</label>
                <input id="prod-cert" type="file" name="certificate" accept=".pdf,.png,.jpg,.jpeg,.webp">
            </div>
            <div class="form-group full">
                <label for="prod-sust">Sustainability &amp; Repairability Notes</label>
                <textarea id="prod-sust" name="sustainability_notes" rows="2" placeholder="e.g., Modular battery, RoHS compliant, 70% recycled chassis"><?= dpp_e($_POST['sustainability_notes'] ?? '') ?></textarea>
            </div>
            <div class="form-group full">
                <label for="prod-internal">Internal Manufacturer Notes (Restricted from Public View)</label>
                <textarea id="prod-internal" name="internal_notes" rows="2" placeholder="Internal QA lot reference or factory calibration notes"><?= dpp_e($_POST['internal_notes'] ?? '') ?></textarea>
            </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--border);margin:1.25rem 0;">
        <h3>2. Batch Information (Optional)</h3>
        <div class="form-grid">
            <div class="form-group">
                <label for="batch-code">Batch Code</label>
                <input id="batch-code" type="text" name="batch_code" value="<?= dpp_e($_POST['batch_code'] ?? '') ?>" placeholder="e.g., BATCH-2026-09A">
            </div>
            <div class="form-group">
                <label for="batch-fac">Manufacturing Facility</label>
                <input id="batch-fac" type="text" name="batch_facility" value="<?= dpp_e($_POST['batch_facility'] ?? '') ?>" placeholder="e.g., Plant #2 Assembly Line">
            </div>
            <div class="form-group full">
                <label for="batch-notes">Batch Notes</label>
                <input id="batch-notes" type="text" name="batch_notes" value="<?= dpp_e($_POST['batch_notes'] ?? '') ?>" placeholder="Quality standards or production run notes">
            </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--border);margin:1.25rem 0;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
            <h3 style="margin:0;">3. Material Composition</h3>
            <button type="button" id="add-material-row" class="btn btn-sm btn-outline">+ Add Material</button>
        </div>
        <div id="materials-rows">
            <div class="material-row form-grid" style="margin-bottom:0.75rem;padding:0.75rem;background:#f8fafc;border-radius:8px;">
                <div>
                    <label>Material Type</label>
                    <input type="text" name="materials[0][material_type]" placeholder="e.g., Recycled Aluminum 6061">
                </div>
                <div>
                    <label>Percentage (%)</label>
                    <input type="number" step="0.01" min="0.01" max="100" name="materials[0][percentage]" placeholder="e.g., 55">
                </div>
                <div>
                    <label>Source / Supplier</label>
                    <input type="text" name="materials[0][source]" placeholder="e.g., Certified Secondary Smelter">
                </div>
                <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:0.5rem;">
                    <label style="display:flex;align-items:center;gap:0.4rem;margin:0;cursor:pointer;">
                        <input type="checkbox" name="materials[0][is_recycled]" value="1" style="width:auto;"> Recycled Source
                    </label>
                    <button type="button" class="btn btn-sm btn-outline remove-material-row">Remove</button>
                </div>
            </div>
        </div>

        <div style="margin-top:1.5rem;display:flex;gap:0.75rem;">
            <button type="submit" class="btn btn-primary">Register Product &amp; Generate QR</button>
            <a href="dashboard.php" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</section>
<?php dpp_render_footer(); ?>
