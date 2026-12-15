<?php
// Core database, auto-schema/seed verifier, Pakistan Standard Time (Asia/Karachi),
// full-duration auto-release, IP attempt control, and hourly session helpers for Zaikaa (zaika1_db)

date_default_timezone_set('Asia/Karachi');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const ZAIKAA_DB_HOST = '127.0.0.1';
const ZAIKAA_DB_NAME = 'zaika1_db';
const ZAIKAA_DB_USER = 'root';
const ZAIKAA_DB_PASS = '';
const ZAIKAA_TIMEZONE = 'Asia/Karachi';
const ZAIKAA_TIMEZONE_OFFSET = '+05:00';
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
 * Shared PDO connection to zaika1_db locked to Pakistan Standard Time (+05:00).
 * Automatically verifies required tables and all 10 restaurant_tables without deleting existing records.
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
        $pdo->exec("SET time_zone = '" . ZAIKAA_TIMEZONE_OFFSET . "'");
        ensureZaikaaSchemaAndTables($pdo);
    } catch (PDOException $e) {
        logZaikaaError('getZaikaaDB', $e);
        throw $e;
    }

    return $pdo;
}

/**
 * Automatically create required tables if they do not exist and ensure all 10 restaurant_tables
 * are present with exact seating capacities (2,2,4,4,4,6,6,8,8,10).
 * NEVER deletes existing tables, bookings, or reservation history.
 */
