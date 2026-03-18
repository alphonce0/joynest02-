<?php

require_once __DIR__ . '/bootstrap.php';

apiMethod('POST');

$data = apiReadJsonBody();
$email = trim((string) ($data['email'] ?? ''));
$password = (string) ($data['password'] ?? '');
$deviceName = trim((string) ($data['device_name'] ?? 'JoyNest Mobile'));

if ($email === '' || $password === '') {
    apiError('Email and password are required.');
}

$stmt = $conn->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
if (!$stmt) {
    apiError('Unable to process login.', 500);
}
$stmt->bind_param('s', $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || !password_verify($password, (string) ($user['password'] ?? ''))) {
    apiError('Invalid email or password.', 401);
}

ensureUserTrialStatus($conn, (int) $user['id']);

$refresh = $conn->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$refresh->bind_param('i', $user['id']);
$refresh->execute();
$freshUser = $refresh->get_result()->fetch_assoc() ?: $user;
$refresh->close();

$token = apiCreateToken($conn, (int) $freshUser['id'], $deviceName, null);

apiJson([
    'success' => true,
    'message' => 'Login successful.',
    'token' => $token,
    'user' => apiSanitizeUser($freshUser),
]);
