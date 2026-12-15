<?php
require_once __DIR__ . '/zaikaa_db.php';

try {
    $pdo = getZaikaaDB();
    $ip = getZaikaaIp();

    // Auto-release expired & cancelled table reservations before reading availability
    releaseExpiredAndCancelledSlots($pdo);

    $session = getOrRefreshBookingSession($pdo, $ip);
    $settings = getBookingSettings($pdo);
    $rateLimit = checkTableBookingAttemptLimit($pdo, $ip);

    $date = trim((string)($_GET['date'] ?? ''));
    $time = trim((string)($_GET['time'] ?? ''));

    $normalizedTime = '';
    if ($time !== '' && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
        $normalizedTime = strlen($time) === 5 ? ($time . ':00') : $time;
    }

    // 1. All 10 individual restaurant tables with live availability
    $tables = $pdo->query(
        "SELECT id, table_number, seating_capacity, zone, status
         FROM restaurant_tables
         WHERE status = 1
         ORDER BY table_number ASC"
    )->fetchAll();

    $bookedTableIds = [];
    $bookedTableNumbers = [];

    if ($date !== '' && $normalizedTime !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        // Check overlapping 60-minute window on the chosen date & time
        $slotStmt = $pdo->prepare(
            "SELECT restaurant_table_id, table_number
             FROM reserved_slots
             WHERE booking_date = ?
               AND LOWER(status) = 'reserved'
               AND ABS(TIME_TO_SEC(TIMEDIFF(booking_time, ?))) < 3600"
        );
        $slotStmt->execute([$date, $normalizedTime]);
        foreach ($slotStmt->fetchAll() as $s) {
            if (!empty($s['restaurant_table_id'])) {
                $bookedTableIds[(int)$s['restaurant_table_id']] = true;
            }
            if ((int)$s['table_number'] > 0) {
                $bookedTableNumbers[(int)$s['table_number']] = true;
            }
        }
    } else {
        // When browsing before picking a specific date/time, reflect currently active upcoming reservations
        $activeStmt = $pdo->query(
            "SELECT DISTINCT restaurant_table_id, table_number
             FROM reserved_slots
             WHERE LOWER(status) = 'reserved'
               AND TIMESTAMP(booking_date, booking_time) >= NOW()"
        );
        foreach ($activeStmt->fetchAll() as $s) {
            if (!empty($s['restaurant_table_id'])) {
                $bookedTableIds[(int)$s['restaurant_table_id']] = true;
            }
            if ((int)$s['table_number'] > 0) {
                $bookedTableNumbers[(int)$s['table_number']] = true;
            }
        }
    }

    foreach ($tables as &$tbl) {
        $tid = (int)$tbl['id'];
        $tnum = (int)$tbl['table_number'];
        $isBooked = isset($bookedTableIds[$tid]) || isset($bookedTableNumbers[$tnum]);
        $tbl['id'] = $tid;
        $tbl['table_number'] = $tnum;
        $tbl['seating_capacity'] = (int)$tbl['seating_capacity'];
        $tbl['is_booked'] = $isBooked;
        $tbl['availability'] = $isBooked ? 'Booked' : 'Available';
    }
    unset($tbl);

    $existingIpBooking = findBookingByIp($pdo, $ip);

    sendZaikaaJson([
        'success'           => true,
        'database'          => ZAIKAA_DB_NAME,
        'session'           => $session,
        'settings'          => $settings,
        'rate_limit'        => $rateLimit,
        'restaurant_tables' => $tables,
        'ip_has_booking'    => $existingIpBooking !== null,
        'existing_booking'  => $existingIpBooking,
    ]);
} catch (Throwable $e) {
    logZaikaaError('api_booking_data.php', $e);
    sendZaikaaJson([
        'success' => false,
        'message' => 'Unable to load table availability from zaika1_db right now.',
    ], 500);
}
