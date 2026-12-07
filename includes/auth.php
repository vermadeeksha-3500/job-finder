<?php
/**
 * Authentication & Role-Based Access Control Helpers
 * User login state aur role ('admin', 'employer', 'seeker') verify karne ke liye.
 */

require_once __DIR__ . '/functions.php';

if (!function_exists('dashboard_path_for_role')) {
    /**
     * User role ke hisaab se dashboard path return karta hai.
     */
    function dashboard_path_for_role(string $role): string
    {
        return match (strtolower(trim($role))) {
            'admin'    => 'admin/dashboard.php',
            'employer' => 'employer/dashboard.php',
            'seeker'   => 'seeker/dashboard.php',
            default    => 'index.php',
        };
    }
}

if (!function_exists('is_logged_in')) {
    /**
     * Check karta hai ki user valid session ke saath logged in hai ya nahi.
     */
    function is_logged_in(): bool
    {
        ensure_session();

        if (empty($_SESSION['user_id']) || !is_numeric($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
            return false;
        }

        if (empty($_SESSION['role']) || !is_string($_SESSION['role'])) {
            return false;
        }

        $role = strtolower(trim($_SESSION['role']));
        return in_array($role, ['admin', 'employer', 'seeker'], true);
    }
}

if (!function_exists('require_login')) {
    /**
     * Logged-in user required hai; guest user ko login page par redirect karta hai.
     */
    function require_login(string $redirectTo = 'login.php'): void
    {
        if (is_logged_in()) {
            // Live DB status check: agar admin ne user ko block/delete kar diya ho toh session invalidate karein
            if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
                try {
                    $stmt = $GLOBALS['pdo']->prepare('SELECT status, role FROM users WHERE id = :id LIMIT 1');
                    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
                    $row = $stmt->fetch();

                    if (!$row || strtolower((string) $row['status']) !== 'active') {
                        $_SESSION = [];
                        if (session_status() === PHP_SESSION_ACTIVE) {
                            session_regenerate_id(true);
                        }
                        set_flash('danger', 'Your account is no longer active. Please contact support.');
                        redirect($redirectTo);
                    }

                    $_SESSION['role'] = strtolower((string) $row['role']);
                } catch (PDOException $e) {
                    error_log('Session status check error: ' . $e->getMessage());
                }
            }
            return;
        }

        ensure_session();

        // Login ke baad wapas bhejne ke liye GET request URL save karein
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !empty($_SERVER['REQUEST_URI'])) {
            $_SESSION['redirect_after_login'] = (string) $_SERVER['REQUEST_URI'];
        }

        set_flash('warning', 'Please log in to continue.');
        redirect($redirectTo);
    }
}

if (!function_exists('require_role')) {
    /**
     * Specific role ('admin', 'employer', 'seeker' ya unki list) ke bina access block karta hai.
     *
     * @param string|array<int, string> $roles      Allowed role(s): 'admin', 'employer', 'seeker'
     * @param string|null               $redirectTo Optional custom redirect path
     */
    function require_role(string|array $roles, ?string $redirectTo = null): void
    {
        require_login();

        $allowedRoles = array_map(
            static fn ($role): string => strtolower(trim((string) $role)),
            (array) $roles
        );

        $currentRole = strtolower(trim((string) ($_SESSION['role'] ?? '')));

        if (in_array($currentRole, $allowedRoles, true)) {
            return;
        }

        set_flash('danger', 'You do not have permission to access this page.');

        if ($redirectTo !== null && trim($redirectTo) !== '') {
            redirect($redirectTo);
        }

        redirect(dashboard_path_for_role($currentRole));
    }
}

if (!function_exists('ensure_password_resets_table')) {
    /**
     * Token-based password recovery ke liye password_resets table ensure karta hai.
     */
    function ensure_password_resets_table(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `password_resets` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `email` VARCHAR(191) NOT NULL,
                `token` VARCHAR(64) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME DEFAULT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_password_resets_email` (`email`),
                KEY `idx_password_resets_token` (`token`),
                KEY `idx_password_resets_expires` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
}
