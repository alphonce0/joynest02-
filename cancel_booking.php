<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
require_once 'includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: fetch_tenant_bookings.php?error=Invalid+application+request');
    exit;
}

joynestRequireCsrfOrAbort('fetch_tenant_bookings.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
    header('Location: fetch_tenant_bookings.php?error=Invalid+application+request');
    exit;
}

$booking_id = (int) $_POST['id'];
$tenant_id = (int) $_SESSION['user']['id'];

$stmt = $conn->prepare("SELECT b.id, b.house_id, b.room_id, h.title, h.owner_id AS landlord_id, r.room_name
                        FROM bookings b
                        JOIN houses h ON b.house_id = h.id
                        LEFT JOIN rooms r ON r.id = b.room_id
                        WHERE b.id = ? AND b.tenant_id = ? LIMIT 1");
$stmt->bind_param('ii', $booking_id, $tenant_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    header('Location: fetch_tenant_bookings.php?error=Invalid+application+or+permission+denied');
    exit;
}

$conn->begin_transaction();

try {
    $updateStmt = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
    $updateStmt->bind_param('i', $booking_id);
    $updateStmt->execute();
    $updateStmt->close();

    if (!empty($booking['room_id'])) {
        syncRoomAvailability($conn, (int) $booking['room_id']);
    }
    syncHouseAvailability($conn, (int) $booking['house_id']);

    $targetName = !empty($booking['room_name']) ? $booking['room_name'] . " in '{$booking['title']}'" : $booking['title'];
    createNotification($conn, (int) $booking['landlord_id'], 'application_status', "A tenant withdrew a rental application for '{$targetName}'.", (string) $booking_id);
    createNotification($conn, $tenant_id, 'application_status', "Your rental application for '{$targetName}' was withdrawn successfully.", (string) $booking_id);

    $conn->commit();

    header('Location: fetch_tenant_bookings.php?success=Rental+application+withdrawn+successfully');
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    header('Location: fetch_tenant_bookings.php?error=' . urlencode($e->getMessage()));
    exit;
}

