<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
include 'includes/tenant_management_helper.php';
include 'sms_sender.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/input_validation.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    header('Location: login.php');
    exit;
}

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);

joynestRequireCsrfOrAbort('landlord_bookings.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

$landlordId = (int) $_SESSION['user']['id'];
$action = $_POST['action'] ?? '';
$bookingId = isset($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0;

if ($bookingId <= 0 || !in_array($action, ['update_tenant', 'terminate_contract', 'respond_request'], true)) {
    header('Location: landlord_bookings.php?error=' . urlencode('Invalid tenant-management request.'));
    exit;
}

$bookingStmt = $conn->prepare("
    SELECT b.id, b.tenant_id, b.house_id, b.room_id, b.contract_signed, b.contract_status, h.owner_id,
           h.title AS house_title, r.room_name, u.phone AS tenant_phone
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    LEFT JOIN users u ON u.id = b.tenant_id
    WHERE b.id = ? AND h.owner_id = ? LIMIT 1
");
$bookingStmt->bind_param('ii', $bookingId, $landlordId);
$bookingStmt->execute();
$booking = $bookingStmt->get_result()->fetch_assoc();
$bookingStmt->close();

if (!$booking || !isTenantManagementEnabled($conn, $landlordId)) {
    header('Location: landlord_bookings.php?error=' . urlencode('Tenant management is not available for this booking.'));
    exit;
}

$targetName = activeContractTargetLabel($booking);

if ($action === 'update_tenant') {
    $tenantName = trim((string) ($_POST['tenant_name'] ?? ''));
    $tenantPhone = trim((string) ($_POST['tenant_phone'] ?? ''));
    $tenantDocumentType = trim((string) ($_POST['tenant_document_type'] ?? ''));
    $tenantIdentityNumber = trim((string) ($_POST['tenant_identity_number'] ?? ''));
    $tenantBio = trim((string) ($_POST['tenant_bio'] ?? ''));
    $tenantNotes = trim((string) ($_POST['tenant_notes'] ?? ''));

    if ($tenantName === '') {
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode('Tenant name is required.'));
        exit;
    }

    if ($tenantPhone !== '' && !joynestIsValidTanzaniaPhone($tenantPhone)) {
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode(joynestPhoneValidationMessage()));
        exit;
    }

    $documentError = joynestValidateDocumentSelection($tenantDocumentType, $tenantIdentityNumber);
    if ($documentError !== null) {
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode($documentError));
        exit;
    }

    $tenantPhone = $tenantPhone !== '' ? joynestNormalizeTanzaniaPhone($tenantPhone) : '';
    $tenantDocumentType = joynestNormalizeDocumentType($tenantDocumentType);

    $conn->begin_transaction();
    try {
        $userStmt = $conn->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?');
        $userStmt->bind_param('ssi', $tenantName, $tenantPhone, $booking['tenant_id']);
        $userStmt->execute();
        $userStmt->close();

        $profileCheck = $conn->prepare('SELECT id FROM user_profiles WHERE user_id = ? LIMIT 1');
        $profileCheck->bind_param('i', $booking['tenant_id']);
        $profileCheck->execute();
        $existingProfile = $profileCheck->get_result()->fetch_assoc();
        $profileCheck->close();

        if ($existingProfile) {
            $profileStmt = $conn->prepare('UPDATE user_profiles SET name = ?, phone = ?, bio = ?, identity_number = ?, document_type = ? WHERE user_id = ?');
            $profileStmt->bind_param('sssssi', $tenantName, $tenantPhone, $tenantBio, $tenantIdentityNumber, $tenantDocumentType, $booking['tenant_id']);
        } else {
            $profileStmt = $conn->prepare('INSERT INTO user_profiles (user_id, name, phone, bio, identity_number, document_type) VALUES (?, ?, ?, ?, ?, ?)');
            $profileStmt->bind_param('isssss', $booking['tenant_id'], $tenantName, $tenantPhone, $tenantBio, $tenantIdentityNumber, $tenantDocumentType);
        }
        $profileStmt->execute();
        $profileStmt->close();

        $bookingUpdate = $conn->prepare('UPDATE bookings SET tenant_notes = ? WHERE id = ?');
        $bookingUpdate->bind_param('si', $tenantNotes, $bookingId);
        $bookingUpdate->execute();
        $bookingUpdate->close();

        createNotification($conn, (int) $booking['tenant_id'], 'tenant_profile', "Your tenancy details for '{$targetName}' were updated by the landlord.", (string) $bookingId);
        $conn->commit();
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&success=' . urlencode('Tenant details updated.'));
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('Tenant update failed: ' . $e->getMessage());
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode('Failed to update tenant details.'));
        exit;
    }
}

