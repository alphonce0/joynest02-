<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
$myId = (int) $user['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $houseId = (int) ($_GET['house_id'] ?? 0);
    $partnerId = (int) ($_GET['user_id'] ?? 0);

    if ($houseId <= 0 || $partnerId <= 0 || $partnerId === $myId) {
        apiError('Invalid conversation.', 422);
    }

    $metaStmt = $conn->prepare('SELECT u.name AS partner_name, h.title AS house_title FROM users u, houses h WHERE u.id = ? AND h.id = ?');
    if (!$metaStmt) {
        apiError('Unable to load conversation.', 500);
    }
    $metaStmt->bind_param('ii', $partnerId, $houseId);
    $metaStmt->execute();
    $meta = $metaStmt->get_result()->fetch_assoc();
    $metaStmt->close();

    if (!$meta) {
        apiError('Invalid conversation.', 404);
    }

    $markStmt = $conn->prepare('UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND house_id = ?');
    if ($markStmt) {
        $markStmt->bind_param('iii', $myId, $partnerId, $houseId);
        $markStmt->execute();
        $markStmt->close();
    }

    $stmt = $conn->prepare('
        SELECT m.id, m.sender_id, m.receiver_id, m.message, m.sent_at, m.is_read, u.name AS sender_name
        FROM messages m
        JOIN users u ON u.id = m.sender_id
        WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
          AND m.house_id = ?
        ORDER BY m.sent_at ASC
    ');
    if (!$stmt) {
        apiError('Unable to load messages.', 500);
    }
    $stmt->bind_param('iiiii', $myId, $partnerId, $partnerId, $myId, $houseId);
    $stmt->execute();
    $result = $stmt->get_result();

    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['sender_id'] = (int) $row['sender_id'];
        $row['receiver_id'] = (int) $row['receiver_id'];
        $row['is_read'] = (int) $row['is_read'] === 1;
        $messages[] = $row;
    }
    $stmt->close();

    apiJson([
        'success' => true,
        'conversation' => [
            'house_id' => $houseId,
            'partner_id' => $partnerId,
            'partner_name' => $meta['partner_name'],
            'house_title' => $meta['house_title'],
        ],
        'messages' => $messages,
    ]);
}

apiMethod('POST');

$data = apiReadJsonBody();
$houseId = (int) ($data['house_id'] ?? 0);
$partnerId = (int) ($data['user_id'] ?? 0);
$message = trim((string) ($data['message'] ?? ''));

if ($houseId <= 0 || $partnerId <= 0 || $partnerId === $myId || $message === '') {
    apiError('House, user, and message are required.', 422);
}

$stmt = $conn->prepare('INSERT INTO messages (sender_id, receiver_id, house_id, message) VALUES (?, ?, ?, ?)');
if (!$stmt) {
    apiError('Unable to send message.', 500);
}
$stmt->bind_param('iiis', $myId, $partnerId, $houseId, $message);
$stmt->execute();
$messageId = (int) $stmt->insert_id;
$stmt->close();

$senderName = $user['name'] ?? 'User';
createNotification($conn, $partnerId, 'message', 'New JoyNest message from ' . $senderName, (string) $messageId);

apiJson([
    'success' => true,
    'message' => 'Message sent successfully.',
    'message_id' => $messageId,
], 201);
