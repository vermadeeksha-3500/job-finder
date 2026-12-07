<?php
/**
 * Local Credentials Configuration Template
 * Copy this file to `config/secrets.php` and update with your local DB and SMTP credentials.
 * `config/secrets.php` is ignored by Git.
 */

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'job_portal');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// SMTP / PHPMailer Credentials
define('MAIL_ENABLED', true);
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_ENCRYPTION', 'tls'); // 'tls' (port 587) or 'ssl' (port 465)
define('SMTP_AUTH', true);
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');
define('MAIL_FROM_EMAIL', 'no-reply@jobportal.local');
define('MAIL_FROM_NAME', 'JobPortal');
