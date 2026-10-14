<?php
/**
 * Edit Product Metadata & Materials (Creating MANUFACTURER / ADMIN)
 * Preserves historical lifecycle events without overwriting provenance.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/products/ProductService.php';

$user = dpp_require_role(['MANUFACTURER', 'ADMIN']);
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$productId = trim((string) ($_GET['id'] ?? $_POST['product_id'] ?? ''));
$service = new ProductService($pdo);
$product = $productId !== '' ? $service->getProductDetails($productId) : null;

if ($product === null) {
    http_response_code(404);
    dpp_render_header('Product Not Found');
    echo '<div class="card"><h1>Product Not Found</h1><p><a class="btn btn-primary" href="dashboard.php">Back to Dashboard</a></p></div>';
    dpp_render_footer();
    exit;
}

if (!dpp_is_admin($user) && (int) $product['manufacturer_id'] !== (int) $user['user_id']) {
    http_response_code(403);
    dpp_render_header('Forbidden');
    echo '<div class="card"><h1>403 — Access Denied</h1><p>You can only edit products you registered.</p></div>';
    dpp_render_footer();
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    try {
        $service->updateProduct($productId, [
            'name' => $_POST['name'] ?? '',
            'category' => $_POST['category'] ?? '',
            'brand' => $_POST['brand'] ?? '',
            'manufacture_date' => $_POST['manufacture_date'] ?? '',
            'origin' => $_POST['origin'] ?? '',
            'sustainability_notes' => $_POST['sustainability_notes'] ?? '',
            'internal_notes' => $_POST['internal_notes'] ?? '',
            'materials' => $_POST['materials'] ?? [],
        ], $user);
        dpp_flash('success', 'Product details and materials updated.');
        dpp_redirect('product_passport.php?id=' . rawurlencode($productId));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$materials = $product['materials'] ?: [['material_type' => '', 'percentage' => '', 'source' => '', 'is_recycled' => 0]];

dpp_render_header('Edit Product');
?>
<section class="card">
    <div class="card-header">
        <div>
            <h1 style="margin:0;">Edit Product <code><?= dpp_e($productId) ?></code></h1>
            <p class="help-text" style="margin:0.25rem 0 0;">Historical lifecycle events remain immutable and preserved.</p>
        </div>
        <a href="product_passport.php?id=<?= rawurlencode($productId) ?>" class="btn btn-sm btn-outline">View Passport</a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= dpp_e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="edit_product.php?id=<?= rawurlencode($productId) ?>">
        <?= dpp_csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= dpp_e($productId) ?>">
        <div class="form-grid">
            <div class="form-group">
                <label>Product Name *</label>
                <input type="text" name="name" value="<?= dpp_e($_POST['name'] ?? $product['name']) ?>" required>
            </div>
            <div class="form-group">
                <label>Category *</label>
                <input type="text" name="category" value="<?= dpp_e($_POST['category'] ?? $product['category']) ?>" required>
            </div>
            <div class="form-group">
                <label>Brand *</label>
                <input type="text" name="brand" value="<?= dpp_e($_POST['brand'] ?? $product['brand']) ?>" required>
            </div>
            <div class="form-group">
                <label>Manufacturing Date *</label>
                <input type="date" name="manufacture_date" value="<?= dpp_e($_POST['manufacture_date'] ?? $product['manufacture_date']) ?>" required>
            </div>
            <div class="form-group full">
                <label>Origin *</label>
                <input type="text" name="origin" value="<?= dpp_e($_POST['origin'] ?? $product['origin']) ?>" required>
            </div>
            <div class="form-group full">
                <label>Sustainability Notes</label>
                <textarea name="sustainability_notes" rows="2"><?= dpp_e($_POST['sustainability_notes'] ?? $product['sustainability_notes']) ?></textarea>
            </div>
            <div class="form-group full">
                <label>Internal Manufacturer Notes (Restricted)</label>
                <textarea name="internal_notes" rows="2"><?= dpp_e($_POST['internal_notes'] ?? $product['internal_notes']) ?></textarea>
            </div>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;margin:1rem 0 0.75rem;">
            <h3 style="margin:0;">Materials</h3>
            <button type="button" id="add-material-row" class="btn btn-sm btn-outline">+ Add Material</button>
        </div>
        <div id="materials-rows">
            <?php foreach ($materials as $idx => $mat): ?>
                <div class="material-row form-grid" style="margin-bottom:0.75rem;padding:0.75rem;background:#f8fafc;border-radius:8px;">
                    <div>
                        <label>Material Type</label>
                        <input type="text" name="materials[<?= (int) $idx ?>][material_type]" value="<?= dpp_e($mat['material_type']) ?>">
                    </div>
                    <div>
                        <label>Percentage (%)</label>
                        <input type="number" step="0.01" min="0.01" max="100" name="materials[<?= (int) $idx ?>][percentage]" value="<?= dpp_e($mat['percentage']) ?>">
                    </div>
                    <div>
                        <label>Source / Supplier</label>
                        <input type="text" name="materials[<?= (int) $idx ?>][source]" value="<?= dpp_e($mat['source']) ?>">
                    </div>
                    <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:0.5rem;">
                        <label style="display:flex;align-items:center;gap:0.4rem;margin:0;cursor:pointer;">
                            <input type="checkbox" name="materials[<?= (int) $idx ?>][is_recycled]" value="1" style="width:auto;" <?= !empty($mat['is_recycled']) ? 'checked' : '' ?>> Recycled Source
                        </label>
                        <button type="button" class="btn btn-sm btn-outline remove-material-row">Remove</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="margin-top:1.5rem;display:flex;gap:0.75rem;">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="product_passport.php?id=<?= rawurlencode($productId) ?>" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</section>
<?php dpp_render_footer(); ?>
