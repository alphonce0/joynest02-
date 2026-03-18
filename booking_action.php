<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
include 'sms_sender.php';
require_once 'includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: landlord_bookings.php?error=Invalid+application+request');
    exit;
}

joynestRequireCsrfOrAbort('landlord_bookings.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

$booking_id = (int) ($_POST['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');
$landlord_id = (int) $_SESSION['user']['id'];

if (!in_array($action, ['approve', 'reject'], true)) {
    header('Location: landlord_bookings.php?error=Invalid+application+action');
    exit;
}

$stmt = $conn->prepare("SELECT b.id, b.tenant_id, b.house_id, b.room_id, b.application_code, h.owner_id, h.title, u.phone, r.room_name
                        FROM bookings b
                        JOIN houses h ON b.house_id = h.id
                        LEFT JOIN users u ON b.tenant_id = u.id
                        LEFT JOIN rooms r ON b.room_id = r.id
                        WHERE b.id = ? LIMIT 1");
$stmt->bind_param('i', $booking_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking || (int) $booking['owner_id'] !== $landlord_id) {
    header('Location: landlord_bookings.php?error=Unauthorized+application+action');
    exit;
}

$new_booking_status = $action === 'approve' ? 'approved' : 'rejected';
$conn->begin_transaction();

try {
    $updateBooking = $conn->prepare("UPDATE bookings
        SET status = ?, reviewed_at = NOW(),
            approved_at = CASE WHEN ? = 'approved' THEN NOW() ELSE approved_at END,
            rejected_at = CASE WHEN ? = 'rejected' THEN NOW() ELSE rejected_at END
        WHERE id = ?");
    $updateBooking->bind_param('sssi', $new_booking_status, $new_booking_status, $new_booking_status, $booking_id);
    $updateBooking->execute();
    $updateBooking->close();

    if (!empty($booking['room_id'])) {
        syncRoomAvailability($conn, (int) $booking['room_id']);
    }
    syncHouseAvailability($conn, (int) $booking['house_id']);

    $targetName = !empty($booking['room_name']) ? $booking['room_name'] : $booking['title'];
    $applicationCode = $booking['application_code'] ?: ('APP-' . str_pad((string) $booking_id, 6, '0', STR_PAD_LEFT));
    $tenantMessage = $action === 'approve'
        ? "Your rental application {$applicationCode} for '{$targetName}' has been approved."
        : "Your rental application {$applicationCode} for '{$targetName}' has been rejected by the landlord.";
    createNotification($conn, (int) $booking['tenant_id'], 'application_status', $tenantMessage, (string) $booking_id);

    $conn->commit();

    if (!empty($booking['phone'])) {
        $sms_message = $action === 'approve'
            ? "Your rental application {$applicationCode} for '{$targetName}' has been approved."
            : "Your rental application {$applicationCode} for '{$targetName}' has been rejected.";
        sendSMS($booking['phone'], $sms_message);
    }

    header('Location: landlord_bookings.php?success=Rental+application+' . urlencode($new_booking_status) . '+successfully');
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    error_log('Rental application update failed: ' . $e->getMessage());
    header('Location: landlord_bookings.php?error=Failed+to+update+rental+application');
    exit;
}

