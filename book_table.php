<?php
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

$fullName    = trim((string)($_POST['full_name'] ?? ''));
$phoneNumber = trim((string)($_POST['phone_number'] ?? ''));
$date        = trim((string)($_POST['date'] ?? ''));
$time        = trim((string)($_POST['time'] ?? ''));
$guests      = trim((string)($_POST['guests'] ?? ''));
$tableId     = isset($_POST['table_id']) ? (int)$_POST['table_id'] : 0;

$ip        = getClientIp();
$sessionId = session_id();

$responsePayload = null;
$responseCode    = 200;

try {
    $pdo = getDB();

    // Serialize concurrent requests from the same IP to prevent bot race conditions
    $lockName = 'zaika1_book_' . md5($ip);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lockStmt->execute([$lockName]);

    try {
        // 1. Enforce backend rate limiting BEFORE validation or booking
        $rateLimit = recordAndEnforceRateLimit($pdo, $ip, $sessionId, $phoneNumber);
        if ($rateLimit['blocked']) {
            $responsePayload = [
                'success'           => false,
                'blocked'           => true,
                'remaining_seconds' => $rateLimit['remaining_seconds'],
                'block_count'       => $rateLimit['block_count'],
                'message'           => $rateLimit['message'],
            ];
            $responseCode = 429;
        } elseif ($fullName === '' || $phoneNumber === '' || $date === '' || $time === '' || $guests === '') {
            $responsePayload = [
                'success' => false,
                'blocked' => false,
                'message' => 'Please fill in all required reservation fields.',
            ];
            $responseCode = 400;
        } else {
            $normalizedPhone = normalizePhone($phoneNumber);

            if (strlen($normalizedPhone) < 7) {
                $responsePayload = [
                    'success' => false,
                    'blocked' => false,
                    'message' => 'Please enter a valid phone number.',
                ];
                $responseCode = 400;
            } elseif ($tableId <= 0) {
                $responsePayload = [
                    'success' => false,
                    'blocked' => false,
                    'message' => 'Please select an available table.',
                ];
                $responseCode = 400;
            } else {
                // 2. Transaction: duplicate check (phone_number & ipaddress) + table lock + booking insert
                $pdo->beginTransaction();

                // Allow only one active booking per phone number and prevent duplicate bookings by IP address & phone number
                $dupStmt = $pdo->prepare(
                    "SELECT id
                     FROM user_input
                     WHERE status = 'active'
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
                        'blocked'    => false,
                        'error_type' => 'duplicate',
                        'message'    => 'You have already reserved one table.',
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
                            'success' => false,
                            'blocked' => false,
                            'message' => 'Selected table does not exist.',
                        ];
                        $responseCode = 404;
                    } elseif (strcasecmp($table['status'], 'Available') !== 0) {
                        $pdo->rollBack();
                        $responsePayload = [
                            'success' => false,
                            'blocked' => false,
                            'message' => 'Selected table is already booked. Please choose another available table.',
                        ];
                        $responseCode = 409;
                    } else {
                        $insertStmt = $pdo->prepare(
                            "INSERT INTO user_input (table_id, full_name, phone_number, date, time, guests, session_id, ipaddress, status)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')"
                        );
                        $insertStmt->execute([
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

                        $updateTable = $pdo->prepare("UPDATE tables SET status = 'Booked' WHERE id = ?");
                        $updateTable->execute([$tableId]);

                        $pdo->commit();

                        $responsePayload = [
                            'success'      => true,
                            'blocked'      => false,
                            'booking_id'   => $bookingId,
                            'table_id'     => (int)$table['id'],
                            'table_number' => (int)$table['table_number'],
                            'message'      => 'Booking confirmed! Table ' . $table['table_number'] . ' has been reserved successfully.',
                        ];
                        $responseCode = 200;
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
    $responsePayload = [
        'success' => false,
        'blocked' => false,
        'message' => 'An error occurred while processing your booking. Please try again.',
    ];
    $responseCode = 500;
}

sendJson($responsePayload, $responseCode);
