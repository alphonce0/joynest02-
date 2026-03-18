<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
include 'sms_sender.php';
require_once 'includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage_bookings.php?error=Invalid+application+selected');
    exit;
}

joynestRequireCsrfOrAbort('manage_bookings.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
    header('Location: manage_bookings.php?error=Invalid+application+selected');
    exit;
}

$booking_id = (int) $_POST['id'];

$stmt = $conn->prepare("SELECT b.id, b.house_id, b.room_id, b.application_code, COALESCE(b.user_id, b.tenant_id) AS tenant_user_id, u.phone, h.title, r.room_name
                        FROM bookings b
                        LEFT JOIN users u ON u.id = COALESCE(b.user_id, b.tenant_id)
                        JOIN houses h ON h.id = b.house_id
                        LEFT JOIN rooms r ON r.id = b.room_id
                        WHERE b.id = ? LIMIT 1");
$stmt->bind_param('i', $booking_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    header('Location: manage_bookings.php?error=Rental+application+not+found');
    exit;
}

$conn->begin_transaction();

try {
    $updateStmt = $conn->prepare("UPDATE bookings SET status = 'rejected', reviewed_at = NOW(), rejected_at = NOW() WHERE id = ?");
    $updateStmt->bind_param('i', $booking_id);
    $updateStmt->execute();
    $updateStmt->close();

    if (!empty($booking['room_id'])) {
        syncRoomAvailability($conn, (int) $booking['room_id']);
    }
    syncHouseAvailability($conn, (int) $booking['house_id']);
    $targetName = !empty($booking['room_name']) ? $booking['room_name'] . " in '{$booking['title']}'" : $booking['title'];
    $applicationCode = $booking['application_code'] ?: ('APP-' . str_pad((string) $booking_id, 6, '0', STR_PAD_LEFT));
    createNotification($conn, (int) $booking['tenant_user_id'], 'application_status', "Your rental application {$applicationCode} for '{$targetName}' has been rejected by admin.", (string) $booking_id);

    $conn->commit();

    if (!empty($booking['phone'])) {
        sendSMS($booking['phone'], "Your rental application {$applicationCode} for '{$targetName}' has been rejected by admin.");
    }

    header('Location: manage_bookings.php?success=Rental+application+rejected+successfully');
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    header('Location: manage_bookings.php?error=Failed+to+reject+rental+application');
    exit;
}

