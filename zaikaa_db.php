<?php
// Core database, auto-release, IP attempt control, and hourly session helpers for Zaikaa (zaika1_db)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const ZAIKAA_DB_HOST = '127.0.0.1';
const ZAIKAA_DB_NAME = 'zaika1_db';
const ZAIKAA_DB_USER = 'root';
const ZAIKAA_DB_PASS = '';
const ZAIKAA_ERROR_LOG = __DIR__ . '/db_errors.log';

/**
 * Log database/application errors cleanly to db_errors.log and PHP error_log.
 */
function logZaikaaError(string $context, Throwable $e): void
{
    $line = sprintf(
        "[%s] [%s] [IP:%s] %s (code=%s) in %s:%d%s",
        date('Y-m-d H:i:s'),
        $context,
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $e->getMessage(),
        (string)$e->getCode(),
        $e->getFile(),
        $e->getLine(),
        PHP_EOL
    );
    @file_put_contents(ZAIKAA_ERROR_LOG, $line, FILE_APPEND | LOCK_EX);
    error_log(trim($line));
}

/**
 * Shared PDO connection to zaika1_db.
 */
function getZaikaaDB(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . ZAIKAA_DB_HOST . ';dbname=' . ZAIKAA_DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, ZAIKAA_DB_USER, ZAIKAA_DB_PASS, $options);
    } catch (PDOException $e) {
        logZaikaaError('getZaikaaDB', $e);
        throw $e;
    }

    return $pdo;
}

/**
 * Reliable client IP from REMOTE_ADDR.
 */
function getZaikaaIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return substr(trim($ip), 0, 45);
}

/**
 * Normalize phone number to digits for clean matching.
 */
function normalizeZaikaaPhone(string $phone): string
{
    return preg_replace('/[^0-9]/', '', trim($phone));
}

/**
 * Fetch booking_settings as key => value map.
 */
function getBookingSettings(PDO $pdo): array
{
    $defaults = [
        'opening_hour'             => '12:00',
        'closing_hour'             => '23:00',
        'booking_duration_minutes' => '60',
        'max_party_size'           => '50',
        'advance_booking_days'     => '30',
        'session_expiry_minutes'   => '60',
    ];

    try {
        $rows = $pdo->query("SELECT setting_key, setting_value FROM booking_settings")->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        logZaikaaError('getBookingSettings', $e);
    }

    return $defaults;
}

/**
 * Automatically release tables when:
 * 1. A reservation's date and time have passed -> status='Completed' & slot='Released'
 * 2. A reservation has been cancelled -> slot='Released'
 * Protects all historical booking rows without deleting them.
 */
function releaseExpiredAndCancelledSlots(PDO $pdo): void
{
    // 1. Mark past confirmed reservations as Completed
    $pdo->exec(
        "UPDATE bookings
         SET status = 'Completed'
         WHERE LOWER(status) = 'confirmed'
           AND TIMESTAMP(booking_date, booking_time) < NOW()"
    );

    // 2. Release reserved_slots whose parent booking is Cancelled/Completed or whose date+time has passed
    $pdo->exec(
        "UPDATE reserved_slots rs
         LEFT JOIN bookings b ON b.id = rs.booking_id
         SET rs.status = 'Released'
         WHERE LOWER(rs.status) = 'reserved'
           AND (
             TIMESTAMP(rs.booking_date, rs.booking_time) < NOW()
             OR b.id IS NULL
             OR LOWER(b.status) IN ('cancelled', 'canceled', 'completed')
           )"
    );
}

/**
 * Manage hourly booking sessions in booking_sessions:
 * - Automatically expires sessions after 60 minutes (status = 0) without deleting bookings.
 * - Never bypasses IP-based booking restrictions.
 */
function getOrRefreshBookingSession(PDO $pdo, string $ip): array
{
    $settings = getBookingSettings($pdo);
    $expiryMinutes = max(1, (int)($settings['session_expiry_minutes'] ?? 60));

    $pdo->exec("UPDATE booking_sessions SET status = 0 WHERE status = 1 AND expires_at <= NOW()");

    $currentSid = $_SESSION['zaikaa_booking_sid'] ?? '';

    if ($currentSid !== '') {
        $stmt = $pdo->prepare(
            "SELECT session_id, ip_address, created_at, expires_at, status,
                    TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS remaining_seconds
             FROM booking_sessions
             WHERE session_id = ?
               AND status = 1
               AND expires_at > NOW()
             LIMIT 1"
        );
        $stmt->execute([$currentSid]);
        $row = $stmt->fetch();
        if ($row) {
            return [
                'session_id'        => $row['session_id'],
                'expires_at'        => $row['expires_at'],
                'remaining_seconds' => max(0, (int)$row['remaining_seconds']),
                'refreshed'         => false,
            ];
        }
    }

    $newSid = 'ZK-' . bin2hex(random_bytes(16));
    $_SESSION['zaikaa_booking_sid'] = $newSid;

    $ins = $pdo->prepare(
        "INSERT INTO booking_sessions (session_id, ip_address, created_at, expires_at, status)
         VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? MINUTE), 1)"
    );
    $ins->execute([$newSid, $ip, $expiryMinutes]);

    $fetch = $pdo->prepare(
        "SELECT session_id, expires_at, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS remaining_seconds
         FROM booking_sessions
         WHERE session_id = ?
         LIMIT 1"
    );
    $fetch->execute([$newSid]);
    $created = $fetch->fetch();

    return [
        'session_id'        => $created['session_id'] ?? $newSid,
        'expires_at'        => $created['expires_at'] ?? date('Y-m-d H:i:s', time() + $expiryMinutes * 60),
        'remaining_seconds' => max(0, (int)($created['remaining_seconds'] ?? $expiryMinutes * 60)),
        'refreshed'         => true,
    ];
}

