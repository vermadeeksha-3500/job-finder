<?php
/**
 * Public About Us Page (Database-Driven)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$cmsSlugs = ['about-us', 'about'];
require_once __DIR__ . '/includes/cms_page_view.php';
