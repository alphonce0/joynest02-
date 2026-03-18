<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
if (($user['user_type'] ?? '') !== 'landlord') {
    apiError('Only landlords can use this endpoint.', 403);
}

apiMethod('GET');

sendContractEndingAlerts($conn, (int) $user['id'], null);

$houseFilter = (int) ($_GET['house_id'] ?? 0);
$sql = "
    SELECT
        b.id AS booking_id,
        b.house_id,
        b.room_id,
        b.tenant_id,
        b.start_date,
        b.end_date,
        b.status AS booking_status,
        b.contract_file,
        b.contract_signed,
        b.contract_status,
        b.contract_termination_reason,
        b.contract_terminated_at,
        b.tenant_notes,
        b.created_at,
        u.name AS tenant_name,
        u.email AS tenant_email,
        u.phone AS tenant_phone,
        h.title AS house_title,
        h.location AS house_location,
        r.room_name,
        COALESCE(d.price, 0) AS house_price,
        (
            SELECT image_url
            FROM house_images hi
            WHERE hi.house_id = h.id
            LIMIT 1
        ) AS image_url
    FROM bookings b
    JOIN houses h ON b.house_id = h.id
    JOIN house_details d ON h.id = d.house_id
    JOIN users u ON b.tenant_id = u.id
    LEFT JOIN rooms r ON r.id = b.room_id
    WHERE h.owner_id = ?
";

$types = 'i';
$params = [(int) $user['id']];

if ($houseFilter > 0) {
    $sql .= ' AND h.id = ?';
    $types .= 'i';
    $params[] = $houseFilter;
}

$sql .= ' ORDER BY b.created_at DESC';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    apiError('Unable to load landlord bookings.', 500);
}
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$bookings = [];
while ($row = $result->fetch_assoc()) {
    $requestStmt = $conn->prepare("
        SELECT id, request_type, subject, message, status, landlord_response, created_at, updated_at
        FROM tenant_service_requests
        WHERE booking_id = ? AND landlord_id = ?
        ORDER BY created_at DESC
    ");
    $requests = [];
    if ($requestStmt) {
        $requestStmt->bind_param('ii', $row['booking_id'], $user['id']);
        $requestStmt->execute();
        $requestResult = $requestStmt->get_result();
        while ($requestRow = $requestResult->fetch_assoc()) {
            $requestRow['id'] = (int) $requestRow['id'];
            $requests[] = $requestRow;
        }
        $requestStmt->close();
    }
    $row['booking_id'] = (int) $row['booking_id'];
    $row['house_id'] = (int) $row['house_id'];
    $row['room_id'] = $row['room_id'] !== null ? (int) $row['room_id'] : null;
    $row['tenant_id'] = (int) $row['tenant_id'];
    $row['house_price'] = (float) $row['house_price'];
    $row['contract_signed'] = (int) $row['contract_signed'] === 1;
    $row['service_requests'] = $requests;
    $bookings[] = $row;
}
$stmt->close();

apiJson([
    'success' => true,
    'bookings' => $bookings,
]);