/**
 * Check if an IP address currently has an active confirmed reservation.
 * Stays enforced even after sessions expire.
 */
function findBookingByIp(PDO $pdo, string $ip): ?array
{
    $stmt = $pdo->prepare(
        "SELECT b.id, b.booking_code, b.customer_name, b.phone, b.booking_date,
                TIME_FORMAT(b.booking_time, '%H:%i') AS booking_time,
                b.table_number, b.status, b.food_total, t.table_name AS option_name,
                rt.seating_capacity, rt.zone
         FROM bookings b
         LEFT JOIN table_options t ON t.id = b.table_option_id
         LEFT JOIN restaurant_tables rt ON rt.id = b.restaurant_table_id
         WHERE b.ip_address = ?
           AND LOWER(b.status) = 'confirmed'
           AND TIMESTAMP(b.booking_date, b.booking_time) >= NOW()
         ORDER BY b.id DESC
         LIMIT 1"
    );
    $stmt->execute([$ip]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Inspect table_booking_attempts for IP rate-limit status WITHOUT adding a new attempt:
 * - 5 booking attempts within 1 minute -> block IP for 1 minute ("Please try again after 1 minute.")
 * - Active duplicate-IP 1-minute cooldown -> ("You have already booked a table. Please try again later.")
 */
function checkTableBookingAttemptLimit(PDO $pdo, string $ip): array
{
    // 1. Check duplicate-IP 1-minute cooldown flag (booking_attempt = 99)
    $dupCool = $pdo->prepare(
        "SELECT TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(booking_time, INTERVAL 1 MINUTE)) AS rem
         FROM table_booking_attempts
         WHERE ip_address = ?
           AND booking_attempt = 99
           AND booking_time > DATE_SUB(NOW(), INTERVAL 1 MINUTE)
         ORDER BY id DESC
         LIMIT 1"
    );
    $dupCool->execute([$ip]);
    $dupRow = $dupCool->fetch();
    if ($dupRow && (int)$dupRow['rem'] > 0) {
        return [
            'blocked'           => true,
            'reason'            => 'duplicate_ip_cooldown',
            'remaining_seconds' => (int)$dupRow['rem'],
            'attempts_in_min'   => 1,
            'message'           => 'You have already booked a table. Please try again later.',
        ];
    }

    // 2. Count attempts in the trailing 1-minute window
    $cntStmt = $pdo->prepare(
        "SELECT COUNT(*) AS cnt,
                MIN(booking_time) AS earliest_time,
                MAX(booking_time) AS latest_time
         FROM table_booking_attempts
         WHERE ip_address = ?
           AND booking_attempt BETWEEN 1 AND 50
           AND booking_time > DATE_SUB(NOW(), INTERVAL 1 MINUTE)"
    );
    $cntStmt->execute([$ip]);
    $cntRow = $cntStmt->fetch();
    $count = (int)($cntRow['cnt'] ?? 0);

    if ($count >= 5 && !empty($cntRow['latest_time'])) {
        $remStmt = $pdo->prepare(
            "SELECT GREATEST(1, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(?, INTERVAL 1 MINUTE))) AS rem"
        );
        $remStmt->execute([$cntRow['latest_time']]);
        $rem = (int)$remStmt->fetchColumn();

        return [
            'blocked'           => true,
            'reason'            => 'rate_limit',
            'remaining_seconds' => $rem,
            'attempts_in_min'   => $count,
            'message'           => 'Please try again after 1 minute.',
        ];
    }

    return [
        'blocked'           => false,
        'reason'            => '',
        'remaining_seconds' => 0,
        'attempts_in_min'   => $count,
        'message'           => '',
    ];
}

/**
 * Record an attempt row in table_booking_attempts.
 */
function logTableBookingAttempt(PDO $pdo, string $ip, ?int $bookingId, int $attemptNumber): void
{
    $ins = $pdo->prepare(
        "INSERT INTO table_booking_attempts (booking_id, ip_address, booking_time, booking_attempt)
         VALUES (?, ?, NOW(), ?)"
    );
    $ins->execute([$bookingId, $ip, $attemptNumber]);
}

/**
 * Resolve a matching table_option_id based on seat capacity when customer selects a table directly.
 */
function resolveTableOptionIdForSeats(PDO $pdo, int $seats): int
{
    $stmt = $pdo->prepare(
        "SELECT id FROM table_options WHERE status = 1 ORDER BY ABS(seats - ?) ASC, id ASC LIMIT 1"
    );
    $stmt->execute([$seats]);
    $id = (int)$stmt->fetchColumn();
    return $id > 0 ? $id : 1;
}

/**
 * Send JSON response with no-store cache headers.
 */
function sendZaikaaJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload);
    exit;
}
