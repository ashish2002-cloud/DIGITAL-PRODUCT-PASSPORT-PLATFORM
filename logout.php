<?php
/**
 * Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    dpp_require_csrf();
    dpp_logout_user();
    dpp_start_session();
    dpp_flash('info', 'You have been logged out.');
}

dpp_redirect('login.php');
