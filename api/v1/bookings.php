<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);

if (($user['user_type'] ?? '') !== 'tenant') {
    apiError('Only tenants can use this endpoint.', 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    sendContractEndingAlerts($conn, null, (int) $user['id']);

    $stmt = $conn->prepare("
        SELECT
            b.id,
            b.house_id,
            b.room_id,
            b.status,
            b.start_date,
            b.end_date,
            b.created_at,
            b.contract_file,
            b.contract_signed,
            b.contract_status,
            b.contract_termination_reason,
            b.tenant_notes,
            h.title,
            h.location,
            h.owner_id,
            COALESCE(hd.price, 0) AS price,
            r.room_name,
            (
                SELECT image_url
                FROM house_images hi
                WHERE hi.house_id = h.id
                LIMIT 1
            ) AS image_url
        FROM bookings b
        JOIN houses h ON h.id = b.house_id
        LEFT JOIN rooms r ON r.id = b.room_id
        LEFT JOIN house_details hd ON hd.house_id = h.id
        WHERE b.tenant_id = ?
        ORDER BY b.created_at DESC
    ");
    if (!$stmt) {
        apiError('Unable to load bookings.', 500);
    }
    $stmt->bind_param('i', $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();

    $bookings = [];
    while ($row = $result->fetch_assoc()) {
        $bookingId = (int) $row['id'];
        $requestStmt = $conn->prepare("
            SELECT id, request_type, subject, status, landlord_response, created_at, updated_at
            FROM tenant_service_requests
            WHERE booking_id = ?
            ORDER BY created_at DESC
        ");
        $requests = [];
        if ($requestStmt) {
            $requestStmt->bind_param('i', $bookingId);
            $requestStmt->execute();
            $requestResult = $requestStmt->get_result();
            while ($requestRow = $requestResult->fetch_assoc()) {
                $requestRow['id'] = (int) $requestRow['id'];
                $requests[] = $requestRow;
            }
            $requestStmt->close();
        }

        $row['id'] = $bookingId;
        $row['house_id'] = (int) $row['house_id'];
        $row['room_id'] = $row['room_id'] !== null ? (int) $row['room_id'] : null;
        $row['owner_id'] = (int) $row['owner_id'];
        $row['price'] = (float) $row['price'];
        $row['contract_signed'] = (int) $row['contract_signed'] === 1;
        $row['service_requests'] = $requests;
        $bookings[] = $row;
    }
    $stmt->close();

    apiJson([
        'success' => true,
        'bookings' => $bookings,
    ]);
}

apiMethod('POST');

$data = apiReadJsonBody();
$tenantId = (int) $user['id'];
$houseId = (int) ($data['house_id'] ?? 0);
$roomId = (int) ($data['room_id'] ?? 0);

if ($roomId > 0) {
    $stmt = $conn->prepare("
        SELECT r.id, r.room_name, r.house_id, h.title AS house_title, h.owner_id, hs.status_name
        FROM rooms r
        JOIN houses h ON h.id = r.house_id
        JOIN house_statuses hs ON hs.id = r.status_id
        WHERE r.id = ?
        LIMIT 1
    ");
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        apiError('Room not found.', 404);
    }
    if (strtolower((string) ($room['status_name'] ?? '')) !== 'available') {
        apiError('That room is not available.', 409);
    }
    if ((int) $room['owner_id'] === $tenantId) {
        apiError('You cannot book your own room.', 422);
    }

    $dupStmt = $conn->prepare("SELECT id FROM bookings WHERE tenant_id = ? AND room_id = ? AND status IN ('pending', 'approved') LIMIT 1");
    $dupStmt->bind_param('ii', $tenantId, $roomId);
    $dupStmt->execute();
    $duplicate = $dupStmt->get_result()->fetch_assoc();
    $dupStmt->close();

    if ($duplicate) {
        apiError('You already have an active request for this room.', 409);
    }

    $insertStmt = $conn->prepare("INSERT INTO bookings (tenant_id, user_id, house_id, room_id, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())");
    $insertStmt->bind_param('iiii', $tenantId, $tenantId, $room['house_id'], $roomId);
    if (!$insertStmt->execute()) {
        $insertStmt->close();
        apiError('Room booking failed.', 500);
    }
    $bookingId = (int) $insertStmt->insert_id;
    $insertStmt->close();

    createNotification($conn, (int) $room['owner_id'], 'booking_request', "New room booking request for '{$room['room_name']}' in '{$room['house_title']}'.", (string) $bookingId);
    createNotification($conn, $tenantId, 'booking_pending', "Your request for room '{$room['room_name']}' is now pending landlord review.", (string) $bookingId);

    apiJson([
        'success' => true,
        'message' => 'Room booking request sent successfully.',
        'booking_id' => $bookingId,
    ], 201);
}

if ($houseId <= 0) {
    apiError('House or room is required.');
}

$stmt = $conn->prepare("
    SELECT h.id, h.title, h.owner_id, h.rental_type, hs.status_name
    FROM houses h
    JOIN house_statuses hs ON hs.id = h.status_id
    WHERE h.id = ?
    LIMIT 1
");
$stmt->bind_param('i', $houseId);
$stmt->execute();
$house = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$house) {
    apiError('House not found.', 404);
}
if (($house['rental_type'] ?? 'full') !== 'full') {
    apiError('This listing must be booked by selecting an available room.', 422);
}
if (strtolower((string) ($house['status_name'] ?? '')) !== 'available') {
    apiError('That house is not available.', 409);
}
if ((int) $house['owner_id'] === $tenantId) {
    apiError('You cannot book your own house.', 422);
}

$dupStmt = $conn->prepare("SELECT id FROM bookings WHERE tenant_id = ? AND house_id = ? AND room_id IS NULL AND status IN ('pending', 'approved') LIMIT 1");
$dupStmt->bind_param('ii', $tenantId, $houseId);
$dupStmt->execute();
$duplicate = $dupStmt->get_result()->fetch_assoc();
$dupStmt->close();

if ($duplicate) {
    apiError('You already have an active request for this house.', 409);
}

$insertStmt = $conn->prepare("INSERT INTO bookings (tenant_id, user_id, house_id, status, created_at) VALUES (?, ?, ?, 'pending', NOW())");
$insertStmt->bind_param('iii', $tenantId, $tenantId, $houseId);
if (!$insertStmt->execute()) {
    $insertStmt->close();
    apiError('House booking failed.', 500);
}
$bookingId = (int) $insertStmt->insert_id;
$insertStmt->close();

createNotification($conn, (int) $house['owner_id'], 'booking_request', "New house booking request for '{$house['title']}'.", (string) $bookingId);
createNotification($conn, $tenantId, 'booking_pending', "Your booking request for '{$house['title']}' is now pending landlord review.", (string) $bookingId);

apiJson([
    'success' => true,
    'message' => 'House booking request sent successfully.',
    'booking_id' => $bookingId,
], 201);
