<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
include 'includes/tenant_management_helper.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);

joynestRequireCsrfOrAbort('fetch_tenant_bookings.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

$tenantId = (int) $_SESSION['user']['id'];
$bookingId = isset($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0;
$requestType = trim((string) ($_POST['request_type'] ?? 'service'));
$priority = trim((string) ($_POST['priority'] ?? 'normal'));
$subject = trim((string) ($_POST['subject'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

if ($bookingId <= 0 || $subject === '' || $message === '' || !in_array($requestType, ['service', 'problem', 'other'], true) || !in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
    header('Location: fetch_tenant_bookings.php?error=' . urlencode('Please complete all request fields.'));
    exit;
}

$stmt = $conn->prepare("
    SELECT b.id, b.house_id, b.contract_signed, b.contract_status, h.owner_id, h.title AS house_title, r.room_name
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    WHERE b.id = ? AND b.tenant_id = ? LIMIT 1
");
$stmt->bind_param('ii', $bookingId, $tenantId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking || !$booking['contract_signed'] || $booking['contract_status'] !== 'active' || !isTenantManagementEnabled($conn, (int) $booking['owner_id'])) {
    header('Location: fetch_tenant_bookings.php?error=' . urlencode('This landlord has not enabled tenant service requests for the selected contract.'));
    exit;
}

$attachmentPath = null;
if (!empty($_FILES['attachment']['name'] ?? '')) {
    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'maintenance';
    try {
        $attachmentPath = 'uploads/maintenance/' . joynestStoreUploadedFile($_FILES['attachment'], $uploadDir, [
            'prefix' => 'maintenance',
            'allowed_extensions' => ['jpg', 'jpeg', 'png', 'pdf'],
            'allowed_mimes' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size' => 5 * 1024 * 1024,
        ]);
    } catch (RuntimeException $e) {
        header('Location: fetch_tenant_bookings.php?error=' . urlencode($e->getMessage()));
        exit;
    }
}

$insert = $conn->prepare("
    INSERT INTO tenant_service_requests (booking_id, landlord_id, tenant_id, request_type, priority, subject, message, attachment_path, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'submitted')
");
$insert->bind_param('iiisssss', $bookingId, $booking['owner_id'], $tenantId, $requestType, $priority, $subject, $message, $attachmentPath);
$ok = $insert->execute();
$requestId = (int) $insert->insert_id;
$insert->close();

if ($ok) {
    $targetName = activeContractTargetLabel($booking);
    createNotification($conn, (int) $booking['owner_id'], 'service_request', "A tenant sent a {$priority}-priority {$requestType} maintenance request for '{$targetName}'.", (string) $requestId);
    createRoleNotifications($conn, 'admin', 'service_request', "A tenant submitted a {$priority}-priority {$requestType} maintenance request for '{$targetName}'.", (string) $requestId);
    header('Location: fetch_tenant_bookings.php?success=' . urlencode('Your maintenance request was sent to the landlord.'));
    exit;
}

header('Location: fetch_tenant_bookings.php?error=' . urlencode('Failed to send your maintenance request.'));
