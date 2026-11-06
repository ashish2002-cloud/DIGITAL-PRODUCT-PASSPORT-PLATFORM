<?php
/**
 * Resale & Recycling Management Page (RESELLER / RECYCLER / ADMIN — SRS FR-8)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/recycling/RecyclingService.php';
require_once __DIR__ . '/modules/products/ProductService.php';

$user = dpp_require_role(['RESELLER', 'RECYCLER', 'ADMIN']);
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$productId = trim((string) ($_GET['id'] ?? $_POST['product_id'] ?? ''));
$productService = new ProductService($pdo);
$recyclingService = new RecyclingService($pdo);
$product = $productId !== '' ? $productService->getProductDetails($productId) : null;

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    $op = (string) ($_POST['operation'] ?? '');
    try {
        if ($op === 'resale') {
            $recyclingService->recordResale($productId, [
                'condition_grade' => $_POST['condition_grade'] ?? '',
                'to_owner' => $_POST['to_owner'] ?? '',
                'notes' => $_POST['notes'] ?? '',
            ], $user);
            dpp_flash('success', "Resale event recorded for {$productId}.");
        } elseif ($op === 'recycling') {
            $recyclingService->recordRecycling($productId, [
                'recycling_date' => $_POST['recycling_date'] ?? '',
                'method' => $_POST['method'] ?? '',
                'recovery_percentage' => $_POST['recovery_percentage'] ?? '',
                'notes' => $_POST['notes'] ?? '',
            ], $user);
            dpp_flash('success', "Recycling / end-of-life event recorded for {$productId}.");
        } else {
            throw new InvalidArgumentException('Unknown operation.');
        }
        dpp_redirect('product_passport.php?id=' . rawurlencode($productId));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

dpp_render_header('Resale & Recycling', 'lifecycle');
?>
<section class="card">
    <div class="card-header"><h2>Resale &amp; End-of-Life Recycling</h2></div>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= dpp_e($error) ?></div>
    <?php endif; ?>

    <form method="get" action="record_lifecycle.php" style="max-width:460px;margin-bottom:1rem;">
        <label for="lc-lookup">Find Product by ID</label>
        <div style="display:flex;gap:0.5rem;">
            <input id="lc-lookup" type="text" name="id" value="<?= dpp_e($productId) ?>" placeholder="e.g., DPP-20260815-ECOT0001" required>
            <button type="submit" class="btn btn-outline">Load</button>
        </div>
    </form>

    <?php if ($product !== null): ?>
        <div class="alert alert-info">
            <strong><?= dpp_e($product['name']) ?></strong> (<code><?= dpp_e($product['product_id']) ?></code>) ·
            Current Status: <span class="badge badge-<?= dpp_e($product['status']) ?>"><?= dpp_e($product['status']) ?></span>
        </div>

        <div class="grid-2">
            <?php if (dpp_has_role(['RESELLER', 'ADMIN'], $user)): ?>
                <div class="card" style="margin-bottom:0;">
                    <h3>Record Resale Event (RESELLER)</h3>
                    <form method="post" action="record_lifecycle.php?id=<?= rawurlencode($productId) ?>">
                        <?= dpp_csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= dpp_e($productId) ?>">
                        <input type="hidden" name="operation" value="resale">
                        <div class="form-group">
                            <label>Condition Grade</label>
                            <select name="condition_grade">
                                <option value="REFURBISHED_GRADE_A">REFURBISHED_GRADE_A</option>
                                <option value="REFURBISHED_GRADE_B">REFURBISHED_GRADE_B</option>
                                <option value="USED_GOOD">USED_GOOD</option>
                                <option value="USED_FAIR">USED_FAIR</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Buyer Username / Email (Optional)</label>
                            <input type="text" name="to_owner" placeholder="If transferring directly to a buyer">
                        </div>
                        <div class="form-group">
                            <label>Resale Notes</label>
                            <textarea name="notes" rows="2" placeholder="Inspection checklist or warranty notes"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Record Resale</button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if (dpp_has_role(['RECYCLER', 'ADMIN'], $user)): ?>
                <div class="card" style="margin-bottom:0;">
                    <h3>Record Recycling / Disposal (RECYCLER)</h3>
                    <form method="post" action="record_lifecycle.php?id=<?= rawurlencode($productId) ?>">
                        <?= dpp_csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= dpp_e($productId) ?>">
                        <input type="hidden" name="operation" value="recycling">
                        <div class="form-group">
                            <label>Recycling Date *</label>
                            <input type="date" name="recycling_date" value="<?= dpp_e(gmdate('Y-m-d')) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Method *</label>
                            <input type="text" name="method" required placeholder="e.g., Hydrometallurgical closed-loop recovery">
                        </div>
                        <div class="form-group">
                            <label>Material Recovery Percentage (0-100)</label>
                            <input type="number" step="0.01" min="0" max="100" name="recovery_percentage" placeholder="e.g., 92.5">
                        </div>
                        <div class="form-group">
                            <label>Disposal / Recovery Notes</label>
                            <textarea name="notes" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Record Recycling</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif ($productId !== ''): ?>
        <div class="alert alert-warning">Product ID <code><?= dpp_e($productId) ?></code> was not found.</div>
    <?php endif; ?>
</section>
<?php dpp_render_footer(); ?>
