<?php
require_once __DIR__ . '/zaikaa_db.php';

try {
    $pdo = getZaikaaDB();
    $ip = getZaikaaIp();

    // Auto-release expired (after full booking duration) & cancelled table reservations in Asia/Karachi time
    $durationMinutes = releaseExpiredAndCancelledSlots($pdo);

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
        // Check interval overlap against configured booking_duration_minutes:
        // Existing [slot_start, slot_end) overlaps requested [req_start, req_end) iff:
        // slot_start < req_end AND slot_end > req_start
        $reqStart = $date . ' ' . $normalizedTime;
        $slotStmt = $pdo->prepare(
            "SELECT rs.restaurant_table_id, rs.table_number
             FROM reserved_slots rs
             INNER JOIN bookings b ON b.id = rs.booking_id
             WHERE LOWER(rs.status) = 'reserved'
               AND LOWER(b.status) = 'confirmed'
               AND DATE_ADD(TIMESTAMP(rs.booking_date, rs.booking_time), INTERVAL ? MINUTE) > NOW()
               AND TIMESTAMP(rs.booking_date, rs.booking_time) < DATE_ADD(?, INTERVAL ? MINUTE)
               AND DATE_ADD(TIMESTAMP(rs.booking_date, rs.booking_time), INTERVAL ? MINUTE) > ?"
        );
        $slotStmt->execute([$durationMinutes, $reqStart, $durationMinutes, $durationMinutes, $reqStart]);
        foreach ($slotStmt->fetchAll() as $s) {
            if (!empty($s['restaurant_table_id'])) {
                $bookedTableIds[(int)$s['restaurant_table_id']] = true;
            }
            if ((int)$s['table_number'] > 0) {
                $bookedTableNumbers[(int)$s['table_number']] = true;
            }
        }
    } else {
        // When browsing without date/time, show tables with currently ongoing/upcoming active reservations
        $activeStmt = $pdo->prepare(
            "SELECT DISTINCT rs.restaurant_table_id, rs.table_number
             FROM reserved_slots rs
             INNER JOIN bookings b ON b.id = rs.booking_id
             WHERE LOWER(rs.status) = 'reserved'
               AND LOWER(b.status) = 'confirmed'
               AND DATE_ADD(TIMESTAMP(rs.booking_date, rs.booking_time), INTERVAL ? MINUTE) > NOW()"
        );
        $activeStmt->execute([$durationMinutes]);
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
        $tbl['seats'] = $tbl['seating_capacity'];
        $tbl['is_booked'] = $isBooked;
        $tbl['availability'] = $isBooked ? 'Booked' : 'Available';
    }
    unset($tbl);

    $existingIpBooking = findBookingByIp($pdo, $ip);

    sendZaikaaJson([
        'success'                  => true,
        'database'                 => ZAIKAA_DB_NAME,
        'timezone'                 => ZAIKAA_TIMEZONE,
        'server_time'              => date('Y-m-d H:i:s'),
        'booking_duration_minutes' => $durationMinutes,
        'session'                  => $session,
        'settings'                 => $settings,
        'rate_limit'               => $rateLimit,
        'restaurant_tables'        => $tables,
        'ip_has_booking'           => $existingIpBooking !== null,
        'existing_booking'         => $existingIpBooking,
    ]);
} catch (Throwable $e) {
    logZaikaaError('api_booking_data.php', $e);
    sendZaikaaJson([
        'success' => false,
        'message' => 'Unable to load table availability from zaika1_db right now.',
    ], 500);
}
