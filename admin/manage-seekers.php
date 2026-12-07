<?php
/**
 * Admin Manage Seekers Page (Protected)
 * Search, approve, block aur delete job seeker accounts.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$managedRole = 'seeker';
require_once __DIR__ . '/../includes/admin_users_manager.php';
