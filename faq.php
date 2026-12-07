<?php
/**
 * Public FAQ Page (Database-Driven)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$cmsSlugs = ['faq'];
require_once __DIR__ . '/includes/cms_page_view.php';
