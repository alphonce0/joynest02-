<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
header('Content-Type: application/json');

$allowed_status = ['available', 'booked', 'pending', 'all'];

$status = isset($_GET['status']) ? strtolower(trim($_GET['status'])) : 'all';
if (!in_array($status, $allowed_status, true)) {
    $status = 'all';
}

// Optional latitude, longitude and radius for nearby filtering
$lat = isset($_GET['lat']) ? (float) $_GET['lat'] : null;
$lng = isset($_GET['lng']) ? (float) $_GET['lng'] : null;
$radius = isset($_GET['radius']) ? (float) $_GET['radius'] : 10.0;

if ($lat !== null && ($lat < -90 || $lat > 90)) {
    $lat = null;
}
if ($lng !== null && ($lng < -180 || $lng > 180)) {
    $lng = null;
}
$radius = max(1.0, min($radius, 100.0));

try {
    if ($lat !== null && $lng !== null) {
        // Nearby filtering with Haversine formula and optional status filtering
        $statusCondition = $status === 'all' ? '' : 'AND LOWER(s.status_name) = ?';

        $sql = "
            SELECT
                h.id, h.title, hd.price,
                LOWER(s.status_name) AS status_name,
                hl.latitude, hl.longitude,
                (6371 * acos(
                    cos(radians(?)) * cos(radians(hl.latitude)) *
                    cos(radians(hl.longitude) - radians(?)) +
                    sin(radians(?)) * sin(radians(hl.latitude))
                )) AS distance
            FROM houses h
            INNER JOIN house_statuses s ON h.status_id = s.id
            INNER JOIN house_locations hl ON hl.house_id = h.id
            LEFT JOIN house_details hd ON hd.house_id = h.id
            WHERE hl.latitude IS NOT NULL 
              AND hl.longitude IS NOT NULL
              $statusCondition
            HAVING distance <= ?
            ORDER BY distance ASC
        ";

        $stmt = $conn->prepare($sql);

        if ($status === 'all') {
            // param order: lat, lng, lat, radius (4 doubles)
            $stmt->bind_param("dddd", $lat, $lng, $lat, $radius);
        } else {
            // param order: lat, lng, lat, status, radius
            // types: d double, s string, d double
            $stmt->bind_param("dddsd", $lat, $lng, $lat, $status, $radius);
        }

    } else {
        // No location filtering, only by status (or all)
        if ($status === 'all') {
            $sql = "
                SELECT h.id, h.title, hd.price, 
                       LOWER(s.status_name) AS status_name, 
                       hl.latitude, hl.longitude
                FROM houses h
                INNER JOIN house_statuses s ON h.status_id = s.id
                INNER JOIN house_locations hl ON hl.house_id = h.id
                LEFT JOIN house_details hd ON hd.house_id = h.id
                WHERE hl.latitude IS NOT NULL AND hl.longitude IS NOT NULL
            ";
            $stmt = $conn->prepare($sql);
        } else {
            $sql = "
                SELECT h.id, h.title, hd.price, 
                       LOWER(s.status_name) AS status_name, 
                       hl.latitude, hl.longitude
                FROM houses h
                INNER JOIN house_statuses s ON h.status_id = s.id
                INNER JOIN house_locations hl ON hl.house_id = h.id
                LEFT JOIN house_details hd ON hd.house_id = h.id
                WHERE LOWER(s.status_name) = ? 
                  AND hl.latitude IS NOT NULL 
                  AND hl.longitude IS NOT NULL
            ";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('s', $status);
        }
    }

    if (!$stmt->execute()) {
        throw new Exception("Database query failed: " . $stmt->error);
    }

    $result = $stmt->get_result();

    $houses = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['latitude'] === null || $row['longitude'] === null) {
            continue;
        }

        $houses[] = [
            'id'          => (int)$row['id'],
            'title'       => $row['title'],
            'price'       => $row['price'] !== null ? (float)$row['price'] : null,
            'status_name' => $row['status_name'],
            'latitude'    => (float)$row['latitude'],
            'longitude'   => (float)$row['longitude'],
            'distance'    => isset($row['distance']) ? round(floatval($row['distance']), 2) : null,
        ];
    }

    echo json_encode([
        'status'     => 'success',
        'data'       => $houses,
        'fetched_at' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

