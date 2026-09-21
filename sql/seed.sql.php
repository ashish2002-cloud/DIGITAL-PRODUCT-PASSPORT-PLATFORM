<?php
/**
 * Database Seeder Script (Works with both MySQL and SQLite via PDO)
 * Populates demo accounts for all 6 roles, a batch, sample products,
 * materials, tamper-evident lifecycle events, ownership transfer, repair, and recycling.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/lifecycle/LifecycleService.php';

function dpp_seed_database(PDO $pdo, string $baseUrl = 'http://localhost:8000'): void
{
    $existing = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($existing > 0) {
        return;
    }

    $now = dpp_utc_now();

    $demoUsers = [
        [
            'name' => 'Platform Administrator',
            'username' => 'admin',
            'email' => 'admin@dpp.local',
            'password' => 'Admin@1234',
            'role' => 'ADMIN',
            'roles' => ['ADMIN'],
            'organization' => 'DPP Governance Authority',
            'api_token' => 'dpp_demo_admin_token',
        ],
        [
            'name' => 'EcoTech Manufacturing Ltd.',
            'username' => 'manufacturer',
            'email' => 'mfg@ecotech.local',
            'password' => 'Mfg@1234',
            'role' => 'MANUFACTURER',
            'roles' => ['MANUFACTURER'],
            'organization' => 'EcoTech Manufacturing Ltd.',
            'api_token' => 'dpp_demo_mfg_token',
        ],
        [
            'name' => 'Aarav Sharma',
            'username' => 'consumer',
            'email' => 'aarav@consumer.local',
            'password' => 'Consumer@1234',
            'role' => 'CONSUMER',
            'roles' => ['CONSUMER'],
            'organization' => null,
            'api_token' => 'dpp_demo_consumer_token',
        ],
        [
            'name' => 'Priya Nair',
            'username' => 'consumer2',
            'email' => 'priya@consumer.local',
            'password' => 'Consumer@1234',
            'role' => 'CONSUMER',
            'roles' => ['CONSUMER'],
            'organization' => null,
            'api_token' => 'dpp_demo_consumer2_token',
        ],
        [
            'name' => 'FixRight Service Center',
            'username' => 'repairer',
            'email' => 'service@fixright.local',
            'password' => 'Repair@1234',
            'role' => 'REPAIRER',
            'roles' => ['REPAIRER'],
            'organization' => 'FixRight Authorized Repair',
            'api_token' => 'dpp_demo_repairer_token',
        ],
        [
            'name' => 'ReLoop Certified Resale',
            'username' => 'reseller',
            'email' => 'sales@reloop.local',
            'password' => 'Resell@1234',
            'role' => 'RESELLER',
            'roles' => ['RESELLER'],
            'organization' => 'ReLoop Circular Commerce',
            'api_token' => 'dpp_demo_reseller_token',
        ],
        [
            'name' => 'GreenCycle Recovery',
            'username' => 'recycler',
            'email' => 'ops@greencycle.local',
            'password' => 'Recycle@1234',
            'role' => 'RECYCLER',
            'roles' => ['RECYCLER'],
            'organization' => 'GreenCycle Material Recovery',
            'api_token' => 'dpp_demo_recycler_token',
        ],
    ];

    $userIds = [];
    $insertUser = $pdo->prepare(
        'INSERT INTO users (name, username, email, password_hash, role, organization, api_token, is_active, created_at, updated_at)
         VALUES (:name, :username, :email, :password_hash, :role, :organization, :api_token, 1, :created_at, :updated_at)'
    );
    $insertRole = $pdo->prepare('INSERT INTO user_roles (user_id, role, assigned_at) VALUES (:user_id, :role, :assigned_at)');

    foreach ($demoUsers as $u) {
        $insertUser->execute([
            ':name' => $u['name'],
            ':username' => $u['username'],
            ':email' => $u['email'],
            ':password_hash' => password_hash($u['password'], PASSWORD_DEFAULT),
            ':role' => $u['role'],
            ':organization' => $u['organization'],
            ':api_token' => $u['api_token'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        $uid = (int) $pdo->lastInsertId();
        $userIds[$u['username']] = $uid;
        foreach ($u['roles'] as $r) {
            $insertRole->execute([':user_id' => $uid, ':role' => $r, ':assigned_at' => $now]);
        }
    }

    // Batch
    $stmtBatch = $pdo->prepare(
        'INSERT INTO batches (manufacturer_id, batch_code, facility, production_date, notes, created_at)
         VALUES (:mfg, :code, :facility, :pdate, :notes, :created_at)'
    );
    $stmtBatch->execute([
        ':mfg' => $userIds['manufacturer'],
        ':code' => 'BATCH-2026-EC01',
        ':facility' => 'Bengaluru Sustainable Assembly Plant #2',
        ':pdate' => '2026-08-15',
        ':notes' => 'ISO 14001 certified battery-modular production run',
        ':created_at' => $now,
    ]);
    $batchId = (int) $pdo->lastInsertId();

    $lifecycleService = new LifecycleService($pdo);

    // Product 1: Full lifecycle up to repair & resale
    $pid1 = 'DPP-20260815-ECOT0001';
    $qr1 = rtrim($baseUrl, '/') . '/product_passport.php?id=' . rawurlencode($pid1);
    $stmtProd = $pdo->prepare(
        'INSERT INTO products (product_id, manufacturer_id, current_owner_id, batch_id, name, category, brand, manufacture_date, origin, status, condition_status, sustainability_notes, internal_notes, qr_payload, created_at, updated_at)
         VALUES (:product_id, :mfg, :owner, :batch, :name, :category, :brand, :mdate, :origin, :status, :cond, :sust, :internal, :qr, :created_at, :updated_at)'
    );
    $stmtProd->execute([
        ':product_id' => $pid1,
        ':mfg' => $userIds['manufacturer'],
        ':owner' => $userIds['consumer2'],
        ':batch' => $batchId,
        ':name' => 'EcoVolt Pro Modular Laptop 14"',
        ':category' => 'Electronics / Computing',
        ':brand' => 'EcoTech',
        ':mdate' => '2026-08-15',
        ':origin' => 'Bengaluru, India',
        ':status' => 'RESOLD',
        ':cond' => 'REFURBISHED_GRADE_A',
        ':sust' => '78% recycled aluminum chassis; tool-free replaceable battery and SSD modules.',
        ':internal' => 'QA Lot #4412 passed thermal stress test.',
        ':qr' => $qr1,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);

    $stmtMat = $pdo->prepare(
        'INSERT INTO materials (product_id, material_type, percentage, source, is_recycled, created_at)
         VALUES (:pid, :type, :pct, :src, :rec, :created_at)'
    );
    foreach ([
        ['Recycled Aluminum 6061', 54.00, 'Hindalco Certified Secondary Smelter', 1],
        ['Post-Consumer Recycled ABS', 22.00, 'RePoly India', 1],
        ['Lithium Iron Phosphate (LFP) Cells', 18.00, 'Responsible Minerals Initiative Supplier', 0],
        ['Lead-Free Solder & Copper Traces', 6.00, 'Certified RoHS Supplier', 0],
    ] as [$mType, $pct, $src, $rec]) {
        $stmtMat->execute([
            ':pid' => $pid1,
            ':type' => $mType,
            ':pct' => $pct,
            ':src' => $src,
            ':rec' => $rec,
            ':created_at' => $now,
        ]);
    }

    // Chronological lifecycle events with hash chain
    $lifecycleService->appendEvent($pid1, $userIds['manufacturer'], 'MANUFACTURED', [
        'batch_code' => 'BATCH-2026-EC01',
        'origin' => 'Bengaluru, India',
        'notes' => 'Manufactured and registered with initial DPP.',
    ], '2026-08-15 09:00:00');

    $pdo->prepare(
        'INSERT INTO ownership_transfers (product_id, from_owner_id, to_owner_id, initiated_by, transfer_date, notes, created_at)
         VALUES (:pid, :from, :to, :init, :tdate, :notes, :created_at)'
    )->execute([
        ':pid' => $pid1,
        ':from' => $userIds['manufacturer'],
        ':to' => $userIds['consumer'],
        ':init' => $userIds['manufacturer'],
        ':tdate' => '2026-08-22 14:30:00',
        ':notes' => 'Initial retail sale to first owner.',
        ':created_at' => $now,
    ]);
    $lifecycleService->appendEvent($pid1, $userIds['manufacturer'], 'SOLD', [
        'from_owner_id' => $userIds['manufacturer'],
        'to_owner_id' => $userIds['consumer'],
        'channel' => 'Authorized Direct Retail',
    ], '2026-08-22 14:30:00');

    $pdo->prepare(
        'INSERT INTO repairs (product_id, repairer_id, repair_date, description, parts_replaced, condition_after, created_at)
         VALUES (:pid, :rep, :rdate, :desc, :parts, :cond, :created_at)'
    )->execute([
        ':pid' => $pid1,
        ':rep' => $userIds['repairer'],
        ':rdate' => '2026-09-18',
        ':desc' => 'Replaced modular cooling fan and refreshed thermal paste.',
        ':parts' => 'OEM Modular Fan Unit (EC-FAN-14)',
        ':cond' => 'GOOD',
        ':created_at' => $now,
    ]);
    $lifecycleService->appendEvent($pid1, $userIds['repairer'], 'REPAIRED', [
        'repair_date' => '2026-09-18',
        'parts_replaced' => 'OEM Modular Fan Unit (EC-FAN-14)',
        'condition_after' => 'GOOD',
    ], '2026-09-18 11:15:00');

    $pdo->prepare(
        'INSERT INTO ownership_transfers (product_id, from_owner_id, to_owner_id, initiated_by, transfer_date, notes, created_at)
         VALUES (:pid, :from, :to, :init, :tdate, :notes, :created_at)'
    )->execute([
        ':pid' => $pid1,
        ':from' => $userIds['consumer'],
        ':to' => $userIds['consumer2'],
        ':init' => $userIds['reseller'],
        ':tdate' => '2026-10-10 16:00:00',
        ':notes' => 'Certified circular resale inspection passed.',
        ':created_at' => $now,
    ]);
    $lifecycleService->appendEvent($pid1, $userIds['reseller'], 'RESOLD', [
        'reseller' => 'ReLoop Certified Resale',
        'condition_grade' => 'REFURBISHED_GRADE_A',
        'to_owner_id' => $userIds['consumer2'],
    ], '2026-10-10 16:00:00');

    // Product 2: Recycled end-of-life example
    $pid2 = 'DPP-20260701-ECOT0002';
    $qr2 = rtrim($baseUrl, '/') . '/product_passport.php?id=' . rawurlencode($pid2);
    $stmtProd->execute([
        ':product_id' => $pid2,
        ':mfg' => $userIds['manufacturer'],
        ':owner' => $userIds['recycler'],
        ':batch' => $batchId,
        ':name' => 'TerraCell Smart Battery Pack 500Wh',
        ':category' => 'Energy Storage',
        ':brand' => 'EcoTech',
        ':mdate' => '2026-07-01',
        ':origin' => 'Pune, India',
        ':status' => 'RECYCLED',
        ':cond' => 'RECYCLED',
        ':sust' => 'Designed for closed-loop cathode and aluminum casing recovery.',
        ':internal' => 'Decommissioned test fleet unit.',
        ':qr' => $qr2,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);
    $stmtMat->execute([
        ':pid' => $pid2,
        ':type' => 'LFP Cathode & Electrolyte',
        ':pct' => 65.00,
        ':src' => 'Pune Cell Works',
        ':rec' => 0,
        ':created_at' => $now,
    ]);
    $stmtMat->execute([
        ':pid' => $pid2,
        ':type' => 'Recycled Aluminum Enclosure',
        ':pct' => 35.00,
        ':src' => 'Circular Metals Co.',
        ':rec' => 1,
        ':created_at' => $now,
    ]);
    $lifecycleService->appendEvent($pid2, $userIds['manufacturer'], 'MANUFACTURED', [
        'batch_code' => 'BATCH-2026-EC01',
        'origin' => 'Pune, India',
    ], '2026-07-01 08:30:00');
    $pdo->prepare(
        'INSERT INTO recycling_records (product_id, recycler_id, recycling_date, method, recovery_percentage, notes, created_at)
         VALUES (:pid, :rec, :rdate, :method, :pct, :notes, :created_at)'
    )->execute([
        ':pid' => $pid2,
        ':rec' => $userIds['recycler'],
        ':rdate' => '2026-10-25',
        ':method' => 'Hydrometallurgical closed-loop recovery',
        ':pct' => 94.50,
        ':notes' => 'Aluminum casing and lithium salts recovered into secondary feedstock.',
        ':created_at' => $now,
    ]);
    $lifecycleService->appendEvent($pid2, $userIds['recycler'], 'RECYCLED', [
        'method' => 'Hydrometallurgical closed-loop recovery',
        'recovery_percentage' => 94.5,
    ], '2026-10-25 13:20:00');
}

// Allow running directly from CLI: php sql/seed.php
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $pdo = dpp_db();
    $cfg = dpp_config();
    dpp_seed_database($pdo, $cfg['app_url']);
    echo "Database seeded successfully.\n";
}
