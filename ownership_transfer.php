<?php
/**
 * Ownership Transfer Workflow Page (SRS FR-6)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/ownership/OwnershipService.php';
require_once __DIR__ . '/modules/products/ProductService.php';

$user = dpp_require_login();
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$productId = trim((string) ($_GET['id'] ?? $_POST['product_id'] ?? ''));
$productService = new ProductService($pdo);
$ownershipService = new OwnershipService($pdo);

$product = $productId !== '' ? $productService->getProductDetails($productId) : null;
$history = $product !== null ? $ownershipService->getHistory($productId) : [];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    try {
        $result = $ownershipService->transferOwnership(
            $productId,
            (string) ($_POST['to_owner'] ?? ''),
            $user,
            (string) ($_POST['notes'] ?? ''),
            (string) ($_POST['event_type'] ?? 'SOLD')
        );
        dpp_flash('success', "Ownership transferred for {$result['product_id']}.");
        dpp_redirect('product_passport.php?id=' . rawurlencode($productId));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

dpp_render_header('Transfer Ownership', 'ownership');
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2>Transfer Product Ownership</h2></div>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= dpp_e($error) ?></div>
        <?php endif; ?>

        <form method="get" action="ownership_transfer.php" style="margin-bottom:1.25rem;">
            <label for="ot-lookup">Find Product by ID</label>
            <div style="display:flex;gap:0.5rem;">
                <input id="ot-lookup" type="text" name="id" value="<?= dpp_e($productId) ?>" placeholder="e.g., DPP-20260815-ECOT0001" required>
                <button type="submit" class="btn btn-outline">Load</button>
            </div>
        </form>

        <?php if ($product !== null): ?>
            <div class="alert alert-info">
                <strong><?= dpp_e($product['name']) ?></strong> (<code><?= dpp_e($product['product_id']) ?></code>) · Status: <strong><?= dpp_e($product['status']) ?></strong>
            </div>
            <form method="post" action="ownership_transfer.php?id=<?= rawurlencode($productId) ?>">
                <?= dpp_csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= dpp_e($productId) ?>">
                <div class="form-group">
                    <label for="to-owner">Destination Owner (Username or Email) *</label>
                    <input id="to-owner" type="text" name="to_owner" required placeholder="e.g., consumer or priya@consumer.local">
                </div>
                <?php if (dpp_has_role(['RESELLER', 'ADMIN'], $user)): ?>
                    <div class="form-group">
                        <label for="ot-type">Transfer Event Type</label>
                        <select id="ot-type" name="event_type">
                            <option value="SOLD">SOLD (Initial / Direct Sale)</option>
                            <option value="RESOLD">RESOLD (Certified Resale)</option>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="ot-notes">Transfer Notes (Optional)</label>
                    <textarea id="ot-notes" name="notes" rows="2" placeholder="Invoice reference, warranty transfer notes..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Confirm Ownership Transfer</button>
            </form>
        <?php elseif ($productId !== ''): ?>
            <div class="alert alert-warning">Product ID <code><?= dpp_e($productId) ?></code> was not found.</div>
        <?php else: ?>
            <p class="help-text">Enter a Product ID above to initiate an authorized ownership transfer.</p>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h3>Ownership History</h3></div>
        <?php if ($product === null): ?>
            <p class="help-text">Load a product to inspect its ownership history.</p>
        <?php elseif ($history === []): ?>
            <p class="help-text">No ownership transfers recorded yet for this product.</p>
        <?php else: ?>
            <?php
            $canSeeNames = dpp_is_admin($user) || ($product['current_owner_id'] !== null && (int) $product['current_owner_id'] === (int) $user['user_id']);
            ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th>From</th><th>To</th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td><?= dpp_e($row['transfer_date']) ?></td>
                                <td><?= dpp_e($canSeeNames ? ($row['from_owner_name'] ?? 'Manufacturer') : 'Protected Party') ?></td>
                                <td><?= dpp_e($canSeeNames ? $row['to_owner_name'] : 'Protected Owner') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php dpp_render_footer(); ?>
