<?php
// Database configuration and shared helpers for Zaika Table Booking (zaika1_db)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const DB_HOST = '127.0.0.1';
const DB_NAME = 'zaika1_db';
const DB_USER = 'root';
const DB_PASS = '';

/**
 * Returns a shared PDO connection to zaika1_db.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

/**
 * Get the client IP address reliably from REMOTE_ADDR so bots cannot spoof headers.
 */
function getClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return substr(trim($ip), 0, 45);
}

/**
 * Normalize a phone number to digits for reliable duplicate matching.
 */
function normalizePhone(string $phone): string
{
    return preg_replace('/[^0-9]/', '', trim($phone));
}

/**
 * Automatically complete bookings older than 5 hours and release their tables back to Available.
 * A user can only book a table once in 5 hours with the same IP address and phone number.
 */
function expireOldBookings(PDO $pdo): void
{
    $expiredStmt = $pdo->query(
        "SELECT id, table_id
         FROM user_input
         WHERE status = 'active'
           AND created_at <= DATE_SUB(NOW(), INTERVAL 5 HOUR)"
    );
    $expiredRows = $expiredStmt->fetchAll();

    if (empty($expiredRows)) {
        return;
    }

    $updBooking = $pdo->prepare("UPDATE user_input SET status = 'completed' WHERE id = ?");
    $checkTable = $pdo->prepare("SELECT COUNT(*) FROM user_input WHERE table_id = ? AND status = 'active'");
    $freeTable  = $pdo->prepare("UPDATE tables SET status = 'Available' WHERE id = ?");

    foreach ($expiredRows as $row) {
        $updBooking->execute([(int)$row['id']]);
        $checkTable->execute([(int)$row['table_id']]);
        if ((int)$checkTable->fetchColumn() === 0) {
            $freeTable->execute([(int)$row['table_id']]);
        }
    }
}

/**
 * Build the user-facing rate-limit block message based on block count and duration.
 */
function getBlockMessage(int $blockCount, int $blockSeconds): string
{
    if ($blockCount >= 2 || $blockSeconds >= 600) {
        return 'Too many attempts! You are temporarily blocked from booking for 10 minutes. Please try again later';
    }
    if ($blockSeconds <= 35) {
        return 'Too many attempts! You already have a table. This phone number is temporarily blocked from booking for 30 seconds. Please try again later';
    }
    return 'Too many attempts! You are temporarily blocked from booking for 1 minute. Please try again later';
}

/**
 * Check if a user already has an active or recent (within 5 hours) booking by phone number or IP address.
 */
