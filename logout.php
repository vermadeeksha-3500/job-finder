<?php
/**
 * Logout Handler
 * Session safely clear karke user ko appropriate login page par redirect karta hai.
 */

require_once __DIR__ . '/includes/auth.php';

ensure_session();

$wasAdmin = strtolower((string) ($_SESSION['role'] ?? '')) === 'admin';

// Session data aur cookie clear karein
$_SESSION = [];

if (ini_get('session.use_cookies')) {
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

// Fresh session mein logout flash message set karein
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
    session_regenerate_id(true);
}

set_flash('success', 'You have been logged out successfully.');
redirect($wasAdmin ? 'admin/login.php' : 'login.php');
