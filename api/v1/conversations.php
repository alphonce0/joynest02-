<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);

apiMethod('GET');

$userId = (int) $user['id'];
$sql = "
    SELECT
        m1.id,
        m1.house_id,
        m1.sender_id,
        m1.receiver_id,
        m1.message,
        m1.sent_at,
        u.name AS partner_name,
        h.title AS house_title,
        SUM(CASE WHEN m2.is_read = 0 AND m2.receiver_id = ? THEN 1 ELSE 0 END) AS unread_count
    FROM messages m1
    JOIN (
        SELECT MAX(id) AS last_id
        FROM messages
        WHERE sender_id = ? OR receiver_id = ?
        GROUP BY house_id, LEAST(sender_id, receiver_id), GREATEST(sender_id, receiver_id)
    ) AS latest ON m1.id = latest.last_id
    JOIN users u ON u.id = (CASE WHEN m1.sender_id = ? THEN m1.receiver_id ELSE m1.sender_id END)
    JOIN houses h ON h.id = m1.house_id
    LEFT JOIN messages m2 ON m2.house_id = m1.house_id
        AND (
            (m2.sender_id = m1.sender_id AND m2.receiver_id = m1.receiver_id)
            OR (m2.sender_id = m1.receiver_id AND m2.receiver_id = m1.sender_id)
        )
    WHERE m1.sender_id = ? OR m1.receiver_id = ?
    GROUP BY m1.id
    ORDER BY m1.sent_at DESC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    apiError('Unable to load conversations.', 500);
}
$stmt->bind_param('iiiiii', $userId, $userId, $userId, $userId, $userId, $userId);
$stmt->execute();
$result = $stmt->get_result();

$conversations = [];
while ($row = $result->fetch_assoc()) {
    $partnerId = (int) $row['sender_id'] === $userId ? (int) $row['receiver_id'] : (int) $row['sender_id'];
    $conversations[] = [
        'id' => (int) $row['id'],
        'house_id' => (int) $row['house_id'],
        'partner_id' => $partnerId,
        'partner_name' => $row['partner_name'],
        'house_title' => $row['house_title'],
        'message' => $row['message'],
        'sent_at' => $row['sent_at'],
        'unread_count' => (int) $row['unread_count'],
    ];
}
$stmt->close();

apiJson([
    'success' => true,
    'conversations' => $conversations,
]);
