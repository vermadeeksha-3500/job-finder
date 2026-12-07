<?php
/**
 * Database Connection Test Script
 * Connects using config/db.php and prints connection status + row counts for users and jobs.
 */

require_once __DIR__ . '/config/db.php';

try {
    $usersCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $jobsCount  = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();

    header('Content-Type: text/plain; charset=UTF-8');
    echo "Database connected\n";
    echo "users rows: {$usersCount}\n";
    echo "jobs rows: {$jobsCount}\n";
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Database connected, but query failed: " . $e->getMessage() . "\n";
}
