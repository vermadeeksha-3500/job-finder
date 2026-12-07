<?php
/**
 * Admin Manage Employers Page (Protected)
 * Search, approve, block aur delete employer accounts.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$managedRole = 'employer';
require_once __DIR__ . '/../includes/admin_users_manager.php';
