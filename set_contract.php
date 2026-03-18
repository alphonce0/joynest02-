<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
include 'includes/tenant_management_helper.php';

header('Content-Type: application/json');

tenantManagementEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access denied']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['booking_id'], $_POST['start_date'], $_POST['end_date'], $_FILES['contract_file'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields']);
    exit;
}

joynestRequireCsrfOrAbort(null, true);

$landlord_id = (int) $_SESSION['user']['id'];
$booking_id = (int) $_POST['booking_id'];
$start_date = trim((string) $_POST['start_date']);
$end_date = trim((string) $_POST['end_date']);
$contract_file = $_FILES['contract_file'];

if ($start_date === '' || $end_date === '') {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => 'Start date and end date are required']);
    exit;
}
if (strtotime($end_date) < strtotime($start_date)) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => 'End date must be after the start date']);
    exit;
}

$ownershipStmt = $conn->prepare('SELECT b.id, b.tenant_id, b.house_id, b.room_id, h.title AS house_title, u.phone AS tenant_phone, r.room_name
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN users u ON u.id = b.tenant_id
    LEFT JOIN rooms r ON r.id = b.room_id
    WHERE b.id = ? AND h.owner_id = ? LIMIT 1');
$ownershipStmt->bind_param('ii', $booking_id, $landlord_id);
$ownershipStmt->execute();
$ownsBooking = $ownershipStmt->get_result()->fetch_assoc();
$ownershipStmt->close();

if (!$ownsBooking) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'You can only update bookings for your own houses']);
    exit;
}

$upload_dir = __DIR__ . DIRECTORY_SEPARATOR . 'contracts';
try {
    $filename = joynestStoreUploadedFile($contract_file, $upload_dir, [
        'prefix' => 'contract',
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
        'allowed_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
        'max_size' => 8 * 1024 * 1024,
    ]);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}

$conn->begin_transaction();

try {
    $updateStmt = $conn->prepare("UPDATE bookings
        SET start_date = ?, end_date = ?, contract_file = ?, contract_signed = 1,
            contract_status = 'active', contract_terminated_at = NULL, contract_termination_reason = NULL,
            contract_reminder_sent_at = NULL, status = 'completed'
        WHERE id = ?");
    $updateStmt->bind_param('sssi', $start_date, $end_date, $filename, $booking_id);

    if (!$updateStmt->execute()) {
        throw new RuntimeException('Database error updating booking');
    }
    $updateStmt->close();

    if (!empty($ownsBooking['room_id'])) {
        syncRoomAvailability($conn, (int) $ownsBooking['room_id']);
    }
    syncHouseAvailability($conn, (int) $ownsBooking['house_id']);

    $targetName = activeContractTargetLabel($ownsBooking);
    $tenantMessage = "Your contract for '{$targetName}' has been signed and is now active.";
    createNotification($conn, (int) $ownsBooking['tenant_id'], 'contract_signed', $tenantMessage, (string) $booking_id);
    $conn->commit();

    if (!empty($ownsBooking['tenant_phone'])) {
        include_once 'sms_sender.php';
        sendSMS($ownsBooking['tenant_phone'], "JoyNest: Your contract for '{$targetName}' is now active from {$start_date} to {$end_date}.");
    }

    $redirectUrl = null;
    if (isTenantManagementEnabled($conn, $landlord_id)) {
        $redirectUrl = 'manage_tenants.php?booking_id=' . $booking_id;
    }
    echo json_encode([
        'status' => 'success',
        'message' => 'Contract saved and agreement confirmed.',
        'redirect_url' => $redirectUrl,
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('Contract upload failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to save the contract.']);
}
$conn->close();
