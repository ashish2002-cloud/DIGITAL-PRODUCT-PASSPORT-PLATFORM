<?php
/**
 * Administrator Console: User/Role Management, Integrity Audit & Anomaly Alerts (ADMIN)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/users/UserService.php';
require_once __DIR__ . '/modules/products/ProductRepository.php';
require_once __DIR__ . '/modules/lifecycle/LifecycleService.php';
require_once __DIR__ . '/modules/verification/VerificationService.php';

$admin = dpp_require_role('ADMIN');
$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$userService = new UserService($pdo);
$verService = new VerificationService($pdo);
$productRepo = new ProductRepository($pdo);
$lifecycleService = new LifecycleService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'update_roles') {
            $uid = (int) ($_POST['user_id'] ?? 0);
            $roles = (array) ($_POST['roles'] ?? []);
            $userService->updateUserRoles($uid, $roles, $admin);
            dpp_flash('success', "Updated roles for user #{$uid}.");
        } elseif ($action === 'toggle_active') {
            $uid = (int) ($_POST['user_id'] ?? 0);
            $active = ((int) ($_POST['active'] ?? 0)) === 1;
            $userService->setActiveStatus($uid, $active, $admin);
            dpp_flash('success', 'User account status updated.');
        }
    } catch (Throwable $e) {
        dpp_flash('danger', $e->getMessage());
    }
    dpp_redirect('admin_users.php');
}

$users = $userService->listUsers();
$suspicious = $verService->listSuspiciousProducts();
$allProducts = $productRepo->listAll(100);

dpp_render_header('Admin Console', 'admin');
?>
<div class="grid-3">
    <div class="card">
        <div class="stat-label">Registered Users</div>
        <div class="stat-value"><?= count($users) ?></div>
    </div>
    <div class="card">
        <div class="stat-label">Registered Products</div>
        <div class="stat-value"><?= count($allProducts) ?></div>
    </div>
    <div class="card">
        <div class="stat-label">Suspicious Scan Alerts</div>
        <div class="stat-value"><?= count($suspicious) ?></div>
    </div>
</div>

<?php if ($suspicious !== []): ?>
    <section class="card">
        <div class="card-header"><h2>Suspicious QR Scan Activity Alerts</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Product ID</th><th>Name</th><th>Status</th><th>Recent Scans</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($suspicious as $s): ?>
                        <tr>
                            <td><code><?= dpp_e($s['product_id']) ?></code></td>
                            <td><?= dpp_e($s['name']) ?></td>
                            <td><?= dpp_e($s['status']) ?></td>
                            <td><strong><?= (int) $s['recent_scans'] ?></strong></td>
                            <td><a class="btn btn-sm btn-outline" href="product_passport.php?id=<?= rawurlencode((string) $s['product_id']) ?>">Inspect</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2>User &amp; Role Management</h2></div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>ID</th><th>User</th><th>Email</th><th>Assigned Roles</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>#<?= (int) $u['user_id'] ?></td>
                        <td>
                            <strong><?= dpp_e($u['name']) ?></strong><br>
                            <span class="help-text"><code><?= dpp_e($u['username']) ?></code></span>
                        </td>
                        <td><?= dpp_e($u['email']) ?></td>
                        <td>
                            <form method="post" action="admin_users.php" style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
                                <?= dpp_csrf_field() ?>
                                <input type="hidden" name="action" value="update_roles">
                                <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                <?php foreach (DPP_ROLES as $r): ?>
                                    <label style="display:flex;align-items:center;gap:0.25rem;font-size:0.78rem;margin:0;">
                                        <input type="checkbox" name="roles[]" value="<?= dpp_e($r) ?>" style="width:auto;" <?= in_array($r, $u['roles'], true) ? 'checked' : '' ?>>
                                        <?= dpp_e($r) ?>
                                    </label>
                                <?php endforeach; ?>
                                <button type="submit" class="btn btn-sm btn-outline">Save Roles</button>
                            </form>
                        </td>
                        <td><?= (int) $u['is_active'] === 1 ? '<span class="badge badge-VALID">Active</span>' : '<span class="badge badge-TAMPER_DETECTED">Inactive</span>' ?></td>
                        <td>
                            <form method="post" action="admin_users.php">
                                <?= dpp_csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                <input type="hidden" name="active" value="<?= (int) $u['is_active'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-sm btn-outline">
                                    <?= (int) $u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-header"><h2>Provenance Hash-Chain Audit</h2></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Product ID</th><th>Name</th><th>Events</th><th>Chain Integrity</th><th>Inspect</th></tr></thead>
            <tbody>
                <?php foreach ($allProducts as $p): ?>
                    <?php $c = $lifecycleService->verifyChain((string) $p['product_id']); ?>
                    <tr>
                        <td><code><?= dpp_e($p['product_id']) ?></code></td>
                        <td><?= dpp_e($p['name']) ?></td>
                        <td><?= (int) $c['event_count'] ?></td>
                        <td>
                            <span class="badge badge-<?= $c['valid'] ? 'VALID' : 'TAMPER_DETECTED' ?>">
                                <?= $c['valid'] ? 'INTACT' : 'TAMPER DETECTED' ?>
                            </span>
                        </td>
                        <td><a class="btn btn-sm btn-outline" href="product_passport.php?id=<?= rawurlencode((string) $p['product_id']) ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php dpp_render_footer(); ?>
