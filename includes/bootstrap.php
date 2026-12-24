<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

// Throttle overdue check to at most once every 60 seconds per session
$now = time();
if (!isset($_SESSION['_last_overdue_sync']) || ($now - (int)$_SESSION['_last_overdue_sync']) >= 60) {
    try {
        syncOverdueOrders($conn);
        $_SESSION['_last_overdue_sync'] = $now;
    } catch (Throwable $e) {
        // Never break page render if background sync encounters a transient issue
    }
}
