<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
header('Content-Type: application/json');

$configuredSecret = trim((string) joynestEnv('JOYNEST_AT_WEBHOOK_SECRET', ''));
$providedSecret = trim((string) ($_SERVER['HTTP_X_JOYNEST_WEBHOOK_SECRET'] ?? ''));
if ($configuredSecret !== '' && !hash_equals($configuredSecret, $providedSecret)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized webhook request']);
    exit;
}

$from = trim($_POST['from'] ?? $_POST['phoneNumber'] ?? '');
$text = trim($_POST['text'] ?? $_POST['message'] ?? '');
$to = trim($_POST['to'] ?? '');

if ($from === '' || $text === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing inbound SMS payload']);
    exit;
}

$userStmt = $conn->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
$userStmt->bind_param('s', $from);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if ($user) {
    $subject = 'Inbound SMS from ' . $from;
    $support = $conn->prepare('INSERT INTO support_messages (user_id, subject, message, status) VALUES (?, ?, ?, "pending")');
    $support->bind_param('iss', $user['id'], $subject, $text);
    $support->execute();
    $supportId = (int) $support->insert_id;
    $support->close();

    $admins = $conn->query("SELECT id FROM users WHERE user_type = 'admin'");
    if ($admins) {
        $notify = $conn->prepare('INSERT INTO notifications (user_id, type, reference_id, message, is_read, created_at) VALUES (?, "message", ?, ?, 0, NOW())');
        while ($admin = $admins->fetch_assoc()) {
            $ref = 'sms_' . $supportId;
            $msg = "New inbound Africa's Talking SMS from {$from}: {$text}";
            $notify->bind_param('iss', $admin['id'], $ref, $msg);
            $notify->execute();
        }
        $notify->close();
    }
}

echo json_encode(['status' => 'ok']);
