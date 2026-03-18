<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$configuredSecret = trim((string) joynestEnv('JOYNEST_PAYMENT_CALLBACK_SECRET', ''));
$providedSecret = trim((string) ($_SERVER['HTTP_X_JOYNEST_WEBHOOK_SECRET'] ?? ''));
if ($configuredSecret !== '' && !hash_equals($configuredSecret, $providedSecret)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized callback request.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid callback payload.']);
    exit;
}

$reference = trim((string) ($payload['provider_reference'] ?? $payload['transaction_reference'] ?? ''));
$gatewayStatus = strtolower(trim((string) ($payload['gateway_status'] ?? 'success')));
$paymentStatus = strtolower(trim((string) ($payload['payment_status'] ?? 'paid')));

if ($reference === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing provider reference.']);
    exit;
}

if (!in_array($gatewayStatus, ['initiated', 'pending', 'success', 'failed', 'cancelled'], true)) {
    $gatewayStatus = 'success';
}

if (!in_array($paymentStatus, ['paid', 'partial', 'unpaid', 'overdue'], true)) {
    $paymentStatus = 'paid';
}

$stmt = $conn->prepare("
    UPDATE rent_payments
    SET gateway_status = ?, payment_status = ?, paid_on = COALESCE(paid_on, CURDATE()), raw_response = ?
    WHERE provider_reference = ? OR transaction_reference = ?
    ORDER BY id DESC
    LIMIT 1
");
$raw = json_encode($payload);
$stmt->bind_param('sssss', $gatewayStatus, $paymentStatus, $raw, $reference, $reference);
$stmt->execute();
$updated = $stmt->affected_rows > 0;
$stmt->close();

if (!$updated) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Payment transaction not found.']);
    exit;
}

echo json_encode([
    'status' => 'ok',
    'message' => 'Callback accepted.',
    'provider_reference' => $reference,
    'gateway_status' => $gatewayStatus,
    'payment_status' => $paymentStatus,
]);
