<?php

require_once __DIR__ . '/bootstrap.php';

apiMethod('GET');

$houseId = (int) ($_GET['id'] ?? 0);
if ($houseId <= 0) {
    apiError('Invalid house ID.', 422);
}

$stmt = $conn->prepare("
    SELECT
        h.id,
        h.title,
        h.location,
        h.owner_id,
        h.rental_type,
        hs.status_name,
        COALESCE(hd.price, 0) AS price,
        COALESCE(hd.description, '') AS description,
        hd.duration_type,
        u.name AS owner_name,
        u.phone AS owner_phone
    FROM houses h
    JOIN house_statuses hs ON hs.id = h.status_id
    LEFT JOIN house_details hd ON hd.house_id = h.id
    JOIN users u ON u.id = h.owner_id
    WHERE h.id = ?
    LIMIT 1
");
if (!$stmt) {
    apiError('Unable to load house details.', 500);
}
$stmt->bind_param('i', $houseId);
$stmt->execute();
$house = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$house) {
    apiError('House not found.', 404);
}

$imageStmt = $conn->prepare('SELECT image_url FROM house_images WHERE house_id = ? ORDER BY id ASC');
$imageStmt->bind_param('i', $houseId);
$imageStmt->execute();
$imageResult = $imageStmt->get_result();
$images = [];
while ($row = $imageResult->fetch_assoc()) {
    $images[] = $row['image_url'];
}
$imageStmt->close();

$rooms = [];
if (($house['rental_type'] ?? 'full') === 'room') {
    $roomStmt = $conn->prepare("
        SELECT r.id, r.house_id, r.room_name, r.price, hs.status_name
        FROM rooms r
        JOIN house_statuses hs ON hs.id = r.status_id
        WHERE r.house_id = ?
        ORDER BY r.id ASC
    ");
    $roomStmt->bind_param('i', $houseId);
    $roomStmt->execute();
    $roomResult = $roomStmt->get_result();
    while ($room = $roomResult->fetch_assoc()) {
        $room['id'] = (int) $room['id'];
        $room['house_id'] = (int) $room['house_id'];
        $room['price'] = (float) $room['price'];
        $rooms[] = $room;
    }
    $roomStmt->close();
}

$house['id'] = (int) $house['id'];
$house['owner_id'] = (int) $house['owner_id'];
$house['price'] = (float) $house['price'];

apiJson([
    'success' => true,
    'house' => $house,
    'images' => $images,
    'rooms' => $rooms,
]);