function ensureZaikaaSchemaAndTables(PDO $pdo): void
{
    static $verified = false;
    if ($verified) {
        return;
    }

    // Fast path: if core tables exist and all 10 restaurant_tables are seeded, skip DDL overhead
    try {
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM restaurant_tables WHERE status = 1")->fetchColumn();
        $hasAttempts = $pdo->query("SHOW TABLES LIKE 'table_booking_attempts'")->fetchColumn();
        $hasEndCol = $pdo->query("SHOW COLUMNS FROM reserved_slots LIKE 'reservation_end_time'")->fetchColumn();
        if ($cnt >= 10 && $hasAttempts && $hasEndCol) {
            $verified = true;
            return;
        }
    } catch (Throwable $e) {
        // One or more required tables do not exist yet; proceed to safe CREATE TABLE IF NOT EXISTS below.
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `table_options` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `table_name` VARCHAR(100) NOT NULL UNIQUE,
          `seats` INT NOT NULL,
          `table_count` INT NOT NULL DEFAULT 1,
          `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
          `status` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `restaurant_tables` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `table_number` INT NOT NULL UNIQUE,
          `seating_capacity` INT NOT NULL,
          `zone` VARCHAR(100) NOT NULL DEFAULT 'Main Dining Hall',
          `status` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX `idx_rt_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `booking_settings` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `setting_key` VARCHAR(100) NOT NULL UNIQUE,
          `setting_value` VARCHAR(255) NOT NULL,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `booking_sessions` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `session_id` VARCHAR(128) NOT NULL UNIQUE,
          `ip_address` VARCHAR(45) NOT NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `expires_at` DATETIME NOT NULL,
          `status` TINYINT(1) NOT NULL DEFAULT 1,
          INDEX `idx_sessions_ip` (`ip_address`),
          INDEX `idx_sessions_expires` (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `bookings` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `booking_code` VARCHAR(50) NOT NULL UNIQUE,
          `customer_name` VARCHAR(150) NOT NULL,
          `phone` VARCHAR(20) NOT NULL,
          `ip_address` VARCHAR(45) NOT NULL,
          `table_option_id` INT NOT NULL,
          `restaurant_table_id` INT NULL,
          `table_number` INT NULL,
          `custom_persons` INT NULL,
          `booking_date` DATE NOT NULL,
          `booking_time` TIME NOT NULL,
          `food_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `status` VARCHAR(30) NOT NULL DEFAULT 'Confirmed',
          `session_id` VARCHAR(128) NOT NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX `idx_bookings_phone` (`phone`),
          INDEX `idx_bookings_ip` (`ip_address`),
          INDEX `idx_bookings_option` (`table_option_id`),
          INDEX `idx_bookings_rtable` (`restaurant_table_id`),
          INDEX `idx_bookings_tnum` (`table_number`),
          INDEX `idx_bookings_session` (`session_id`),
          CONSTRAINT `fk_bookings_table_option` FOREIGN KEY (`table_option_id`) REFERENCES `table_options` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_bookings_restaurant_table` FOREIGN KEY (`restaurant_table_id`) REFERENCES `restaurant_tables` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `reserved_slots` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `booking_id` INT NOT NULL,
          `booking_date` DATE NOT NULL,
          `booking_time` TIME NOT NULL,
          `reservation_end_time` TIME NULL,
          `table_option_id` INT NOT NULL,
          `restaurant_table_id` INT NULL,
          `table_number` INT NOT NULL DEFAULT 0,
          `reserved_count` INT NOT NULL DEFAULT 1,
          `status` VARCHAR(20) NOT NULL DEFAULT 'Reserved',
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX `idx_slots_booking` (`booking_id`),
          INDEX `idx_slots_option` (`table_option_id`),
          INDEX `idx_slots_rtable` (`restaurant_table_id`),
          INDEX `idx_slots_tnum` (`table_number`),
          INDEX `idx_slots_datetime` (`booking_date`, `booking_time`),
          CONSTRAINT `fk_slots_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_slots_table_option` FOREIGN KEY (`table_option_id`) REFERENCES `table_options` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_slots_restaurant_table` FOREIGN KEY (`restaurant_table_id`) REFERENCES `restaurant_tables` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $hasEndCol = $pdo->query("SHOW COLUMNS FROM reserved_slots LIKE 'reservation_end_time'")->fetchColumn();
    if (!$hasEndCol) {
        $pdo->exec("ALTER TABLE `reserved_slots` ADD COLUMN `reservation_end_time` TIME NULL AFTER `booking_time`");
        $pdo->exec(
            "UPDATE `reserved_slots`
             SET `reservation_end_time` = TIME(DATE_ADD(TIMESTAMP(`booking_date`, `booking_time`), INTERVAL 60 MINUTE))
             WHERE `reservation_end_time` IS NULL"
        );
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `table_booking_attempts` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `booking_id` INT NULL,
          `ip_address` VARCHAR(45) NOT NULL,
          `booking_time` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `booking_attempt` INT NOT NULL DEFAULT 1,
          INDEX `idx_tba_ip_time` (`ip_address`, `booking_time`),
          INDEX `idx_tba_booking` (`booking_id`),
          CONSTRAINT `fk_tba_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Safe idempotent seeds (never delete existing rows)
    $pdo->exec(
        "INSERT IGNORE INTO `table_options` (`table_name`, `seats`, `table_count`, `is_custom`, `status`) VALUES
          ('Single Person', 1, 1, 0, 1),
          ('Couple', 2, 1, 0, 1),
          ('2 Seats', 2, 1, 0, 1),
          ('3 Seats', 3, 1, 0, 1),
          ('Overall Table', 6, 1, 0, 1),
          ('2 Tables', 8, 2, 0, 1),
          ('3 Tables', 12, 3, 0, 1),
          ('Customize for Party', 10, 4, 1, 1)"
    );

    $pdo->exec(
        "INSERT INTO `restaurant_tables` (`table_number`, `seating_capacity`, `zone`, `status`) VALUES
          (1, 2, 'Window Corner', 1),
          (2, 2, 'Cozy Alcove', 1),
          (3, 4, 'Main Dining Hall', 1),
          (4, 4, 'Garden View', 1),
          (5, 4, 'Center Lounge', 1),
          (6, 6, 'Family Hall', 1),
          (7, 6, 'Family Lounge', 1),
          (8, 8, 'Royal Family Section', 1),
          (9, 8, 'Heritage Wing', 1),
          (10, 10, 'Grand Celebration Area', 1)
        ON DUPLICATE KEY UPDATE
          `seating_capacity` = VALUES(`seating_capacity`),
          `status` = 1"
    );

    $pdo->exec(
        "INSERT IGNORE INTO `booking_settings` (`setting_key`, `setting_value`) VALUES
          ('opening_hour', '12:00'),
          ('closing_hour', '23:00'),
          ('booking_duration_minutes', '60'),
          ('max_party_size', '50'),
          ('advance_booking_days', '30'),
          ('session_expiry_minutes', '60'),
          ('timezone', 'Asia/Karachi')"
    );

    $finalCnt = (int)$pdo->query("SELECT COUNT(*) FROM restaurant_tables WHERE status = 1")->fetchColumn();
    if ($finalCnt < 10) {
        throw new RuntimeException('Failed to verify all 10 restaurant tables in zaika1_db.');
    }

    $verified = true;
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
        'timezone'                 => ZAIKAA_TIMEZONE,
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
 * Return configured reservation duration in minutes (default 60 minutes).
 */
function getBookingDurationMinutes(PDO $pdo): int
{
    $settings = getBookingSettings($pdo);
    $dur = (int)($settings['booking_duration_minutes'] ?? 60);
    return ($dur >= 15 && $dur <= 480) ? $dur : 60;
}

/**
 * Compute reservation end time (HH:MM:SS) from booking date, start time, and configured duration.
 */
function computeReservationEndTime(string $bookingDate, string $normalizedStartTime, int $durationMinutes): string
{
    $tz = new DateTimeZone(ZAIKAA_TIMEZONE);
    $dt = new DateTimeImmutable($bookingDate . ' ' . $normalizedStartTime, $tz);
    $end = $dt->modify('+' . $durationMinutes . ' minutes');
    return $end->format('H:i:s');
}

/**
 * Automatically release tables when:
 * 1. A reservation's FULL duration has passed (booking_start + duration <= NOW() in Asia/Karachi)
 *    -> bookings.status = 'Completed' & reserved_slots.status = 'Released'.
 * 2. A reservation has been cancelled -> reserved_slots.status = 'Released'.
 * Protects all historical booking rows without deleting them.
 */
function releaseExpiredAndCancelledSlots(PDO $pdo): int
{
    $duration = getBookingDurationMinutes($pdo);

    $updBookings = $pdo->prepare(
        "UPDATE bookings
         SET status = 'Completed'
         WHERE LOWER(status) = 'confirmed'
           AND DATE_ADD(TIMESTAMP(booking_date, booking_time), INTERVAL ? MINUTE) <= NOW()"
    );
    $updBookings->execute([$duration]);

    $updSlots = $pdo->prepare(
        "UPDATE reserved_slots rs
         LEFT JOIN bookings b ON b.id = rs.booking_id
         SET rs.status = 'Released'
         WHERE LOWER(rs.status) = 'reserved'
           AND (
             DATE_ADD(TIMESTAMP(rs.booking_date, rs.booking_time), INTERVAL ? MINUTE) <= NOW()
             OR b.id IS NULL
             OR LOWER(b.status) IN ('cancelled', 'canceled', 'completed')
           )"
    );
    $updSlots->execute([$duration]);

    return $duration;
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
 * Check if an IP address currently has an active confirmed reservation (until its full duration ends).
 * Stays enforced even after sessions expire.
 */
function findBookingByIp(PDO $pdo, string $ip): ?array
{
    $duration = getBookingDurationMinutes($pdo);
    $stmt = $pdo->prepare(
        "SELECT b.id, b.booking_code, b.customer_name, b.phone, b.booking_date,
                TIME_FORMAT(b.booking_time, '%H:%i') AS booking_time,
                TIME_FORMAT(DATE_ADD(TIMESTAMP(b.booking_date, b.booking_time), INTERVAL ? MINUTE), '%H:%i') AS reservation_end_time,
                b.table_number, b.status, b.food_total, t.table_name AS option_name,
                rt.seating_capacity, rt.zone
         FROM bookings b
         LEFT JOIN table_options t ON t.id = b.table_option_id
         LEFT JOIN restaurant_tables rt ON rt.id = b.restaurant_table_id
         WHERE b.ip_address = ?
           AND LOWER(b.status) = 'confirmed'
           AND DATE_ADD(TIMESTAMP(b.booking_date, b.booking_time), INTERVAL ? MINUTE) > NOW()
         ORDER BY b.id DESC
         LIMIT 1"
    );
    $stmt->execute([$duration, $ip, $duration]);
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
    header('Pragma: no-cache');
    echo json_encode($payload);
    exit;
}
