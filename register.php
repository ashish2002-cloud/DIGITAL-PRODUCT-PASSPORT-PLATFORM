<?php
/**
 * User Registration Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/users/UserService.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

if (dpp_current_user() !== null) {
    dpp_redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    try {
        $service = new UserService($pdo);
        $selectedRoles = $_POST['roles'] ?? ['CONSUMER'];
        $user = $service->register([
            'name' => $_POST['name'] ?? '',
            'username' => $_POST['username'] ?? '',
            'email' => $_POST['email'] ?? '',
            'password' => $_POST['password'] ?? '',
            'organization' => $_POST['organization'] ?? '',
            'roles' => $selectedRoles,
        ], false);
        dpp_login_user($user, $user['roles']);
        dpp_flash('success', 'Account created! Welcome to the Digital Product Passport Platform.');
        dpp_redirect('dashboard.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

dpp_render_header('Register');
?>
<section class="card" style="max-width: 680px; margin: 0 auto;">
    <div class="card-header"><h2>Create Account</h2></div>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= dpp_e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="register.php">
        <?= dpp_csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label for="reg-name">Full Name</label>
                <input id="reg-name" type="text" name="name" value="<?= dpp_e($_POST['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="reg-username">Username</label>
                <input id="reg-username" type="text" name="username" value="<?= dpp_e($_POST['username'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="reg-email">Email Address</label>
                <input id="reg-email" type="email" name="email" value="<?= dpp_e($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="reg-org">Organization (Optional)</label>
                <input id="reg-org" type="text" name="organization" value="<?= dpp_e($_POST['organization'] ?? '') ?>">
            </div>
            <div class="form-group full">
                <label for="reg-password">Password (min 8 characters)</label>
                <input id="reg-password" type="password" name="password" minlength="8" required>
            </div>
            <div class="form-group full">
                <label>Authorized Role(s)</label>
                <div style="display:flex;gap:1rem;flex-wrap:wrap;">
                    <?php foreach (DPP_PUBLIC_REGISTER_ROLES as $r): ?>
                        <label style="display:flex;align-items:center;gap:0.35rem;font-weight:500;">
                            <input type="checkbox" name="roles[]" value="<?= dpp_e($r) ?>" style="width:auto;" <?= $r === 'CONSUMER' && $_SERVER['REQUEST_METHOD'] !== 'POST' ? 'checked' : '' ?>>
                            <?= dpp_e($r) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="help-text">Administrator accounts are provisioned only by existing administrators.</p>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Register</button>
        <a href="login.php" class="btn btn-outline">Already have an account?</a>
    </form>
</section>
<?php dpp_render_footer(); ?>
