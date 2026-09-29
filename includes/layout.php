<?php
/**
 * Shared HTML Layout Renderer (Header, Navigation, Flashes, Footer)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function dpp_render_header(string $title, string $activePage = ''): void
{
    $user = dpp_current_user();
    $appName = dpp_config()['app_name'];
    $flashes = dpp_get_flashes();
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= dpp_e($title) ?> — <?= dpp_e($appName) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
    <div class="container topbar-inner">
        <a class="brand" href="index.php">
            <span class="brand-mark">DPP</span>
            <span class="brand-text">Digital Product Passport</span>
        </a>
        <button class="nav-toggle" type="button" aria-label="Toggle navigation" onclick="document.getElementById('main-nav').classList.toggle('open')">☰</button>
        <nav id="main-nav" class="main-nav">
            <a href="index.php" class="<?= $activePage === 'home' ? 'active' : '' ?>">Home</a>
            <a href="scan.php" class="<?= $activePage === 'scan' ? 'active' : '' ?>">Scan / Verify</a>
            <?php if ($user !== null): ?>
                <a href="dashboard.php" class="<?= $activePage === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
                <?php if (dpp_has_role(['MANUFACTURER', 'ADMIN'], $user)): ?>
                    <a href="create_product.php" class="<?= $activePage === 'create' ? 'active' : '' ?>">Register Product</a>
                <?php endif; ?>
                <a href="ownership_transfer.php" class="<?= $activePage === 'ownership' ? 'active' : '' ?>">Ownership</a>
                <?php if (dpp_has_role(['REPAIRER', 'ADMIN'], $user)): ?>
                    <a href="record_repair.php" class="<?= $activePage === 'repair' ? 'active' : '' ?>">Repairs</a>
                <?php endif; ?>
                <?php if (dpp_has_role(['RESELLER', 'RECYCLER', 'ADMIN'], $user)): ?>
                    <a href="record_lifecycle.php" class="<?= $activePage === 'lifecycle' ? 'active' : '' ?>">Resale / Recycle</a>
                <?php endif; ?>
                <?php if (dpp_is_admin($user)): ?>
                    <a href="admin_users.php" class="<?= $activePage === 'admin' ? 'active' : '' ?>">Admin</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>
        <div class="nav-user">
            <?php if ($user !== null): ?>
                <span class="role-pill"><?= dpp_e(implode(' · ', $user['roles'])) ?></span>
                <span class="user-name"><?= dpp_e($user['name']) ?></span>
                <form method="post" action="logout.php" class="inline-form">
                    <?= dpp_csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline">Logout</button>
                </form>
            <?php else: ?>
                <a href="login.php" class="btn btn-sm btn-outline">Login</a>
                <a href="register.php" class="btn btn-sm btn-primary">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<main class="container main-content">
    <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= dpp_e($f['type']) ?>" role="alert">
            <?= dpp_e($f['message']) ?>
        </div>
    <?php endforeach; ?>
    <?php
}

function dpp_render_footer(): void
{
    ?>
</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <div>
            <strong>Digital Product Passport Platform</strong> · IEEE 830 SRS &amp; Modular PHP/MySQL Architecture
        </div>
        <div class="footer-links">
            <a href="scan.php">Verify Product</a>
            <a href="product_passport.php?id=DPP-20260815-ECOT0001">Sample Passport</a>
            <a href="api/passports/DPP-20260815-ECOT0001">Sample API</a>
        </div>
    </div>
</footer>
<script src="assets/js/app.js"></script>
</body>
</html>
<?php
}
