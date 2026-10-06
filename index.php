<?php
/**
 * Landing Page & Public Product Passport Verification Entry
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/modules/products/ProductRepository.php';
require_once __DIR__ . '/sql/seed.sql.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    dpp_seed_database($pdo, dpp_config()['app_url']);
}

$productRepo = new ProductRepository($pdo);
$recentProducts = $productRepo->listAll(6);

dpp_render_header('Home', 'home');
?>
<section class="hero">
    <h1>Trusted Digital Identity &amp; Lifecycle Provenance for Physical Products</h1>
    <p>
        Register products, generate scannable QR-linked passports, track tamper-evident lifecycle events
        across manufacturers, owners, repair centers, resellers, and recyclers, and verify authenticity in seconds.
    </p>
    <form class="search-bar" action="product_passport.php" method="get">
        <input type="text" name="id" placeholder="Enter Product ID (e.g., DPP-20260815-ECOT0001)" required>
        <button type="submit" class="btn btn-primary">Lookup Passport</button>
        <a href="scan.php" class="btn btn-secondary">Scan QR Code</a>
    </form>
</section>

<section class="grid-3">
    <div class="card">
        <h3>Manufacturers</h3>
        <p class="help-text">Register products with batch info, material composition percentages, certificates, unique Product IDs, and QR codes.</p>
    </div>
    <div class="card">
        <h3>Consumers &amp; Resellers</h3>
        <p class="help-text">Verify authenticity, inspect materials &amp; provenance timelines, transfer ownership securely, and record circular resale.</p>
    </div>
    <div class="card">
        <h3>Repairers &amp; Recyclers</h3>
        <p class="help-text">Log authorized repairs, replacement parts, post-service condition, and end-of-life material recovery percentages.</p>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Registered Product Passports</h2>
        <a href="scan.php" class="btn btn-sm btn-outline">Open Verifier</a>
    </div>
    <?php if ($recentProducts === []): ?>
        <p class="help-text">No products registered yet. Log in as a Manufacturer to register the first product.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Name</th>
                        <th>Brand</th>
                        <th>Origin</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentProducts as $p): ?>
                        <tr>
                            <td><code><?= dpp_e($p['product_id']) ?></code></td>
                            <td><?= dpp_e($p['name']) ?></td>
                            <td><?= dpp_e($p['brand']) ?></td>
                            <td><?= dpp_e($p['origin']) ?></td>
                            <td><span class="badge badge-<?= dpp_e($p['status']) ?>"><?= dpp_e($p['status']) ?></span></td>
                            <td><a class="btn btn-sm btn-primary" href="product_passport.php?id=<?= rawurlencode((string) $p['product_id']) ?>">View Passport</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php dpp_render_footer(); ?>
