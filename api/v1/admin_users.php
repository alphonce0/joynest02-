<?php

require_once __DIR__ . '/bootstrap.php';

$user = apiRequireAuth($conn);
if (($user['user_type'] ?? '') !== 'admin') {
    apiError('Only admins can use this endpoint.', 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $summaryResult = $conn->query("SELECT user_type, COUNT(*) AS total FROM users GROUP BY user_type");
    $totals = ['tenant' => 0, 'landlord' => 0, 'admin' => 0];
    while ($summaryResult && $row = $summaryResult->fetch_assoc()) {
        $type = strtolower((string) $row['user_type']);
        if (isset($totals[$type])) {
            $totals[$type] = (int) $row['total'];
        }
    }

    $users = [];
    $result = $conn->query('SELECT id, name, email, phone, user_type, created_at FROM users ORDER BY id DESC');
    while ($result && $row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $users[] = $row;
    }

    apiJson([
        'success' => true,
        'totals' => $totals,
        'users' => $users,
    ]);
}

apiMethod('POST');

$data = apiReadJsonBody();
$action = trim((string) ($data['action'] ?? ''));
$targetUserId = (int) ($data['user_id'] ?? 0);

if ($targetUserId <= 0) {
    apiError('A valid user is required.', 422);
}

if ($action === 'promote') {
    $role = trim((string) ($data['role'] ?? ''));
    if (!in_array($role, ['tenant', 'landlord', 'admin'], true)) {
        apiError('Please choose a valid role.', 422);
    }

    $stmt = $conn->prepare('UPDATE users SET user_type = ? WHERE id = ?');
    $stmt->bind_param('si', $role, $targetUserId);
    $stmt->execute();
    $updated = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$updated) {
        apiError('Unable to update that user role.', 500);
    }

    createNotification($conn, $targetUserId, 'admin_notice', "Your JoyNest account role was updated to {$role}.", (string) $targetUserId);

    apiJson([
        'success' => true,
        'message' => 'User role updated successfully.',
    ]);
}

if ($action === 'delete') {
    if ($targetUserId === (int) $user['id']) {
        apiError('You cannot delete your current admin account.', 422);
    }

    $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
    $stmt->bind_param('i', $targetUserId);
    $stmt->execute();
    $deleted = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$deleted) {
        apiError('Unable to delete that user.', 500);
    }

    apiJson([
        'success' => true,
        'message' => 'User deleted successfully.',
    ]);
}

apiError('Unsupported admin user action.', 422);
