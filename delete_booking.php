<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
header('Content-Type: application/json');

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/notification_helper.php';
require_once __DIR__ . '/includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit;
}

if (!isset($_POST['id']) || !ctype_digit((string) $_POST['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid booking ID.']);
    exit;
}

joynestRequireCsrfOrAbort(null, true);

$bookingId = (int) $_POST['id'];

$stmt = $conn->prepare("SELECT b.id, b.house_id, COALESCE(b.user_id, b.tenant_id) AS tenant_user_id, h.title
                        FROM bookings b
                        JOIN houses h ON h.id = b.house_id
                        WHERE b.id = ?
                        LIMIT 1");
$stmt->bind_param('i', $bookingId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    echo json_encode(['success' => false, 'message' => 'Booking not found.']);
    exit;
}

$conn->begin_transaction();

try {
    $deleteStmt = $conn->prepare('DELETE FROM bookings WHERE id = ?');
    $deleteStmt->bind_param('i', $bookingId);
    $deleteStmt->execute();
    $deleteStmt->close();

    syncHouseAvailability($conn, (int) $booking['house_id']);

    $tenantUserId = (int) $booking['tenant_user_id'];
    if ($tenantUserId > 0) {
        createNotification(
            $conn,
            $tenantUserId,
            'booking_status',
            "Your booking for '{$booking['title']}' has been removed by admin.",
            (string) $bookingId
        );
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Booking deleted successfully.']);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('delete_booking failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Failed to delete booking.']);
}
