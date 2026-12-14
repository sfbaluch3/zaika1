<?php
require_once __DIR__ . '/zaikaa_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Method not allowed.',
    ], 405);
}

// Support both JSON body and form-encoded POST
$rawBody = file_get_contents('php://input');
$input = [];
if (!empty($rawBody) && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
} else {
    $input = $_POST;
}

$customerName      = trim((string)($input['customer_name'] ?? ''));
$phone             = trim((string)($input['phone'] ?? ''));
$bookingDate       = trim((string)($input['booking_date'] ?? ''));
$bookingTime       = trim((string)($input['booking_time'] ?? ''));
$tableOptionId     = isset($input['table_option_id']) ? (int)$input['table_option_id'] : 0;
$restaurantTableId = isset($input['restaurant_table_id']) ? (int)$input['restaurant_table_id'] : 0;
$customPersons     = isset($input['custom_persons']) && $input['custom_persons'] !== '' ? (int)$input['custom_persons'] : null;

$rawCart = $input['food_items'] ?? [];
if (is_string($rawCart)) {
    $rawCart = json_decode($rawCart, true) ?: [];
}
if (!is_array($rawCart)) {
    $rawCart = [];
}

$ip = getZaikaaIp();
$normPhone = normalizeZaikaaPhone($phone);

// Basic server-side validation
if ($customerName === '' || $phone === '' || $bookingDate === '' || $bookingTime === '') {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Please complete your name, phone number, booking date, and booking time.',
    ], 400);
}

if (strlen($normPhone) < 7) {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Please enter a valid phone number.',
    ], 400);
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Please select a valid booking date.',
    ], 400);
}

if ($bookingDate < date('Y-m-d')) {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Booking date cannot be in the past.',
    ], 400);
}

if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $bookingTime)) {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Please select a valid booking time.',
    ], 400);
}
$normalizedTime = strlen($bookingTime) === 5 ? ($bookingTime . ':00') : $bookingTime;

if ($tableOptionId <= 0) {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Please choose a table seating option.',
    ], 400);
}

$responsePayload = null;
$responseCode    = 200;

