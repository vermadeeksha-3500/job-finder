<?php
/**
 * Application Constants Configuration
 * Site name, base URL (XAMPP htdocs/jobfinder), upload paths aur DB settings yahan define hain.
 */

// Local credentials load karein (Git-ignored config/secrets.php)
if (is_file(__DIR__ . '/secrets.php')) {
    require_once __DIR__ . '/secrets.php';
}

// Default timezone set karein
date_default_timezone_set('Asia/Kolkata');

// Site aur URL constants
if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'JobPortal');
}

if (!defined('BASE_URL')) {
    // XAMPP mein project htdocs/jobfinder ke andar chalega
    define('BASE_URL', '/jobfinder');
}

// Project root filesystem path
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

// Fallback database constants (agar secrets.php na ho toh)
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'job_portal');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

// Upload directories (Filesystem paths)
if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
}
if (!defined('RESUME_UPLOAD_PATH')) {
    define('RESUME_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'resumes');
}
if (!defined('LOGO_UPLOAD_PATH')) {
    define('LOGO_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logos');
}
if (!defined('PHOTO_UPLOAD_PATH')) {
    define('PHOTO_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'photos');
}

// Upload public URLs (Browser mein dikhane ke liye)
if (!defined('UPLOAD_URL')) {
    define('UPLOAD_URL', BASE_URL . '/uploads');
}
if (!defined('RESUME_UPLOAD_URL')) {
    define('RESUME_UPLOAD_URL', UPLOAD_URL . '/resumes');
}
if (!defined('LOGO_UPLOAD_URL')) {
    define('LOGO_UPLOAD_URL', UPLOAD_URL . '/logos');
}
if (!defined('PHOTO_UPLOAD_URL')) {
    define('PHOTO_UPLOAD_URL', UPLOAD_URL . '/photos');
}

// File upload size limits (bytes mein)
if (!defined('MAX_RESUME_SIZE')) {
    define('MAX_RESUME_SIZE', 5 * 1024 * 1024); // 5 MB
}
if (!defined('MAX_IMAGE_SIZE')) {
    define('MAX_IMAGE_SIZE', 2 * 1024 * 1024); // 2 MB
}

// Pagination limit
if (!defined('ITEMS_PER_PAGE')) {
    define('ITEMS_PER_PAGE', 10);
}