if ($action === 'terminate_contract') {
    $reason = trim((string) ($_POST['termination_reason'] ?? ''));
    if ($reason === '') {
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode('Termination reason is required.'));
        exit;
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("
            UPDATE bookings
            SET contract_status = 'terminated',
                contract_termination_reason = ?,
                contract_terminated_at = NOW(),
                status = 'cancelled'
            WHERE id = ?
        ");
        $stmt->bind_param('si', $reason, $bookingId);
        $stmt->execute();
        $stmt->close();

        if (!empty($booking['room_id'])) {
            syncRoomAvailability($conn, (int) $booking['room_id']);
        }
        syncHouseAvailability($conn, (int) $booking['house_id']);
        $message = "Your lease for '{$targetName}' was terminated by the landlord. Reason: {$reason}";
        createNotification($conn, (int) $booking['tenant_id'], 'contract_terminated', $message, (string) $bookingId);
        $conn->commit();

        if (!empty($booking['tenant_phone'])) {
            sendSMS($booking['tenant_phone'], "JoyNest: Your lease for '{$targetName}' has been terminated. Reason: {$reason}");
        }

        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&success=' . urlencode('Contract terminated and the listing availability was updated.'));
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('Contract termination failed: ' . $e->getMessage());
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode('Failed to terminate contract.'));
        exit;
    }
}

if ($action === 'respond_request') {
    $requestId = isset($_POST['request_id']) ? (int) $_POST['request_id'] : 0;
    $status = trim((string) ($_POST['request_status'] ?? ''));
    $response = trim((string) ($_POST['landlord_response'] ?? ''));
    if ($requestId <= 0 || $response === '' || !in_array($status, ['under_review', 'in_progress', 'resolved', 'closed', 'rejected'], true)) {
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode('Please provide a valid request response.'));
        exit;
    }

    $requestLookup = $conn->prepare("
        SELECT subject, request_type
        FROM tenant_service_requests
        WHERE id = ? AND booking_id = ? AND landlord_id = ?
        LIMIT 1
    ");
    $requestLookup->bind_param('iii', $requestId, $bookingId, $landlordId);
    $requestLookup->execute();
    $requestRow = $requestLookup->get_result()->fetch_assoc();
    $requestLookup->close();

    $stmt = $conn->prepare("
        UPDATE tenant_service_requests
        SET landlord_response = ?, status = ?, resolved_at = CASE WHEN ? IN ('resolved', 'closed') THEN NOW() ELSE resolved_at END
        WHERE id = ? AND booking_id = ? AND landlord_id = ?
    ");
    $stmt->bind_param('sssiii', $response, $status, $status, $requestId, $bookingId, $landlordId);
    $stmt->execute();
    $updated = $stmt->affected_rows > 0;
    $stmt->close();

    if ($updated) {
        $subject = trim((string) ($requestRow['subject'] ?? 'Tenant request'));
        $requestType = trim((string) ($requestRow['request_type'] ?? 'request'));
        $tenantNotice = "Your {$requestType} maintenance request '{$subject}' for '{$targetName}' is now marked as " . maintenanceStatusLabel($status) . '.';
        createNotification($conn, (int) $booking['tenant_id'], 'service_request', $tenantNotice, (string) $requestId);
        header('Location: manage_tenants.php?booking_id=' . $bookingId . '&success=' . urlencode('Maintenance request updated.'));
        exit;
    }

    header('Location: manage_tenants.php?booking_id=' . $bookingId . '&error=' . urlencode('Unable to update that request.'));
    exit;
}

header('Location: landlord_bookings.php');
