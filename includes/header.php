<?php
/**
 * Global Header Template
 * Usage: Page par $pageTitle set karke is file ko include karein, uske baad navbar.php include karein.
 */

// Session agar pehle se start nahi hai toh safe tareeke se start karein
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// XAMPP htdocs/jobfinder ke liye default BASE_URL (agar config file ne define nahi kiya ho)
if (!defined('BASE_URL')) {
    define('BASE_URL', '/jobfinder');
}

// XSS se bachav ke liye HTML escape helper function
if (!function_exists('e')) {
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

// Form security ke liye CSRF token generate karein agar session mein maujood na ho
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Dynamic page title fallback (koi hardcoded job data nahi)
$resolvedTitle = isset($pageTitle) && trim((string) $pageTitle) !== ''
    ? trim((string) $pageTitle) . ' | JobPortal'
    : 'JobPortal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title><?= e($resolvedTitle); ?></title>

    <!-- Google Fonts: Poppins (headings), Inter (body), Noto Sans Devanagari (fallback) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Devanagari:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Custom Portal Stylesheet -->
    <link href="<?= e(BASE_URL); ?>/assets/css/style.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/style.css'); ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 bg-white">
