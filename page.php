<?php
/**
 * Dynamic CMS Page Viewer (page.php?slug=)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$rawSlug = strtolower(trim((string) sanitize($_GET['slug'] ?? '')));
$slug = preg_replace('/[^a-z0-9\-]/', '', $rawSlug) ?? '';

$cmsSlugs = $slug !== '' ? [$slug] : [];
require_once __DIR__ . '/includes/cms_page_view.php';
