<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
header('Content-Type: application/json');

require_once 'includes/db.php';
require_once 'includes/notification_helper.php';
require_once 'includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data) || !isset($data['action'], $data['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$action = (string) $data['action'];
$bookingId = (int) $data['id'];

if (!in_array($action, ['approve', 'reject', 'delete'], true) || $bookingId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;
}

$stmt = $conn->prepare("SELECT b.id, b.house_id, b.status, COALESCE(b.user_id, b.tenant_id) AS tenant_user_id, h.title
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

$currentStatus = strtolower((string) $booking['status']);
$tenantUserId = (int) $booking['tenant_user_id'];
$houseId = (int) $booking['house_id'];
$houseTitle = (string) $booking['title'];

if ($action === 'approve' && $currentStatus === 'approved') {
    echo json_encode(['success' => false, 'message' => 'Booking is already approved.']);
    exit;
}

if ($action === 'reject' && in_array($currentStatus, ['rejected', 'cancelled'], true)) {
    echo json_encode(['success' => false, 'message' => 'Application is already closed.']);
    exit;
}

$conn->begin_transaction();

try {
    if ($action === 'delete') {
        $deleteStmt = $conn->prepare('DELETE FROM bookings WHERE id = ?');
        $deleteStmt->bind_param('i', $bookingId);
        $deleteStmt->execute();
        $deleteStmt->close();

        syncHouseAvailability($conn, $houseId);

        if ($tenantUserId > 0) {
            createNotification($conn, $tenantUserId, 'application_status', "Your rental application for '{$houseTitle}' has been removed by admin.", (string) $bookingId);
        }

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Rental application deleted successfully.']);
        exit;
    }

    $newStatus = $action === 'approve' ? 'approved' : 'rejected';
    $updateStmt = $conn->prepare("UPDATE bookings
        SET status = ?, reviewed_at = NOW(),
            approved_at = CASE WHEN ? = 'approved' THEN NOW() ELSE approved_at END,
            rejected_at = CASE WHEN ? = 'rejected' THEN NOW() ELSE rejected_at END
        WHERE id = ?");
    $updateStmt->bind_param('sssi', $newStatus, $newStatus, $newStatus, $bookingId);
    $updateStmt->execute();
    $updateStmt->close();

    syncHouseAvailability($conn, $houseId);

    if ($tenantUserId > 0) {
        $message = $action === 'approve'
            ? "Your rental application for '{$houseTitle}' has been approved."
            : "Your rental application for '{$houseTitle}' has been rejected by admin.";
        createNotification($conn, $tenantUserId, 'application_status', $message, (string) $bookingId);
    }

    $conn->commit();
    echo json_encode([
        'success' => true,
        'message' => $action === 'approve' ? 'Rental application approved successfully.' : 'Rental application rejected successfully.',
        'new_status' => $newStatus,
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('manage_bookings_actions failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Failed to update rental application.']);
}
