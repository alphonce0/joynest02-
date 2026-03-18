<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);

apiMethod('GET');

$stmt = $conn->prepare('SELECT id, type, reference_id, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100');
if (!$stmt) {
    apiError('Unable to load notifications.', 500);
}
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$result = $stmt->get_result();

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $row['id'] = (int) $row['id'];
    $row['is_read'] = (int) $row['is_read'] === 1;
    $notifications[] = $row;
}
$stmt->close();

apiJson([
    'success' => true,
    'notifications' => $notifications,
]);
