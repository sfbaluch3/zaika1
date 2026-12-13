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
 * Build the user-facing rate-limit block message based on block count.
 */
function getBlockMessage(int $blockCount): string
{
    if ($blockCount <= 1) {
        return 'Too many attempts! You are temporarily blocked from booking for 1 minute. Please try again later';
    }
    return 'Too many attempts! You are temporarily blocked from booking for 10 minutes. Please try again later';
}

/**
 * Check current block status for an IP/session WITHOUT incrementing attempts.
 * Automatically unblocks expired blocks in the database.
 */
function checkRateLimitStatus(PDO $pdo, string $ip, string $sessionId): array
{
    $stmt = $pdo->prepare(
        "SELECT id, login_attempt, block_count, blocked_until,
                CASE WHEN blocked_until IS NOT NULL AND blocked_until > NOW()
                     THEN TIMESTAMPDIFF(SECOND, NOW(), blocked_until)
                     ELSE 0 END AS remaining_seconds,
                CASE WHEN blocked_until IS NOT NULL AND blocked_until <= NOW()
                     THEN 1 ELSE 0 END AS block_expired
         FROM field_login_attempt
         WHERE ipaddress = ? OR session_id = ?
         ORDER BY (blocked_until IS NOT NULL AND blocked_until > NOW()) DESC, block_count DESC, id ASC
         LIMIT 1"
    );
    $stmt->execute([$ip, $sessionId]);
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
        return [
            'blocked'           => true,
            'remaining_seconds' => (int)$row['remaining_seconds'],
            'block_count'       => $blockCount,
            'message'           => getBlockMessage($blockCount),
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
 * - 5 clicks within 1 minute -> block for 1 minute
 * - Repeating after first block -> block for 10 minutes
 * - Auto-unblock after timeout
 */
function recordAndEnforceRateLimit(PDO $pdo, string $ip, string $sessionId, string $phone): array
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT id, login_time, login_attempt, block_count, blocked_until,
                    TIMESTAMPDIFF(SECOND, login_time, NOW()) AS window_elapsed,
                    CASE WHEN blocked_until IS NOT NULL AND blocked_until > NOW()
                         THEN TIMESTAMPDIFF(SECOND, NOW(), blocked_until)
                         ELSE 0 END AS remaining_seconds,
                    CASE WHEN blocked_until IS NOT NULL AND blocked_until <= NOW()
                         THEN 1 ELSE 0 END AS block_expired
             FROM field_login_attempt
             WHERE ipaddress = ? OR session_id = ?
             ORDER BY (blocked_until IS NOT NULL AND blocked_until > NOW()) DESC, block_count DESC, id ASC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([$ip, $sessionId]);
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
            $pdo->commit();
            return [
                'blocked'           => true,
                'remaining_seconds' => (int)$row['remaining_seconds'],
                'block_count'       => $blockCount,
                'attempts'          => (int)$row['login_attempt'],
                'message'           => getBlockMessage($blockCount),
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
            $blockMinutes = ($newBlockCount === 1) ? 1 : 10;

            $upd = $pdo->prepare(
                "UPDATE field_login_attempt
                 SET phone = ?, session_id = ?, ipaddress = ?, login_attempt = ?, block_count = ?,
                     blocked_until = DATE_ADD(NOW(), INTERVAL " . (int)$blockMinutes . " MINUTE)
                 WHERE id = ?"
            );
            $upd->execute([$phone, $sessionId, $ip, $newAttempts, $newBlockCount, $row['id']]);
            $pdo->commit();

            return [
                'blocked'           => true,
                'remaining_seconds' => $blockMinutes * 60,
                'block_count'       => $newBlockCount,
                'attempts'          => $newAttempts,
                'message'           => getBlockMessage($newBlockCount),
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
 * Send a JSON response and exit.
 */
function sendJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}
