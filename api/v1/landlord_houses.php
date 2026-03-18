<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
if (($user['user_type'] ?? '') !== 'landlord') {
    apiError('Only landlords can use this endpoint.', 403);
}

apiMethod('GET');

$stmt = $conn->prepare("
    SELECT
        h.id,
        h.title,
        h.location,
        h.created_at,
        h.updated_at,
        h.rental_type,
        hs.status_name,
        COALESCE(hd.price, 0) AS price,
        hd.duration_type,
        (
            SELECT image_url
            FROM house_images hi
            WHERE hi.house_id = h.id
            LIMIT 1
        ) AS image_url,
        (
            SELECT COUNT(*)
            FROM bookings b
            WHERE b.house_id = h.id
        ) AS total_bookings,
        (
            SELECT COUNT(*)
            FROM bookings b
            WHERE b.house_id = h.id AND b.status = 'pending'
        ) AS pending_bookings,
        (
            SELECT COUNT(DISTINCT b.tenant_id)
            FROM bookings b
            WHERE b.house_id = h.id AND b.tenant_id IS NOT NULL
        ) AS total_tenants,
        (
            SELECT COUNT(*)
            FROM rooms r
            WHERE r.house_id = h.id
        ) AS room_count,
        (
            SELECT COUNT(*)
            FROM rooms r
            JOIN house_statuses rhs ON rhs.id = r.status_id
            WHERE r.house_id = h.id AND LOWER(rhs.status_name) = 'available'
        ) AS available_room_count
    FROM houses h
    JOIN house_statuses hs ON hs.id = h.status_id
    LEFT JOIN house_details hd ON hd.house_id = h.id
    WHERE h.owner_id = ?
    ORDER BY h.created_at DESC
");
if (!$stmt) {
    apiError('Unable to load landlord houses.', 500);
}
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$result = $stmt->get_result();

$houses = [];
while ($row = $result->fetch_assoc()) {
    $row['id'] = (int) $row['id'];
    $row['price'] = (float) $row['price'];
    $row['total_bookings'] = (int) $row['total_bookings'];
    $row['pending_bookings'] = (int) $row['pending_bookings'];
    $row['total_tenants'] = (int) $row['total_tenants'];
    $row['room_count'] = (int) $row['room_count'];
    $row['available_room_count'] = (int) $row['available_room_count'];
    $houses[] = $row;
}
$stmt->close();

apiJson([
    'success' => true,
    'houses' => $houses,
]);