try {
    $pdo = getZaikaaDB();
    $sessionInfo = getOrRefreshBookingSession($pdo, $ip);
    $sessionId = $sessionInfo['session_id'];
    $settings = getBookingSettings($pdo);
    $maxPartySize = max(10, (int)($settings['max_party_size'] ?? 50));

    // Per-IP lock to prevent race conditions and bot double-submits
    $lockName = 'zaikaa_confirm_' . md5($ip);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lockStmt->execute([$lockName]);

    try {
        $pdo->beginTransaction();

        // 1. Strict IP address check: each IP address can book only one table
        $ipStmt = $pdo->prepare(
            "SELECT id, booking_code, booking_date, TIME_FORMAT(booking_time, '%H:%i') AS booking_time, table_number
             FROM bookings
             WHERE ip_address = ?
               AND LOWER(status) NOT IN ('cancelled', 'canceled')
             LIMIT 1
             FOR UPDATE"
        );
        $ipStmt->execute([$ip]);
        $existingIp = $ipStmt->fetch();

        if ($existingIp) {
            $pdo->rollBack();
            $responsePayload = [
                'success'      => false,
                'inserted'     => false,
                'error_type'   => 'duplicate_ip',
                'booking_code' => $existingIp['booking_code'],
                'message'      => 'A reservation from your IP address already exists (' . $existingIp['booking_code'] . '). Each IP address can book only one table. Use the message box on the Home Page to request updates or cancellation.',
            ];
            $responseCode = 409;
        } else {
            // 2. Verify table_option exists
            $optStmt = $pdo->prepare(
                "SELECT id, table_name, seats, table_count, is_custom
                 FROM table_options
                 WHERE id = ? AND status = 1
                 LIMIT 1"
            );
            $optStmt->execute([$tableOptionId]);
            $tableOption = $optStmt->fetch();

            if (!$tableOption) {
                $pdo->rollBack();
                $responsePayload = [
                    'success'  => false,
                    'inserted' => false,
                    'message'  => 'Selected table option is invalid.',
                ];
                $responseCode = 400;
            } else {
                if ((int)$tableOption['is_custom'] === 1) {
                    if ($customPersons === null || $customPersons < 2 || $customPersons > $maxPartySize) {
                        $pdo->rollBack();
                        $responsePayload = [
                            'success'  => false,
                            'inserted' => false,
                            'message'  => 'For Customize for Party, please enter between 2 and ' . $maxPartySize . ' guests.',
                        ];
                        $responseCode = 400;
                    }
                } else {
                    $customPersons = null;
                }

                if ($responsePayload === null) {
                    // 3. Resolve restaurant_table (chosen on floor plan, or auto-assign first available matching table)
                    $chosenTable = null;
                    if ($restaurantTableId > 0) {
                        $rtStmt = $pdo->prepare(
                            "SELECT id, table_number, seating_capacity, zone, status
                             FROM restaurant_tables
                             WHERE id = ? AND status = 1
                             LIMIT 1
                             FOR UPDATE"
                        );
                        $rtStmt->execute([$restaurantTableId]);
                        $chosenTable = $rtStmt->fetch();

                        if (!$chosenTable) {
                            $pdo->rollBack();
                            $responsePayload = [
                                'success'  => false,
                                'inserted' => false,
                                'message'  => 'Selected restaurant table does not exist.',
                            ];
                            $responseCode = 404;
                        }
                    } else {
                        // Pick first available restaurant table with enough capacity for that date/time
                        $requiredSeats = $customPersons ?? (int)$tableOption['seats'];
                        $autoStmt = $pdo->prepare(
                            "SELECT rt.id, rt.table_number, rt.seating_capacity, rt.zone
                             FROM restaurant_tables rt
                             WHERE rt.status = 1
                               AND rt.id NOT IN (
                                 SELECT COALESCE(rs.restaurant_table_id, 0)
                                 FROM reserved_slots rs
                                 WHERE rs.booking_date = ?
                                   AND rs.booking_time = ?
                                   AND LOWER(rs.status) = 'reserved'
                               )
                             ORDER BY (rt.seating_capacity >= ?) DESC, rt.seating_capacity ASC, rt.table_number ASC
                             LIMIT 1
                             FOR UPDATE"
                        );
                        $autoStmt->execute([$bookingDate, $normalizedTime, $requiredSeats]);
                        $chosenTable = $autoStmt->fetch();

                        if (!$chosenTable) {
                            $pdo->rollBack();
                            $responsePayload = [
                                'success'    => false,
                                'inserted'   => false,
                                'error_type' => 'slot_booked',
                                'message'    => 'Please select another date or time. This table is already booked.',
                            ];
                            $responseCode = 409;
                        }
                    }

                    if ($responsePayload === null && $chosenTable) {
                        $chosenTableId = (int)$chosenTable['id'];
                        $chosenTableNumber = (int)$chosenTable['table_number'];

                        // 4. Verify slot is NOT already reserved for this table, date, and time
                        $slotCheck = $pdo->prepare(
                            "SELECT id
                             FROM reserved_slots
                             WHERE booking_date = ?
                               AND booking_time = ?
                               AND LOWER(status) = 'reserved'
                               AND (restaurant_table_id = ? OR table_number = ?)
                             LIMIT 1
                             FOR UPDATE"
                        );
                        $slotCheck->execute([$bookingDate, $normalizedTime, $chosenTableId, $chosenTableNumber]);

                        if ($slotCheck->fetch()) {
                            $pdo->rollBack();
                            $responsePayload = [
                                'success'    => false,
                                'inserted'   => false,
                                'error_type' => 'slot_booked',
                                'message'    => 'Please select another date or time. This table is already booked.',
                            ];
                            $responseCode = 409;
                        } else {
                            // 5. Re-validate optional food items directly from menu_items table
                            $verifiedItems = [];
                            $foodTotal = 0.00;

                            if (!empty($rawCart)) {
                                $menuStmt = $pdo->prepare(
                                    "SELECT id, name, category, price
                                     FROM menu_items
                                     WHERE id = ? AND is_available = 1
                                     LIMIT 1"
                                );
                                foreach ($rawCart as $cartRow) {
                                    $itemId = (int)($cartRow['id'] ?? $cartRow['menu_item_id'] ?? 0);
                                    $qty    = (int)($cartRow['quantity'] ?? $cartRow['qty'] ?? 0);
                                    if ($itemId <= 0 || $qty <= 0) {
                                        continue;
                                    }
                                    $qty = min($qty, 50);
                                    $menuStmt->execute([$itemId]);
                                    $dbItem = $menuStmt->fetch();
                                    if ($dbItem) {
                                        $unitPrice = round((float)$dbItem['price'], 2);
                                        $subtotal  = round($unitPrice * $qty, 2);
                                        $foodTotal = round($foodTotal + $subtotal, 2);
                                        $verifiedItems[] = [
                                            'menu_item_id' => (int)$dbItem['id'],
                                            'item_name'    => $dbItem['name'],
                                            'category'     => $dbItem['category'],
                                            'unit_price'   => $unitPrice,
                                            'quantity'     => $qty,
                                            'subtotal'     => $subtotal,
                                        ];
                                    }
                                }
                            }

                            // 6. Generate unique booking_code & insert into bookings
                            $bookingCode = 'ZAIKAA-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

                            $insBooking = $pdo->prepare(
                                "INSERT INTO bookings (
                                    booking_code, customer_name, phone, ip_address,
                                    table_option_id, restaurant_table_id, table_number, custom_persons,
                                    booking_date, booking_time, food_total, status, session_id
                                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed', ?)"
                            );
                            $ok = $insBooking->execute([
                                $bookingCode,
                                $customerName,
                                $phone,
                                $ip,
                                $tableOptionId,
                                $chosenTableId,
                                $chosenTableNumber,
                                $customPersons,
                                $bookingDate,
                                $normalizedTime,
                                $foodTotal,
                                $sessionId,
                            ]);

                            $bookingId = (int)$pdo->lastInsertId();
                            if (!$ok || $insBooking->rowCount() !== 1 || $bookingId <= 0) {
                                $pdo->rollBack();
                                throw new RuntimeException('Failed to insert booking row into zaikaa_db.bookings.');
                            }

                            // 7. Insert into reserved_slots
                            $insSlot = $pdo->prepare(
                                "INSERT INTO reserved_slots (
                                    booking_id, booking_date, booking_time,
                                    table_option_id, restaurant_table_id, table_number,
                                    reserved_count, status
                                 ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Reserved')"
                            );
                            $insSlot->execute([
                                $bookingId,
                                $bookingDate,
                                $normalizedTime,
                                $tableOptionId,
                                $chosenTableId,
                                $chosenTableNumber,
                                (int)$tableOption['table_count'],
                            ]);

                            // 8. Insert optional food items into booking_food_items
                            if (!empty($verifiedItems)) {
                                $insFood = $pdo->prepare(
                                    "INSERT INTO booking_food_items (
                                        booking_id, menu_item_id, item_name, category,
                                        unit_price, quantity, subtotal
                                     ) VALUES (?, ?, ?, ?, ?, ?, ?)"
                                );
                                foreach ($verifiedItems as $fi) {
                                    $insFood->execute([
                                        $bookingId,
                                        $fi['menu_item_id'],
                                        $fi['item_name'],
                                        $fi['category'],
                                        $fi['unit_price'],
                                        $fi['quantity'],
                                        $fi['subtotal'],
                                    ]);
                                }
                            }

                            $pdo->commit();

                            $responsePayload = [
                                'success'  => true,
                                'inserted' => true,
                                'message'  => 'Thank you for booking! Please save or print your confirmation.',
                                'notice'   => 'Thank you for booking! Please save or print your confirmation.',
                                'booking'  => [
                                    'id'               => $bookingId,
                                    'booking_code'     => $bookingCode,
                                    'customer_name'    => $customerName,
                                    'phone'            => $phone,
                                    'booking_date'     => $bookingDate,
                                    'booking_time'     => substr($normalizedTime, 0, 5),
                                    'table_option'     => $tableOption['table_name'],
                                    'custom_persons'   => $customPersons,
                                    'table_number'     => $chosenTableNumber,
                                    'seating_capacity' => (int)$chosenTable['seating_capacity'],
                                    'zone'             => $chosenTable['zone'],
                                    'food_items'       => $verifiedItems,
                                    'food_total'       => $foodTotal,
                                    'status'           => 'Confirmed',
                                    'session_id'       => $sessionId,
                                ],
                            ];
                            $responseCode = 200;
                        }
                    }
                }
            }
        }
    } finally {
        $rel = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $rel->execute([$lockName]);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    logZaikaaError('api_confirm_booking.php', $e);
    $responsePayload = [
        'success'  => false,
        'inserted' => false,
        'message'  => 'Database error while saving your reservation. Please try again.',
    ];
    $responseCode = 500;
}

sendZaikaaJson($responsePayload, $responseCode);
