<?php
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson([
        'success'  => false,
        'inserted' => false,
        'message'  => 'Method not allowed.',
    ], 405);
}

$fullName    = trim((string)($_POST['full_name'] ?? ''));
$phoneNumber = trim((string)($_POST['phone_number'] ?? ''));
$date        = trim((string)($_POST['date'] ?? ''));
$time        = trim((string)($_POST['time'] ?? ''));
$guests      = trim((string)($_POST['guests'] ?? ''));
$tableId     = isset($_POST['table_id']) ? (int)$_POST['table_id'] : 0;

$ip              = getClientIp();
$sessionId       = session_id();
$normalizedPhone = normalizePhone($phoneNumber);

$responsePayload = null;
$responseCode    = 200;

try {
    $pdo = getDB();

    // Serialize concurrent requests from the same IP to prevent bot race conditions
    $lockName = 'zaika1_book_' . md5($ip);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lockStmt->execute([$lockName]);

    try {
        // 0. Expire bookings older than 5 hours so users can book again after the 5-hour cooldown
        expireOldBookings($pdo);

        // 1. Check if IP, session, or phone number is currently actively blocked
        $currentBlock = checkRateLimitStatus($pdo, $ip, $sessionId, $normalizedPhone);
        if ($currentBlock['blocked']) {
            $responsePayload = [
                'success'           => false,
                'inserted'          => false,
                'blocked'           => true,
                'remaining_seconds' => $currentBlock['remaining_seconds'],
                'block_count'       => $currentBlock['block_count'],
                'message'           => $currentBlock['message'],
            ];
            $responseCode = 429;
        } else {
            // 2. Check whether this phone number or IP already has a table booked within the last 5 hours
            $existingBooking = findRecentOrActiveBooking($pdo, $phoneNumber, $normalizedPhone, $ip);

            if ($existingBooking !== null) {
                // Duplicate attempt: 5 wrong retries in 1 minute -> block phone number & IP for 30 seconds (10 min on repeat)
                $rateLimit = recordAndEnforceRateLimit($pdo, $ip, $sessionId, $phoneNumber, 30);

                if ($rateLimit['blocked']) {
                    $responsePayload = [
                        'success'           => false,
                        'inserted'          => false,
                        'blocked'           => true,
                        'remaining_seconds' => $rateLimit['remaining_seconds'],
                        'block_count'       => $rateLimit['block_count'],
                        'message'           => $rateLimit['message'],
                    ];
                    $responseCode = 429;
                } else {
                    $tableLabel = !empty($existingBooking['table_number'])
                        ? 'Table ' . $existingBooking['table_number']
                        : 'a table';
                    $responsePayload = [
                        'success'          => false,
                        'inserted'         => false,
                        'blocked'          => false,
                        'error_type'       => 'duplicate',
                        'cooldown_seconds' => (int)$existingBooking['cooldown_seconds'],
                        'message'          => 'You already have a table (' . $tableLabel . '). A user can only book a table once in 5 hours with the same phone number and IP address.',
                    ];
                    $responseCode = 409;
                }
            } else {
                // 3. General rate limiting: 5 clicks within 1 minute -> 1 minute block (10 minutes on repeat)
                $rateLimit = recordAndEnforceRateLimit($pdo, $ip, $sessionId, $phoneNumber, 60);

                if ($rateLimit['blocked']) {
                    $responsePayload = [
                        'success'           => false,
                        'inserted'          => false,
                        'blocked'           => true,
                        'remaining_seconds' => $rateLimit['remaining_seconds'],
                        'block_count'       => $rateLimit['block_count'],
                        'message'           => $rateLimit['message'],
                    ];
                    $responseCode = 429;
                } elseif ($fullName === '' || $phoneNumber === '' || $date === '' || $time === '' || $guests === '') {
                    $responsePayload = [
                        'success'  => false,
                        'inserted' => false,
                        'blocked'  => false,
                        'message'  => 'Please fill in all required reservation fields.',
                    ];
                    $responseCode = 400;
                } elseif (strlen($normalizedPhone) < 7) {
                    $responsePayload = [
                        'success'  => false,
                        'inserted' => false,
                        'blocked'  => false,
                        'message'  => 'Please enter a valid phone number.',
                    ];
                    $responseCode = 400;
                } elseif ($tableId <= 0) {
                    $responsePayload = [
                        'success'  => false,
                        'inserted' => false,
                        'blocked'  => false,
                        'message'  => 'Please select an available table.',
                    ];
                    $responseCode = 400;
                } else {
                    // 4. Atomic transaction: duplicate lock check + table lock + prepared INSERT + mark Booked
                    $pdo->beginTransaction();

                    $dupStmt = $pdo->prepare(
                        "SELECT id, table_id
                         FROM user_input
                         WHERE (status = 'active' OR created_at > DATE_SUB(NOW(), INTERVAL 5 HOUR))
                           AND (
                             phone_number = ?
                             OR REPLACE(REPLACE(REPLACE(phone_number, '-', ''), ' ', ''), '+', '') = ?
                             OR ipaddress = ?
                           )
                         LIMIT 1
                         FOR UPDATE"
                    );
                    $dupStmt->execute([$phoneNumber, $normalizedPhone, $ip]);

                    if ($dupStmt->fetch()) {
                        $pdo->rollBack();
                        $responsePayload = [
                            'success'    => false,
                            'inserted'   => false,
                            'blocked'    => false,
                            'error_type' => 'duplicate',
                            'message'    => 'You already have a table. A user can only book a table once in 5 hours with the same phone number and IP address.',
                        ];
                        $responseCode = 409;
                    } else {
                        $tableStmt = $pdo->prepare(
                            "SELECT id, table_number, seats, status
                             FROM tables
                             WHERE id = ?
                             FOR UPDATE"
                        );
                        $tableStmt->execute([$tableId]);
                        $table = $tableStmt->fetch();

                        if (!$table) {
                            $pdo->rollBack();
                            $responsePayload = [
                                'success'  => false,
                                'inserted' => false,
                                'blocked'  => false,
                                'message'  => 'Selected table does not exist.',
                            ];
                            $responseCode = 404;
                        } elseif (strcasecmp($table['status'], 'Available') !== 0) {
                            $pdo->rollBack();
                            $responsePayload = [
                                'success'  => false,
                                'inserted' => false,
                                'blocked'  => false,
                                'message'  => 'Selected table is already booked. Please choose another available table.',
                            ];
                            $responseCode = 409;
                        } else {
                            $insertStmt = $pdo->prepare(
                                "INSERT INTO user_input (table_id, full_name, phone_number, date, time, guests, session_id, ipaddress, status)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')"
                            );
                            $insertOk = $insertStmt->execute([
                                $tableId,
                                $fullName,
                                $phoneNumber,
                                $date,
                                $time,
                                $guests,
                                $sessionId,
                                $ip,
                            ]);

                            $bookingId = (int)$pdo->lastInsertId();

                            if (!$insertOk || $insertStmt->rowCount() !== 1 || $bookingId <= 0) {
                                $pdo->rollBack();
                                throw new RuntimeException('INSERT into user_input did not persist a new row.');
                            }

                            $updateTable = $pdo->prepare("UPDATE tables SET status = 'Booked' WHERE id = ?");
                            $updateTable->execute([$tableId]);

                            if (!$pdo->commit()) {
                                throw new RuntimeException('Failed to commit booking transaction.');
                            }

                            // Reset attempt count so subsequent wrong duplicate attempts are counted cleanly (5 in 1 min -> 30s block)
                            resetAttemptsAfterSuccess($pdo, $ip, $sessionId, $phoneNumber);

                            $responsePayload = [
                                'success'      => true,
                                'inserted'     => true,
                                'blocked'      => false,
                                'booking_id'   => $bookingId,
                                'table_id'     => (int)$table['id'],
                                'table_number' => (int)$table['table_number'],
                                'message'      => 'Booking confirmed! Table ' . $table['table_number'] . ' has been reserved successfully (Booking #' . $bookingId . ').',
                            ];
                            $responseCode = 200;
                        }
                    }
                }
            }
        }
    } finally {
        $releaseStmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $releaseStmt->execute([$lockName]);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    logDbError('book_table.php', $e);
    $responsePayload = [
        'success'  => false,
        'inserted' => false,
        'blocked'  => false,
        'message'  => 'Database error while saving your booking. Please try again later.',
    ];
    $responseCode = 500;
}

sendJson($responsePayload, $responseCode);
