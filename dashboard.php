<?php
/**
 * Role-Specific Dashboard & Guidance (SRS §2.6, NFR-4.1)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/products/ProductService.php';
require_once __DIR__ . '/modules/verification/VerificationService.php';

$user = dpp_require_login();
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$productService = new ProductService($pdo);
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$products = $searchQuery !== ''
    ? $productService->search($searchQuery)
    : $productService->listForDashboard($user);

$roleGuides = [
    'ADMIN' => 'Manage platform users and multi-role assignments, inspect hash-chain integrity, and monitor suspicious QR scan alerts.',
    'MANUFACTURER' => 'Register new products with batch details, material compositions, and certificates. Each product receives a unique Product ID, QR code, and genesis MANUFACTURED event.',
    'CONSUMER' => 'Verify product authenticity via QR scan or Product ID, review material provenance, and transfer ownership securely to another registered user.',
    'REPAIRER' => 'Look up any registered product by its Product ID to record service dates, repair descriptions, replacement parts, and updated post-service condition.',
    'RESELLER' => 'Verify product provenance before resale, grade condition, and record RESOLD lifecycle events or circular ownership transfers.',
    'RECYCLER' => 'Verify end-of-life products and record recycling/disposal method and material recovery percentages.',
];

dpp_render_header('Dashboard', 'dashboard');
?>
<div class="card">
    <div class="card-header">
        <div>
            <h1 style="margin:0;">Dashboard</h1>
            <p class="help-text" style="margin:0.25rem 0 0;">
                Signed in as <strong><?= dpp_e($user['name']) ?></strong>
                (<code><?= dpp_e($user['username']) ?></code>) · Roles: <strong><?= dpp_e(implode(', ', $user['roles'])) ?></strong>
            </p>
        </div>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <?php if (dpp_has_role(['MANUFACTURER', 'ADMIN'], $user)): ?>
                <a href="create_product.php" class="btn btn-primary">+ Register Product</a>
            <?php endif; ?>
            <a href="scan.php" class="btn btn-secondary">Scan / Verify QR</a>
            <a href="ownership_transfer.php" class="btn btn-outline">Transfer Ownership</a>
            <?php if (dpp_has_role(['REPAIRER', 'ADMIN'], $user)): ?>
                <a href="record_repair.php" class="btn btn-outline">Log Repair</a>
            <?php endif; ?>
            <?php if (dpp_has_role(['RESELLER', 'RECYCLER', 'ADMIN'], $user)): ?>
                <a href="record_lifecycle.php" class="btn btn-outline">Resale / Recycle</a>
            <?php endif; ?>
            <?php if (dpp_is_admin($user)): ?>
                <a href="admin_users.php" class="btn btn-outline">Admin Console</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid-2">
        <?php foreach ($user['roles'] as $role): ?>
            <div class="alert alert-info" style="margin-bottom:0;">
                <strong><?= dpp_e($role) ?> Workflow Guide:</strong>
                <?= dpp_e($roleGuides[$role] ?? 'Use the navigation links above to view and verify product passports.') ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= $searchQuery !== '' ? 'Search Results' : 'Relevant Products' ?></h2>
        <form method="get" action="dashboard.php" style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <input type="text" name="q" value="<?= dpp_e($searchQuery) ?>" placeholder="Search Product ID, name, brand..." style="width:260px;">
            <button type="submit" class="btn btn-sm btn-primary">Search</button>
            <?php if ($searchQuery !== ''): ?>
                <a href="dashboard.php" class="btn btn-sm btn-outline">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($products === []): ?>
        <p class="help-text">No matching products found.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Manufacturer</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Condition</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $p): ?>
                        <tr>
                            <td><code><?= dpp_e($p['product_id']) ?></code></td>
                            <td><strong><?= dpp_e($p['name']) ?></strong></td>
                            <td><?= dpp_e($p['category']) ?></td>
                            <td><?= dpp_e($p['manufacturer_name']) ?></td>
                            <td><?= dpp_e($p['manufacture_date']) ?></td>
                            <td><span class="badge badge-<?= dpp_e($p['status']) ?>"><?= dpp_e($p['status']) ?></span></td>
                            <td><?= dpp_e($p['condition_status']) ?></td>
                            <td style="white-space:nowrap;">
                                <a class="btn btn-sm btn-primary" href="product_passport.php?id=<?= rawurlencode((string) $p['product_id']) ?>">Passport</a>
                                <?php if (dpp_is_admin($user) || ((int) $p['manufacturer_id'] === (int) $user['user_id'] && dpp_has_role('MANUFACTURER', $user))): ?>
                                    <a class="btn btn-sm btn-outline" href="edit_product.php?id=<?= rawurlencode((string) $p['product_id']) ?>">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php dpp_render_footer(); ?>
