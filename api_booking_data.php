<?php
require_once __DIR__ . '/zaikaa_db.php';

try {
    $pdo = getZaikaaDB();
    $ip = getZaikaaIp();
    $session = getOrRefreshBookingSession($pdo, $ip);
    $settings = getBookingSettings($pdo);

    $date = trim((string)($_GET['date'] ?? ''));
    $time = trim((string)($_GET['time'] ?? ''));
    $tableOptionId = isset($_GET['table_option_id']) ? (int)$_GET['table_option_id'] : 0;

    // Normalize HH:MM to HH:MM:SS for MySQL TIME comparison
    $normalizedTime = '';
    if ($time !== '' && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
        $normalizedTime = strlen($time) === 5 ? ($time . ':00') : $time;
    }

    // 1. Table options (Single Person, Couple, 2 Seats, 3 Seats, Overall Table, 2 Tables, 3 Tables, Customize for Party)
    $tableOptions = $pdo->query(
        "SELECT id, table_name, seats, table_count, is_custom, status
         FROM table_options
         WHERE status = 1
         ORDER BY id ASC"
    )->fetchAll();

    // 2. All 10 restaurant tables + live availability for selected date & time
    $tables = $pdo->query(
        "SELECT id, table_number, seating_capacity, zone, status
         FROM restaurant_tables
         WHERE status = 1
         ORDER BY table_number ASC"
    )->fetchAll();

    $bookedTableIds = [];
    $bookedTableNumbers = [];

    if ($date !== '' && $normalizedTime !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $slotStmt = $pdo->prepare(
            "SELECT restaurant_table_id, table_number
             FROM reserved_slots
             WHERE booking_date = ?
               AND booking_time = ?
               AND LOWER(status) = 'reserved'"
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
    } elseif ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        // Show tables booked at any slot if no time picked yet (or keep available until time chosen)
        // We keep availability slot-specific and return full booked_slots list below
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

    // 3. Previously booked dates & time slots (optionally filtered by table_option_id)
    $slotsSql = "SELECT rs.id, rs.booking_date, TIME_FORMAT(rs.booking_time, '%H:%i') AS booking_time,
                        rs.table_option_id, rs.restaurant_table_id, rs.table_number, rs.reserved_count,
                        to2.table_name AS option_name, rt.zone
                 FROM reserved_slots rs
                 LEFT JOIN table_options to2 ON to2.id = rs.table_option_id
                 LEFT JOIN restaurant_tables rt ON rt.id = rs.restaurant_table_id
                 WHERE LOWER(rs.status) = 'reserved'
                   AND rs.booking_date >= CURDATE()";
    $slotsParams = [];
    if ($tableOptionId > 0) {
        $slotsSql .= " AND rs.table_option_id = ?";
        $slotsParams[] = $tableOptionId;
    }
    $slotsSql .= " ORDER BY rs.booking_date ASC, rs.booking_time ASC";

    $bookedSlotsStmt = $pdo->prepare($slotsSql);
    $bookedSlotsStmt->execute($slotsParams);
    $bookedSlots = $bookedSlotsStmt->fetchAll();

    // Also fetch all upcoming reserved slots regardless of option so floor plan / date picker has full visibility
    $allBookedSlots = $pdo->query(
        "SELECT rs.booking_date, TIME_FORMAT(rs.booking_time, '%H:%i') AS booking_time,
                rs.table_option_id, rs.restaurant_table_id, rs.table_number,
                to2.table_name AS option_name
         FROM reserved_slots rs
         LEFT JOIN table_options to2 ON to2.id = rs.table_option_id
         WHERE LOWER(rs.status) = 'reserved'
           AND rs.booking_date >= CURDATE()
         ORDER BY rs.booking_date ASC, rs.booking_time ASC"
    )->fetchAll();

    // 4. Menu items across all 8 categories
    $menuItems = $pdo->query(
        "SELECT id, name, description, image, category, price, is_available
         FROM menu_items
         WHERE is_available = 1
         ORDER BY FIELD(category, 'Pizza', 'Burgers', 'Fast Food', 'BBQ', 'Chinese', 'Pakistani Food', 'Drinks', 'Desserts'), id ASC"
    )->fetchAll();

    foreach ($menuItems as &$item) {
        $item['id'] = (int)$item['id'];
        $item['price'] = (float)$item['price'];
    }
    unset($item);

    // 5. Check whether current IP already has a booking
    $existingIpBooking = findBookingByIp($pdo, $ip);

    sendZaikaaJson([
        'success'            => true,
        'database'           => ZAIKAA_DB_NAME,
        'session'            => $session,
        'settings'           => $settings,
        'table_options'      => $tableOptions,
        'restaurant_tables'  => $tables,
        'booked_slots'       => $bookedSlots,
        'all_booked_slots'   => $allBookedSlots,
        'menu_items'         => $menuItems,
        'ip_has_booking'     => $existingIpBooking !== null,
        'existing_booking'   => $existingIpBooking,
    ]);
} catch (Throwable $e) {
    logZaikaaError('api_booking_data.php', $e);
    sendZaikaaJson([
        'success' => false,
        'message' => 'Unable to load booking data from zaika1_db right now.',
    ], 500);
}
