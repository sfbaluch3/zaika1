<?php
// Core database, hourly session manager, and helpers for Zaikaa (zaikaa_db)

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
 * Shared PDO connection to zaikaa_db.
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
 * Manage hourly booking sessions in booking_sessions:
 * - Automatically expires sessions after 60 minutes (status = 0) without ever deleting bookings.
 * - Generates a fresh session ID every hour so new users start fresh while IP booking restrictions stay enforced.
 */
function getOrRefreshBookingSession(PDO $pdo, string $ip): array
{
    $settings = getBookingSettings($pdo);
    $expiryMinutes = max(1, (int)($settings['session_expiry_minutes'] ?? 60));

    // Expire all overdue sessions globally without touching bookings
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

    // Create a fresh hourly booking session ID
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
 * Check if an IP address already has a registered booking in bookings table.
 * Each IP address can book only one table (never bypassed by session reset).
 */
function findBookingByIp(PDO $pdo, string $ip): ?array
{
    $stmt = $pdo->prepare(
        "SELECT b.id, b.booking_code, b.customer_name, b.phone, b.booking_date, b.booking_time,
                b.table_number, b.status, b.food_total, t.table_name AS option_name,
                rt.seating_capacity, rt.zone
         FROM bookings b
         LEFT JOIN table_options t ON t.id = b.table_option_id
         LEFT JOIN restaurant_tables rt ON rt.id = b.restaurant_table_id
         WHERE b.ip_address = ?
           AND LOWER(b.status) NOT IN ('cancelled', 'canceled')
         ORDER BY b.id DESC
         LIMIT 1"
    );
    $stmt->execute([$ip]);
    $row = $stmt->fetch();
    return $row ?: null;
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