function findRecentOrActiveBooking(PDO $pdo, string $phoneNumber, string $normalizedPhone, string $ip): ?array
{
    $sql = "SELECT u.id, u.table_id, t.table_number, u.status, u.created_at,
                   GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(u.created_at, INTERVAL 5 HOUR))) AS cooldown_seconds
            FROM user_input u
            LEFT JOIN tables t ON t.id = u.table_id
            WHERE (u.status = 'active' OR u.created_at > DATE_SUB(NOW(), INTERVAL 5 HOUR))
              AND (u.ipaddress = ?";
    $params = [$ip];

    if ($phoneNumber !== '' && strlen($normalizedPhone) >= 7) {
        $sql .= " OR u.phone_number = ? OR REPLACE(REPLACE(REPLACE(u.phone_number, '-', ''), ' ', ''), '+', '') = ?";
        $params[] = $phoneNumber;
        $params[] = $normalizedPhone;
    }

    $sql .= ") ORDER BY u.id DESC LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Check current block status for an IP/session/phone WITHOUT incrementing attempts.
 * Automatically unblocks expired blocks in the database.
 */
function checkRateLimitStatus(PDO $pdo, string $ip, string $sessionId, string $normalizedPhone = ''): array
{
    $sql = "SELECT id, login_time, login_attempt, block_count, blocked_until,
                   CASE WHEN blocked_until IS NOT NULL AND blocked_until > NOW()
                        THEN TIMESTAMPDIFF(SECOND, NOW(), blocked_until)
                        ELSE 0 END AS remaining_seconds,
                   CASE WHEN blocked_until IS NOT NULL AND blocked_until > NOW()
                        THEN TIMESTAMPDIFF(SECOND, login_time, blocked_until)
                        ELSE 0 END AS block_duration_seconds,
                   CASE WHEN blocked_until IS NOT NULL AND blocked_until <= NOW()
                        THEN 1 ELSE 0 END AS block_expired
            FROM field_login_attempt
            WHERE ipaddress = ? OR session_id = ?";
    $params = [$ip, $sessionId];

    if ($normalizedPhone !== '' && strlen($normalizedPhone) >= 7) {
        $sql .= " OR (phone <> '' AND REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') = ?)";
        $params[] = $normalizedPhone;
    }

    $sql .= " ORDER BY (blocked_until IS NOT NULL AND blocked_until > NOW()) DESC, block_count DESC, id ASC LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    if (!$row) {
        return [
            'blocked'           => false,
            'remaining_seconds' => 0,
            'block_count'       => 0,
            'message'           => '',
        ];
    }

    if ((int)$row['remaining_seconds'] > 0) {
        $blockCount = max(1, (int)$row['block_count']);
        $durationSec = max((int)$row['remaining_seconds'], (int)$row['block_duration_seconds']);
        return [
            'blocked'           => true,
            'remaining_seconds' => (int)$row['remaining_seconds'],
            'block_count'       => $blockCount,
            'message'           => getBlockMessage($blockCount, $durationSec),
        ];
    }

    // Automatically unblock if timeout has passed
    if ((int)$row['block_expired'] === 1) {
        $unblock = $pdo->prepare(
            "UPDATE field_login_attempt
             SET blocked_until = NULL, login_attempt = 0, login_time = NOW()
             WHERE id = ?"
        );
        $unblock->execute([$row['id']]);
    }

    return [
        'blocked'           => false,
        'remaining_seconds' => 0,
        'block_count'       => (int)$row['block_count'],
        'message'           => '',
    ];
}

/**
 * Record a booking button attempt and enforce rate limits on the backend:
 * - 5 clicks within 1 minute -> first block (30s for duplicate phone/IP spam, 60s for general spam)
 * - Repeating after first block -> 10 minutes (600s)
 * - Auto-unblock after timeout
 */
