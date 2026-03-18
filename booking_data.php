<?php
require 'includes/db.php';
require_once 'includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

$data = [
    'labels' => [],
    'approved' => [],
    'pending' => [],
    'rejected' => [],
    'cancelled' => [],
];

// Optional: limit to last 30 days (customize if needed)
$query = "
    SELECT 
        DATE(CONVERT_TZ(created_at, '+00:00', '+03:00')) AS date, 
        status, 
        COUNT(*) AS total
    FROM bookings
    WHERE created_at >= NOW() - INTERVAL 30 DAY
    GROUP BY DATE(CONVERT_TZ(created_at, '+00:00', '+03:00')), status
    ORDER BY DATE(CONVERT_TZ(created_at, '+00:00', '+03:00'))
";

$result = $conn->query($query);

$grouped = [];

while ($row = $result->fetch_assoc()) {
    $date = $row['date'];
    $status = strtolower($row['status']);

    if (!isset($grouped[$date])) {
        $grouped[$date] = ['approved' => 0, 'pending' => 0, 'rejected' => 0, 'cancelled' => 0];
    }

    if (in_array($status, ['approved', 'pending', 'rejected', 'cancelled'], true)) {
        $grouped[$date][$status] = (int)$row['total'];
    }
}

// Now sort by date just in case
ksort($grouped);

foreach ($grouped as $date => $counts) {
    $data['labels'][] = $date;
    $data['approved'][] = $counts['approved'];
    $data['pending'][] = $counts['pending'];
    $data['rejected'][] = $counts['rejected'];
    $data['cancelled'][] = $counts['cancelled'];
}

header('Content-Type: application/json');
echo json_encode($data);
?>


