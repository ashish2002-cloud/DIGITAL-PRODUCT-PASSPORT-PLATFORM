<?php
/**
 * Authentication, Session Management, CSRF & Server-Side RBAC
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const DPP_ROLES = [
    'ADMIN',
    'MANUFACTURER',
    'CONSUMER',
    'REPAIRER',
    'RESELLER',
    'RECYCLER',
];

const DPP_PUBLIC_REGISTER_ROLES = [
    'CONSUMER',
    'MANUFACTURER',
    'REPAIRER',
    'RESELLER',
    'RECYCLER',
];

function dpp_start_session(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function dpp_csrf_token(): string
{
    dpp_start_session();
    if (empty($_SESSION['dpp_csrf_token'])) {
        $_SESSION['dpp_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['dpp_csrf_token'];
}

function dpp_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . dpp_e(dpp_csrf_token()) . '">';
}

function dpp_verify_csrf(?string $token = null): bool
{
    dpp_start_session();
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = $_SESSION['dpp_csrf_token'] ?? '';
    return is_string($submitted) && is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
}

function dpp_require_csrf(): void
{
    if (!dpp_verify_csrf()) {
        http_response_code(403);
        die('Invalid or missing CSRF token. Please refresh the form and try again.');
    }
}

function dpp_login_user(array $userRow, array $roles): void
{
    dpp_start_session();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $normalizedRoles = array_values(array_unique(array_map('strtoupper', $roles)));
    if ($normalizedRoles === []) {
        $normalizedRoles = [strtoupper((string) ($userRow['role'] ?? 'CONSUMER'))];
    }

    $_SESSION['dpp_user'] = [
        'user_id' => (int) $userRow['user_id'],
        'username' => (string) $userRow['username'],
        'name' => (string) $userRow['name'],
        'email' => (string) $userRow['email'],
        'role' => strtoupper((string) ($userRow['role'] ?? $normalizedRoles[0])),
        'roles' => $normalizedRoles,
        'organization' => $userRow['organization'] ?? null,
    ];
}

function dpp_logout_user(): void
{
    dpp_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies') && session_status() === PHP_SESSION_ACTIVE) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function dpp_current_user(): ?array
{
    dpp_start_session();
    $user = $_SESSION['dpp_user'] ?? null;
    if (!is_array($user) || empty($user['user_id'])) {
        return null;
    }
    return $user;
}

function dpp_has_role(string|array $requiredRoles, ?array $user = null): bool
{
    $user = $user ?? dpp_current_user();
    if ($user === null) {
        return false;
    }
    $userRoles = $user['roles'] ?? [$user['role'] ?? ''];
    $userRoles = array_map('strtoupper', (array) $userRoles);
    $required = array_map('strtoupper', (array) $requiredRoles);

    foreach ($required as $r) {
        if (in_array($r, $userRoles, true)) {
            return true;
        }
    }
    return false;
}

function dpp_is_admin(?array $user = null): bool
{
    return dpp_has_role('ADMIN', $user);
}

function dpp_require_login(): array
{
    $user = dpp_current_user();
    if ($user === null) {
        dpp_flash('warning', 'Please log in to access this page.');
        $next = $_SERVER['REQUEST_URI'] ?? 'dashboard.php';
        dpp_redirect('login.php?next=' . rawurlencode((string) $next));
    }
    return $user;
}

function dpp_require_role(string|array $roles): array
{
    $user = dpp_require_login();
    if (!dpp_has_role($roles, $user)) {
        http_response_code(403);
        $roleList = implode(', ', (array) $roles);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>403 Forbidden</title>';
        echo '<link rel="stylesheet" href="assets/css/style.css"></head><body>';
        echo '<main class="container" style="padding:3rem 1rem;"><div class="card">';
        echo '<h1>403 — Access Denied</h1>';
        echo '<p>Your account role (<strong>' . dpp_e(implode(', ', $user['roles'])) . '</strong>) is not authorized for this operation. Required role: <strong>' . dpp_e($roleList) . '</strong>.</p>';
        echo '<p><a class="btn btn-primary" href="dashboard.php">Return to Dashboard</a></p>';
        echo '</div></main></body></html>';
        exit;
    }
    return $user;
}

/**
 * Extracts HTTP Authorization Bearer token or X-API-Key, or falls back to logged-in PHP session.
 */
function dpp_authenticate_api_request(PDO $pdo): ?array
{
    $token = null;
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (is_string($authHeader) && preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $m)) {
        $token = trim($m[1]);
    } elseif (!empty($_SERVER['HTTP_X_API_KEY'])) {
        $token = trim((string) $_SERVER['HTTP_X_API_KEY']);
    }

    if ($token !== null && $token !== '') {
        $stmt = $pdo->prepare('SELECT user_id, username, name, email, role, organization, is_active FROM users WHERE api_token = :token LIMIT 1');
        $stmt->execute([':token' => $token]);
        $user = $stmt->fetch();
        if (!$user || (int) $user['is_active'] !== 1) {
            return null;
        }
        $rStmt = $pdo->prepare('SELECT role FROM user_roles WHERE user_id = :uid');
        $rStmt->execute([':uid' => (int) $user['user_id']]);
        $roles = array_column($rStmt->fetchAll(), 'role');
        if ($roles === []) {
            $roles = [$user['role']];
        }
        return [
            'user_id' => (int) $user['user_id'],
            'username' => (string) $user['username'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => strtoupper((string) $user['role']),
            'roles' => array_values(array_unique(array_map('strtoupper', $roles))),
            'organization' => $user['organization'] ?? null,
        ];
    }

    return dpp_current_user();
}

function dpp_require_api_auth(PDO $pdo, string|array|null $roles = null): array
{
    $user = dpp_authenticate_api_request($pdo);
    if ($user === null) {
        dpp_json_error('Authentication required. Provide a valid session or Bearer API token.', 401);
    }
    if ($roles !== null && !dpp_has_role($roles, $user)) {
        dpp_json_error('Forbidden: insufficient role permissions.', 403, [
            'required_roles' => (array) $roles,
            'your_roles' => $user['roles'],
        ]);
    }
    return $user;
}