function recordAndEnforceRateLimit(
    PDO $pdo,
    string $ip,
    string $sessionId,
    string $phone,
    int $firstBlockSeconds = 60
): array {
    $normalizedPhone = normalizePhone($phone);
    $pdo->beginTransaction();
    try {
        $sql = "SELECT id, login_time, login_attempt, block_count, blocked_until,
                       TIMESTAMPDIFF(SECOND, login_time, NOW()) AS window_elapsed,
                       CASE WHEN blocked_until IS NOT NULL AND blocked_until > NOW()
                            THEN TIMESTAMPDIFF(SECOND, NOW(), blocked_until)
                            ELSE 0 END AS remaining_seconds,
                       CASE WHEN blocked_until IS NOT NULL AND blocked_until > NOW()
                            THEN TIMESTAMPDIFF(SECOND, login_time, blocked_until)
                            ELSE 0 END AS block_duration_seconds,
                       CASE WHEN blocked_until IS NOT NULL AND blocked_until <= NOW()
                            THEN 1 ELSE 0 END AS block_expired
                FROM field_login_attempt
                WHERE ipaddress = ? OR session_id = ?";
        $params = [$ip, $sessionId];

        if ($normalizedPhone !== '' && strlen($normalizedPhone) >= 7) {
            $sql .= " OR (phone <> '' AND REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') = ?)";
            $params[] = $normalizedPhone;
        }

        $sql .= " ORDER BY (blocked_until IS NOT NULL AND blocked_until > NOW()) DESC, block_count DESC, id ASC LIMIT 1 FOR UPDATE";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        if (!$row) {
            $ins = $pdo->prepare(
                "INSERT INTO field_login_attempt (phone, session_id, ipaddress, login_time, login_attempt, block_count, blocked_until)
                 VALUES (?, ?, ?, NOW(), 1, 0, NULL)"
            );
            $ins->execute([$phone, $sessionId, $ip]);
            $pdo->commit();

            return [
                'blocked'           => false,
                'remaining_seconds' => 0,
                'block_count'       => 0,
                'attempts'          => 1,
                'message'           => '',
            ];
        }

        // Currently actively blocked
        if ((int)$row['remaining_seconds'] > 0) {
            $blockCount = max(1, (int)$row['block_count']);
            $durationSec = max((int)$row['remaining_seconds'], (int)$row['block_duration_seconds']);
            $pdo->commit();
            return [
                'blocked'           => true,
                'remaining_seconds' => (int)$row['remaining_seconds'],
                'block_count'       => $blockCount,
                'attempts'          => (int)$row['login_attempt'],
                'message'           => getBlockMessage($blockCount, $durationSec),
            ];
        }

        $currentBlockCount = (int)$row['block_count'];
        $blockExpired = ((int)$row['block_expired'] === 1);
        $windowElapsed = (int)$row['window_elapsed'];

        // If previously blocked and timeout expired, or 1-minute window elapsed, start fresh 1-minute window with attempt = 1
        if ($blockExpired || (int)$row['login_attempt'] <= 0 || $windowElapsed >= 60) {
            $newAttempts = 1;
            $upd = $pdo->prepare(
                "UPDATE field_login_attempt
                 SET phone = ?, session_id = ?, ipaddress = ?, login_time = NOW(), login_attempt = ?, blocked_until = NULL
                 WHERE id = ?"
            );
            $upd->execute([$phone, $sessionId, $ip, $newAttempts, $row['id']]);
            $pdo->commit();

            return [
                'blocked'           => false,
                'remaining_seconds' => 0,
                'block_count'       => $currentBlockCount,
                'attempts'          => $newAttempts,
                'message'           => '',
            ];
        }

        // Still within the 1-minute window -> increment attempt count
        $newAttempts = (int)$row['login_attempt'] + 1;

        if ($newAttempts >= 5) {
            $newBlockCount = $currentBlockCount + 1;
            $blockSeconds = ($newBlockCount === 1) ? $firstBlockSeconds : 600;

            $upd = $pdo->prepare(
                "UPDATE field_login_attempt
                 SET phone = ?, session_id = ?, ipaddress = ?, login_time = NOW(), login_attempt = ?, block_count = ?,
                     blocked_until = DATE_ADD(NOW(), INTERVAL " . (int)$blockSeconds . " SECOND)
                 WHERE id = ?"
            );
            $upd->execute([$phone, $sessionId, $ip, $newAttempts, $newBlockCount, $row['id']]);
            $pdo->commit();

            return [
                'blocked'           => true,
                'remaining_seconds' => $blockSeconds,
                'block_count'       => $newBlockCount,
                'attempts'          => $newAttempts,
                'message'           => getBlockMessage($newBlockCount, $blockSeconds),
            ];
        }

        $upd = $pdo->prepare(
            "UPDATE field_login_attempt
             SET phone = ?, session_id = ?, ipaddress = ?, login_attempt = ?
             WHERE id = ?"
        );
        $upd->execute([$phone, $sessionId, $ip, $newAttempts, $row['id']]);
        $pdo->commit();

        return [
            'blocked'           => false,
            'remaining_seconds' => 0,
            'block_count'       => $currentBlockCount,
            'attempts'          => $newAttempts,
            'message'           => '',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Reset attempt counter after a legitimate booking succeeds so subsequent duplicate retries
 * are counted freshly (5 wrong retries in 1 minute -> 30-second phone block).
 */
function resetAttemptsAfterSuccess(PDO $pdo, string $ip, string $sessionId, string $phone): void
{
    $stmt = $pdo->prepare(
        "UPDATE field_login_attempt
         SET phone = ?, login_attempt = 0, login_time = NOW()
         WHERE (ipaddress = ? OR session_id = ?)
           AND (blocked_until IS NULL OR blocked_until <= NOW())"
    );
    $stmt->execute([$phone, $ip, $sessionId]);
}

/**
 * Send a JSON response and exit.
 */
function sendJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}
