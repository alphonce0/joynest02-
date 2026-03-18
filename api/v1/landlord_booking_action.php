<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
if (($user['user_type'] ?? '') !== 'landlord') {
    apiError('Only landlords can use this endpoint.', 403);
}

apiMethod('POST');

$data = apiReadJsonBody();
$bookingId = (int) ($data['booking_id'] ?? 0);
$action = trim((string) ($data['action'] ?? ''));
$landlordId = (int) $user['id'];

if ($bookingId <= 0 || !in_array($action, ['approve', 'cancel'], true)) {
    apiError('Invalid booking action.', 422);
}

$stmt = $conn->prepare("
    SELECT b.id, b.tenant_id, b.house_id, b.room_id, h.owner_id, h.title, u.phone, r.room_name
    FROM bookings b
    JOIN houses h ON b.house_id = h.id
    LEFT JOIN users u ON b.tenant_id = u.id
    LEFT JOIN rooms r ON b.room_id = r.id
    WHERE b.id = ?
    LIMIT 1
");
if (!$stmt) {
    apiError('Unable to load booking.', 500);
}
$stmt->bind_param('i', $bookingId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking || (int) $booking['owner_id'] !== $landlordId) {
    apiError('Unauthorized action.', 403);
}

$newStatus = $action === 'approve' ? 'approved' : 'cancelled';
$conn->begin_transaction();

try {
    $updateBooking = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ?');
    $updateBooking->bind_param('si', $newStatus, $bookingId);
    $updateBooking->execute();
    $updateBooking->close();

    if (!empty($booking['room_id'])) {
        syncRoomAvailability($conn, (int) $booking['room_id']);
    }
    syncHouseAvailability($conn, (int) $booking['house_id']);

    $targetName = !empty($booking['room_name']) ? $booking['room_name'] : $booking['title'];
    $tenantMessage = $action === 'approve'
        ? "Your booking for '{$targetName}' has been approved."
        : "Your booking for '{$targetName}' has been cancelled by the landlord.";
    createNotification($conn, (int) $booking['tenant_id'], 'booking_status', $tenantMessage, (string) $bookingId);

    $conn->commit();
    if (!empty($booking['phone'])) {
        sendSMS($booking['phone'], $tenantMessage);
    }

    apiJson([
        'success' => true,
        'message' => 'Booking updated successfully.',
        'status' => $newStatus,
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('Mobile booking update failed: ' . $e->getMessage());
    apiError('Failed to update booking.', 500);
}
