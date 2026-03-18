<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
if (($user['user_type'] ?? '') !== 'admin') {
    apiError('Only admins can use this endpoint.', 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $sql = "
        SELECT b.id, b.status, b.start_date, b.end_date, b.created_at,
               COALESCE(u.name, 'Unknown tenant') AS tenant_name,
               COALESCE(u.phone, '') AS tenant_phone,
               h.id AS house_id, h.title AS house_title, h.location,
               COALESCE(hd.price, 0) AS price,
               r.room_name,
               (
                   SELECT image_url
                   FROM house_images hi
                   WHERE hi.house_id = h.id
                   LIMIT 1
               ) AS image_url
        FROM bookings b
        LEFT JOIN users u ON u.id = COALESCE(b.user_id, b.tenant_id)
        JOIN houses h ON h.id = b.house_id
        LEFT JOIN rooms r ON r.id = b.room_id
        LEFT JOIN house_details hd ON hd.house_id = h.id
        ORDER BY b.created_at DESC
    ";
    $result = $conn->query($sql);

    $bookings = [];
    $statusCount = ['pending' => 0, 'approved' => 0, 'cancelled' => 0, 'completed' => 0];
    while ($result && $row = $result->fetch_assoc()) {
        $status = strtolower((string) $row['status']);
        if (isset($statusCount[$status])) {
            $statusCount[$status]++;
        }
        $row['id'] = (int) $row['id'];
        $row['house_id'] = (int) $row['house_id'];
        $row['price'] = (float) $row['price'];
        $bookings[] = $row;
    }

    apiJson([
        'success' => true,
        'totals' => $statusCount,
        'bookings' => $bookings,
    ]);
}

apiMethod('POST');

$data = apiReadJsonBody();
$bookingId = (int) ($data['booking_id'] ?? 0);
$action = trim((string) ($data['action'] ?? ''));

if ($bookingId <= 0 || !in_array($action, ['approve', 'cancel'], true)) {
    apiError('Please provide a valid booking action.', 422);
}

$stmt = $conn->prepare("
    SELECT b.id, b.house_id, b.room_id, b.status, COALESCE(b.user_id, b.tenant_id) AS tenant_user_id, u.phone, h.title, r.room_name
    FROM bookings b
    LEFT JOIN users u ON u.id = COALESCE(b.user_id, b.tenant_id)
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    WHERE b.id = ?
    LIMIT 1
");
$stmt->bind_param('i', $bookingId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    apiError('Booking not found.', 404);
}

$nextStatus = $action === 'approve' ? 'approved' : 'cancelled';
if (strtolower((string) $booking['status']) === $nextStatus) {
    apiJson([
        'success' => true,
        'message' => 'Booking already has that status.',
    ]);
}

$conn->begin_transaction();

try {
    $updateStmt = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ?');
    $updateStmt->bind_param('si', $nextStatus, $bookingId);
    $updateStmt->execute();
    $updateStmt->close();

    if (!empty($booking['room_id'])) {
        syncRoomAvailability($conn, (int) $booking['room_id']);
    }
    syncHouseAvailability($conn, (int) $booking['house_id']);

    $targetName = !empty($booking['room_name'])
        ? $booking['room_name'] . " in '{$booking['title']}'"
        : $booking['title'];
    $verb = $action === 'approve' ? 'approved' : 'cancelled by admin';
    createNotification($conn, (int) $booking['tenant_user_id'], 'booking_status', "Your booking for '{$targetName}' has been {$verb}.", (string) $bookingId);

    $conn->commit();

    if (!empty($booking['phone'])) {
        sendSMS($booking['phone'], "Your booking for '{$targetName}' has been {$verb}.");
    }
} catch (Throwable $e) {
    $conn->rollback();
    apiError('Failed to update booking.', 500);
}

apiJson([
    'success' => true,
    'message' => $action === 'approve' ? 'Booking approved successfully.' : 'Booking cancelled successfully.',
]);
