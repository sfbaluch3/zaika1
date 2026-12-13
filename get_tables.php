<?php
require_once __DIR__ . '/db.php';

try {
    $pdo = getDB();
    $ip = getClientIp();
    $sessionId = session_id();

    // Auto-complete bookings older than 5 hours and release their tables
    expireOldBookings($pdo);

    $stmt = $pdo->query(
        "SELECT id, table_number, seats, status
         FROM tables
         ORDER BY table_number ASC"
    );

    $tables = $stmt->fetchAll();
    $rateLimit = checkRateLimitStatus($pdo, $ip, $sessionId);

    sendJson([
        'success'    => true,
        'database'   => DB_NAME,
        'tables'     => $tables,
        'rate_limit' => $rateLimit,
    ]);
} catch (Throwable $e) {
    logDbError('get_tables.php', $e);
    sendJson([
        'success' => false,
        'message' => 'Unable to load tables from zaika1_db right now. Please ensure MySQL is running.',
    ], 500);
}
