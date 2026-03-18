<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
if (($user['user_type'] ?? '') !== 'admin') {
    apiError('Only admins can use this endpoint.', 403);
}

apiMethod('GET');

$pendingLandlords = (int) (($conn->query("SELECT COUNT(*) AS total FROM landlord_verifications WHERE status = 'pending'")->fetch_assoc()['total'] ?? 0));
$totalUsers = (int) $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
$totalHouses = (int) $conn->query("SELECT COUNT(*) FROM houses")->fetch_row()[0];
$totalBookings = (int) $conn->query("SELECT COUNT(*) FROM bookings")->fetch_row()[0];
$pendingBookings = (int) $conn->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetch_row()[0];
$supportInbox = (int) $conn->query("SELECT COUNT(*) FROM support_messages")->fetch_row()[0];

$recentUsers = [];
$recentUsersResult = $conn->query("SELECT id, name, email, user_type, created_at FROM users ORDER BY created_at DESC LIMIT 5");
while ($recentUsersResult && $row = $recentUsersResult->fetch_assoc()) {
    $row['id'] = (int) $row['id'];
    $recentUsers[] = $row;
}

$recentHouses = [];
$recentHousesResult = $conn->query("
    SELECT h.id, h.title, h.location, h.created_at, u.name AS owner_name, hs.status_name
    FROM houses h
    JOIN users u ON h.owner_id = u.id
    JOIN house_statuses hs ON hs.id = h.status_id
    ORDER BY h.created_at DESC
    LIMIT 5
");
while ($recentHousesResult && $row = $recentHousesResult->fetch_assoc()) {
    $row['id'] = (int) $row['id'];
    $recentHouses[] = $row;
}

$recentBookings = [];
$recentBookingsResult = $conn->query("
    SELECT b.id, b.status, b.start_date, b.end_date, b.created_at,
           COALESCE(u.name, 'Unknown tenant') AS tenant_name,
           h.title AS house_title,
           h.location AS house_location
    FROM bookings b
    LEFT JOIN users u ON b.tenant_id = u.id
    JOIN houses h ON b.house_id = h.id
    ORDER BY b.created_at DESC
    LIMIT 8
");
while ($recentBookingsResult && $row = $recentBookingsResult->fetch_assoc()) {
    $row['id'] = (int) $row['id'];
    $recentBookings[] = $row;
}

apiJson([
    'success' => true,
    'overview' => [
        'pending_landlords' => $pendingLandlords,
        'total_users' => $totalUsers,
        'total_houses' => $totalHouses,
        'total_bookings' => $totalBookings,
        'pending_bookings' => $pendingBookings,
        'support_inbox' => $supportInbox,
        'recent_users' => $recentUsers,
        'recent_houses' => $recentHouses,
        'recent_bookings' => $recentBookings,
    ],
]);
