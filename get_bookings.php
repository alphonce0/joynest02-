<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
header('Content-Type: application/json');

$house_id = isset($_GET['house_id']) ? intval($_GET['house_id']) : 0;
if ($house_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid house ID']);
    exit;
}

$stmt = $conn->prepare("SELECT start_date, end_date FROM bookings WHERE house_id = ? AND status = 'approved'");
$stmt->bind_param("i", $house_id);
$stmt->execute();
$result = $stmt->get_result();

$bookedEvents = [];
while ($row = $result->fetch_assoc()) {
    // FullCalendar end param is exclusive, so add 1 day to end_date
    $endDate = date('Y-m-d', strtotime($row['end_date'] . ' +1 day'));
    $bookedEvents[] = [
        'title' => 'Booked',
        'start' => $row['start_date'],
        'end' => $endDate,
        'display' => 'background',
        'color' => '#ff0000'
    ];
}

echo json_encode(['status' => 'success', 'bookings' => $bookedEvents]);

