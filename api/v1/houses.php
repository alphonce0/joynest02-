<?php

require_once __DIR__ . '/bootstrap.php';

apiMethod('GET');

$query = trim((string) ($_GET['query'] ?? ''));
$status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$rentalType = strtolower(trim((string) ($_GET['rental_type'] ?? 'all')));
$minPrice = (float) ($_GET['min_price'] ?? 0);
$maxPrice = (float) ($_GET['max_price'] ?? 0);

$sql = apiHouseCardQuery() . ' WHERE 1 = 1';
$params = [];
$types = '';

if ($query !== '') {
    $sql .= ' AND (h.title LIKE ? OR h.location LIKE ? OR hd.description LIKE ?)';
    $like = '%' . $query . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

if ($status !== '' && $status !== 'all') {
    $sql .= ' AND LOWER(hs.status_name) = ?';
    $params[] = $status;
    $types .= 's';
}

if ($rentalType !== '' && $rentalType !== 'all') {
    $sql .= ' AND LOWER(h.rental_type) = ?';
    $params[] = $rentalType;
    $types .= 's';
}

if ($minPrice > 0) {
    $sql .= ' AND COALESCE(hd.price, 0) >= ?';
    $params[] = $minPrice;
    $types .= 'd';
}

if ($maxPrice > 0) {
    $sql .= ' AND COALESCE(hd.price, 0) <= ?';
    $params[] = $maxPrice;
    $types .= 'd';
}

$sql .= ' ORDER BY h.id DESC';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    apiError('Unable to load houses.', 500);
}
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$houses = [];
while ($row = $result->fetch_assoc()) {
    $row['id'] = (int) $row['id'];
    $row['owner_id'] = (int) $row['owner_id'];
    $row['price'] = (float) $row['price'];
    $row['room_count'] = (int) $row['room_count'];
    $row['available_room_count'] = (int) $row['available_room_count'];
    $houses[] = $row;
}
$stmt->close();

apiJson([
    'success' => true,
    'houses' => $houses,
]);
