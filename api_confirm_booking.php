<?php
require_once __DIR__ . '/zaikaa_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendZaikaaJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Method not allowed.',
    ], 405);
}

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
$restaurantTableId = isset($input['restaurant_table_id']) ? (int)$input['restaurant_table_id'] : 0;
$tableOptionId     = isset($input['table_option_id']) ? (int)$input['table_option_id'] : 0;

$ip = getZaikaaIp();
$normPhone = normalizeZaikaaPhone($phone);

$responsePayload = null;
$responseCode    = 200;

try {
    $pdo = getZaikaaDB();

    // Per-IP lock to prevent race conditions and concurrent duplicate inserts
    $lockName = 'zaika1_confirm_' . md5($ip);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lockStmt->execute([$lockName]);

    try {
        // 1. Auto-release passed and cancelled table reservations first
        releaseExpiredAndCancelledSlots($pdo);

        // 2. Maintain hourly session without bypassing IP restrictions
        $sessionInfo = getOrRefreshBookingSession($pdo, $ip);
        $sessionId = $sessionInfo['session_id'];

        // 3. Check if IP is currently rate-limited (5 attempts/min or 1-min duplicate cooldown)
        $limitStatus = checkTableBookingAttemptLimit($pdo, $ip);
        if ($limitStatus['blocked']) {
            $responsePayload = [
                'success'           => false,
                'inserted'          => false,
                'blocked'           => true,
                'error_type'        => $limitStatus['reason'],
                'remaining_seconds' => $limitStatus['remaining_seconds'],
                'message'           => $limitStatus['message'],
            ];
            $responseCode = 429;
        } else {
            // 4. Verify whether this IP address already has an active confirmed reservation
            $existingIp = findBookingByIp($pdo, $ip);
            if ($existingIp !== null) {
                // Restrict further booking attempts from this IP for 1 minute
                logTableBookingAttempt($pdo, $ip, (int)$existingIp['id'], 99);
                $responsePayload = [
                    'success'           => false,
                    'inserted'          => false,
                    'blocked'           => true,
                    'error_type'        => 'duplicate_ip',
                    'booking_code'      => $existingIp['booking_code'],
                    'remaining_seconds' => 60,
                    'message'           => 'You have already booked a table. Please try again later.',
                ];
                $responseCode = 409;
            } else {
                // 5. Count and log this booking attempt in table_booking_attempts (limit 5 attempts/min)
                $nextAttempt = $limitStatus['attempts_in_min'] + 1;
                if ($nextAttempt > 5) {
                    $responsePayload = [
                        'success'           => false,
                        'inserted'          => false,
                        'blocked'           => true,
                        'error_type'        => 'rate_limit',
                        'remaining_seconds' => 60,
                        'message'           => 'Please try again after 1 minute.',
                    ];
                    $responseCode = 429;
                } else {
                    logTableBookingAttempt($pdo, $ip, null, $nextAttempt);

                    if ($nextAttempt === 5 && ($customerName === '' || $phone === '' || $bookingDate === '' || $bookingTime === '' || $restaurantTableId <= 0)) {
                        $responsePayload = [
                            'success'           => false,
                            'inserted'          => false,
                            'blocked'           => true,
                            'error_type'        => 'rate_limit',
                            'remaining_seconds' => 60,
                            'message'           => 'Please try again after 1 minute.',
                        ];
                        $responseCode = 429;
                    } elseif ($customerName === '' || $phone === '' || $bookingDate === '' || $bookingTime === '') {
                        $responsePayload = [
                            'success'  => false,
                            'inserted' => false,
                            'blocked'  => false,
                            'message'  => 'Please fill in your full name, phone number, booking date, and booking time.',
                        ];
                        $responseCode = 400;
                    } elseif (strlen($normPhone) < 7) {
                        $responsePayload = [
                            'success'  => false,
                            'inserted' => false,
                            'blocked'  => false,
                            'message'  => 'Please enter a valid phone number.',
                        ];
                        $responseCode = 400;
                    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
                        $responsePayload = [
                            'success'  => false,
                            'inserted' => false,
                            'blocked'  => false,
                            'message'  => 'Please select a valid booking date.',
                        ];
                        $responseCode = 400;
                    } elseif (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $bookingTime)) {
                        $responsePayload = [
                            'success'  => false,
                            'inserted' => false,
                            'blocked'  => false,
                            'message'  => 'Please select a valid booking time.',
                        ];
                        $responseCode = 400;
                    } elseif ($restaurantTableId <= 0) {
                        $responsePayload = [
                            'success'  => false,
                            'inserted' => false,
                            'blocked'  => false,
                            'message'  => 'Please select an available table before confirming.',
                        ];
                        $responseCode = 400;
                    } else {
                        $normalizedTime = strlen($bookingTime) === 5 ? ($bookingTime . ':00') : $bookingTime;

                        // Reject past date/time
                        if (strtotime($bookingDate . ' ' . $normalizedTime) < time() - 60) {
                            $responsePayload = [
                                'success'  => false,
                                'inserted' => false,
                                'blocked'  => false,
                                'message'  => 'Please select an upcoming date and time.',
                            ];
                            $responseCode = 400;
                        } else {
                            // 6. Atomic transaction with FOR UPDATE locks
                            $pdo->beginTransaction();

                            // Re-check IP inside transaction
                            $dupIpStmt = $pdo->prepare(
                                "SELECT id, booking_code
                                 FROM bookings
                                 WHERE ip_address = ?
                                   AND LOWER(status) = 'confirmed'
                                   AND TIMESTAMP(booking_date, booking_time) >= NOW()
                                 LIMIT 1
                                 FOR UPDATE"
                            );
                            $dupIpStmt->execute([$ip]);
                            $dupIpRow = $dupIpStmt->fetch();

                            if ($dupIpRow) {
                                $pdo->rollBack();
                                logTableBookingAttempt($pdo, $ip, (int)$dupIpRow['id'], 99);
                                $responsePayload = [
                                    'success'           => false,
                                    'inserted'          => false,
                                    'blocked'           => true,
                                    'error_type'        => 'duplicate_ip',
                                    'remaining_seconds' => 60,
                                    'message'           => 'You have already booked a table. Please try again later.',
                                ];
                                $responseCode = 409;
                            } else {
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
                                        'blocked'  => false,
                                        'message'  => 'Selected table does not exist.',
                                    ];
                                    $responseCode = 404;
                                } else {
                                    $chosenTableId     = (int)$chosenTable['id'];
                                    $chosenTableNumber = (int)$chosenTable['table_number'];
                                    $chosenSeats       = (int)$chosenTable['seating_capacity'];

                                    // Check overlapping bookings within 60-minute window on same date for this table
                                    $overlapStmt = $pdo->prepare(
                                        "SELECT id
                                         FROM reserved_slots
                                         WHERE booking_date = ?
                                           AND LOWER(status) = 'reserved'
                                           AND (restaurant_table_id = ? OR table_number = ?)
                                           AND ABS(TIME_TO_SEC(TIMEDIFF(booking_time, ?))) < 3600
                                         LIMIT 1
                                         FOR UPDATE"
                                    );
                                    $overlapStmt->execute([$bookingDate, $chosenTableId, $chosenTableNumber, $normalizedTime]);

                                    if ($overlapStmt->fetch()) {
                                        $pdo->rollBack();
                                        $responsePayload = [
                                            'success'    => false,
                                            'inserted'   => false,
                                            'blocked'    => false,
                                            'error_type' => 'slot_booked',
                                            'message'    => 'Table ' . $chosenTableNumber . ' is already booked for this date and time. Please select another available table or time.',
                                        ];
                                        $responseCode = 409;
                                    } else {
                                        if ($tableOptionId <= 0) {
                                            $tableOptionId = resolveTableOptionIdForSeats($pdo, $chosenSeats);
                                        }

                                        $bookingCode = 'ZAIKAA-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

                                        $insBooking = $pdo->prepare(
                                            "INSERT INTO bookings (
                                                booking_code, customer_name, phone, ip_address,
                                                table_option_id, restaurant_table_id, table_number, custom_persons,
                                                booking_date, booking_time, food_total, status, session_id
                                             ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, 0.00, 'Confirmed', ?)"
                                        );
                                        $ok = $insBooking->execute([
                                            $bookingCode,
                                            $customerName,
                                            $phone,
                                            $ip,
                                            $tableOptionId,
                                            $chosenTableId,
                                            $chosenTableNumber,
                                            $bookingDate,
                                            $normalizedTime,
                                            $sessionId,
                                        ]);

                                        $bookingId = (int)$pdo->lastInsertId();
                                        if (!$ok || $insBooking->rowCount() !== 1 || $bookingId <= 0) {
                                            $pdo->rollBack();
                                            throw new RuntimeException('Failed to insert reservation into zaika1_db.bookings.');
                                        }

                                        $insSlot = $pdo->prepare(
                                            "INSERT INTO reserved_slots (
                                                booking_id, booking_date, booking_time,
                                                table_option_id, restaurant_table_id, table_number,
                                                reserved_count, status
                                             ) VALUES (?, ?, ?, ?, ?, ?, 1, 'Reserved')"
                                        );
                                        $insSlot->execute([
                                            $bookingId,
                                            $bookingDate,
                                            $normalizedTime,
                                            $tableOptionId,
                                            $chosenTableId,
                                            $chosenTableNumber,
                                        ]);

                                        // Attach booking_id to the latest attempt record
                                        $updAtt = $pdo->prepare(
                                            "UPDATE table_booking_attempts
                                             SET booking_id = ?
                                             WHERE ip_address = ? AND booking_id IS NULL
                                             ORDER BY id DESC
                                             LIMIT 1"
                                        );
                                        $updAtt->execute([$bookingId, $ip]);

                                        $pdo->commit();

                                        $responsePayload = [
                                            'success'  => true,
                                            'inserted' => true,
                                            'blocked'  => false,
                                            'message'  => 'Your reservation is confirmed! Table ' . $chosenTableNumber . ' (' . $chosenSeats . ' Seats) has been booked successfully.',
                                            'booking'  => [
                                                'id'               => $bookingId,
                                                'booking_code'     => $bookingCode,
                                                'customer_name'    => $customerName,
                                                'phone'            => $phone,
                                                'booking_date'     => $bookingDate,
                                                'booking_time'     => substr($normalizedTime, 0, 5),
                                                'table_number'     => $chosenTableNumber,
                                                'seating_capacity' => $chosenSeats,
                                                'zone'             => $chosenTable['zone'],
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
        'blocked'  => false,
        'message'  => 'Database error while saving your reservation. Please try again.',
    ];
    $responseCode = 500;
}

sendZaikaaJson($responsePayload, $responseCode);
