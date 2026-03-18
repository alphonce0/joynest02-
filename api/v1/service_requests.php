<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);

if (($user['user_type'] ?? '') === 'tenant') {
    apiMethod('POST');

    $data = apiReadJsonBody();
    $tenantId = (int) $user['id'];
    $bookingId = (int) ($data['booking_id'] ?? 0);
    $requestType = trim((string) ($data['request_type'] ?? 'service'));
    $subject = trim((string) ($data['subject'] ?? ''));
    $message = trim((string) ($data['message'] ?? ''));

    if ($bookingId <= 0 || $subject === '' || $message === '' || !in_array($requestType, ['service', 'problem', 'other'], true)) {
        apiError('Please complete all request fields.', 422);
    }

    $stmt = $conn->prepare("
        SELECT b.id, b.house_id, b.contract_signed, b.contract_status, h.owner_id, h.title AS house_title, r.room_name
        FROM bookings b
        JOIN houses h ON h.id = b.house_id
        LEFT JOIN rooms r ON r.id = b.room_id
        WHERE b.id = ? AND b.tenant_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('ii', $bookingId, $tenantId);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$booking || !$booking['contract_signed'] || $booking['contract_status'] !== 'active' || !isTenantManagementEnabled($conn, (int) $booking['owner_id'])) {
        apiError('This landlord has not enabled tenant service requests for the selected contract.', 403);
    }

    $insert = $conn->prepare("
        INSERT INTO tenant_service_requests (booking_id, landlord_id, tenant_id, request_type, subject, message)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $insert->bind_param('iiisss', $bookingId, $booking['owner_id'], $tenantId, $requestType, $subject, $message);
    $ok = $insert->execute();
    $requestId = (int) $insert->insert_id;
    $insert->close();

    if (!$ok) {
        apiError('Failed to send your request.', 500);
    }

    $targetName = activeContractTargetLabel($booking);
    createNotification($conn, (int) $booking['owner_id'], 'service_request', "A tenant sent a {$requestType} request for '{$targetName}'.", (string) $requestId);

    apiJson([
        'success' => true,
        'message' => 'Your request was sent to the landlord.',
        'request_id' => $requestId,
    ], 201);
}

if (($user['user_type'] ?? '') === 'landlord') {
    apiMethod('POST');

    $data = apiReadJsonBody();
    $bookingId = (int) ($data['booking_id'] ?? 0);
    $requestId = (int) ($data['request_id'] ?? 0);
    $status = trim((string) ($data['request_status'] ?? ''));
    $response = trim((string) ($data['landlord_response'] ?? ''));
    $landlordId = (int) $user['id'];

    if ($bookingId <= 0 || $requestId <= 0 || $response === '' || !in_array($status, ['in_progress', 'resolved', 'closed'], true)) {
        apiError('Please provide a valid request response.', 422);
    }

    $bookingStmt = $conn->prepare("
        SELECT b.id, b.tenant_id, b.house_id, b.room_id, h.owner_id, h.title AS house_title, r.room_name
        FROM bookings b
        JOIN houses h ON h.id = b.house_id
        LEFT JOIN rooms r ON r.id = b.room_id
        WHERE b.id = ? AND h.owner_id = ?
        LIMIT 1
    ");
    $bookingStmt->bind_param('ii', $bookingId, $landlordId);
    $bookingStmt->execute();
    $booking = $bookingStmt->get_result()->fetch_assoc();
    $bookingStmt->close();

    if (!$booking || !isTenantManagementEnabled($conn, $landlordId)) {
        apiError('Tenant management is not available for this booking.', 403);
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
        SET landlord_response = ?, status = ?
        WHERE id = ? AND booking_id = ? AND landlord_id = ?
    ");
    $stmt->bind_param('ssiii', $response, $status, $requestId, $bookingId, $landlordId);
    $stmt->execute();
    $updated = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$updated) {
        apiError('Unable to update that request.', 500);
    }

    $subject = trim((string) ($requestRow['subject'] ?? 'Tenant request'));
    $requestType = trim((string) ($requestRow['request_type'] ?? 'request'));
    $targetName = activeContractTargetLabel($booking);
    $tenantNotice = "Your {$requestType} request '{$subject}' for '{$targetName}' is now marked as " . str_replace('_', ' ', $status) . '.';
    createNotification($conn, (int) $booking['tenant_id'], 'service_request', $tenantNotice, (string) $requestId);

    apiJson([
        'success' => true,
        'message' => 'Tenant request updated.',
    ]);
}

apiError('Unsupported role for this endpoint.', 403);
