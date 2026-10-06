<?php
/**
 * User Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/users/UserService.php';
require_once __DIR__ . '/sql/seed.sql.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    dpp_seed_database($pdo, dpp_config()['app_url']);
}

if (dpp_current_user() !== null) {
    dpp_redirect('dashboard.php');
}

$error = '';
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? 'dashboard.php');
if (!preg_match('/^[A-Za-z0-9_.\-\/?=&%]+$/', $next) || str_contains($next, '://')) {
    $next = 'dashboard.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    try {
        $service = new UserService($pdo);
        $user = $service->authenticate((string) ($_POST['identifier'] ?? ''), (string) ($_POST['password'] ?? ''));
        dpp_login_user($user, $user['roles']);
        dpp_flash('success', 'Welcome back, ' . $user['name'] . '.');
        dpp_redirect($next);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

dpp_render_header('Login');
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2>Sign In</h2></div>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= dpp_e($error) ?></div>
        <?php endif; ?>
        <form method="post" action="login.php">
            <?= dpp_csrf_field() ?>
            <input type="hidden" name="next" value="<?= dpp_e($next) ?>">
            <div class="form-group">
                <label for="login-identifier">Username or Email</label>
                <input id="login-identifier" type="text" name="identifier" required autocomplete="username">
            </div>
            <div class="form-group">
                <label for="login-password">Password</label>
                <input id="login-password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary">Login</button>
            <a href="register.php" class="btn btn-outline">Create Account</a>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h3>Demo Accounts (All 6 Roles)</h3></div>
        <p class="help-text">Click a role below to pre-fill credentials for testing and demonstration:</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Role</th><th>Username</th><th>Quick Fill</th></tr>
                </thead>
                <tbody>
                    <tr><td>ADMIN</td><td><code>admin</code></td><td><button type="button" class="btn btn-sm btn-outline" data-demo-user="admin" data-demo-pass="Admin@1234">Fill</button></td></tr>
                    <tr><td>MANUFACTURER</td><td><code>manufacturer</code></td><td><button type="button" class="btn btn-sm btn-outline" data-demo-user="manufacturer" data-demo-pass="Mfg@1234">Fill</button></td></tr>
                    <tr><td>CONSUMER</td><td><code>consumer</code></td><td><button type="button" class="btn btn-sm btn-outline" data-demo-user="consumer" data-demo-pass="Consumer@1234">Fill</button></td></tr>
                    <tr><td>REPAIRER</td><td><code>repairer</code></td><td><button type="button" class="btn btn-sm btn-outline" data-demo-user="repairer" data-demo-pass="Repair@1234">Fill</button></td></tr>
                    <tr><td>RESELLER</td><td><code>reseller</code></td><td><button type="button" class="btn btn-sm btn-outline" data-demo-user="reseller" data-demo-pass="Resell@1234">Fill</button></td></tr>
                    <tr><td>RECYCLER</td><td><code>recycler</code></td><td><button type="button" class="btn btn-sm btn-outline" data-demo-user="recycler" data-demo-pass="Recycle@1234">Fill</button></td></tr>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php dpp_render_footer(); ?>
