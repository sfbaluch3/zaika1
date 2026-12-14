<?php
require_once __DIR__ . '/zaikaa_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendZaikaaJson([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

$customerName = trim((string)($_POST['customer_name'] ?? ''));
$phone        = trim((string)($_POST['phone'] ?? ''));
$bookingCode  = trim((string)($_POST['booking_code'] ?? ''));
$requestType  = trim((string)($_POST['request_type'] ?? 'Update'));
$message      = trim((string)($_POST['message'] ?? ''));
$ip           = getZaikaaIp();
$normPhone    = normalizeZaikaaPhone($phone);

if ($customerName === '' || $phone === '' || $message === '') {
    sendZaikaaJson([
        'success' => false,
        'message' => 'Please enter your name, phone number, and request message.',
    ], 400);
}

if (strlen($normPhone) < 7) {
    sendZaikaaJson([
        'success' => false,
        'message' => 'Please enter a valid phone number.',
    ], 400);
}

$allowedTypes = ['Update', 'Cancel', 'Table Change', 'Time Change'];
if (!in_array($requestType, $allowedTypes, true)) {
    $requestType = 'Update';
}

try {
    $pdo = getZaikaaDB();

    // Locate the customer's booking by booking_code, phone number, or IP address
    $booking = null;
    if ($bookingCode !== '') {
        $stmt = $pdo->prepare("SELECT id, booking_code FROM bookings WHERE booking_code = ? LIMIT 1");
        $stmt->execute([$bookingCode]);
        $booking = $stmt->fetch();
    }

    if (!$booking) {
        $stmt = $pdo->prepare(
            "SELECT id, booking_code
             FROM bookings
             WHERE phone = ?
                OR REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') = ?
                OR ip_address = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([$phone, $normPhone, $ip]);
        $booking = $stmt->fetch();
    }

    if (!$booking) {
        sendZaikaaJson([
            'success' => false,
            'message' => 'No reservation found matching your booking code or phone number. Please verify your booking number.',
        ], 404);
    }

    $ins = $pdo->prepare(
        "INSERT INTO booking_requests (booking_id, customer_name, phone, request_type, message, status)
         VALUES (?, ?, ?, ?, ?, 'Pending')"
    );
    $ins->execute([
        (int)$booking['id'],
        $customerName,
        $phone,
        $requestType,
        $message,
    ]);

    $requestId = (int)$pdo->lastInsertId();

    sendZaikaaJson([
        'success'      => true,
        'request_id'   => $requestId,
        'booking_code' => $booking['booking_code'],
        'message'      => 'Your ' . strtolower($requestType) . ' request (#' . $requestId . ') for booking ' . $booking['booking_code'] . ' has been submitted. Our Zaikaa concierge team will contact you shortly.',
    ]);
} catch (Throwable $e) {
    logZaikaaError('api_booking_request.php', $e);
    sendZaikaaJson([
        'success' => false,
        'message' => 'Unable to submit your request right now. Please try again.',
    ], 500);
}
