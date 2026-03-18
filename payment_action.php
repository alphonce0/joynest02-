<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/notification_helper.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/payment_gateway_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];
$userId = (int) $user['id'];
$userType = (string) $user['user_type'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: rent_payments.php?error=' . urlencode('Invalid payment request.'));
    exit;
}

joynestRequireCsrfOrAbort('rent_payments.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

$bookingId = isset($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0;
$amountPaid = (float) ($_POST['amount_paid'] ?? 0);
$balanceAmount = (float) ($_POST['balance_amount'] ?? 0);
$paymentMethod = trim((string) ($_POST['payment_method'] ?? 'cash'));
$paymentStatus = trim((string) ($_POST['payment_status'] ?? 'unpaid'));
$gatewayMode = trim((string) ($_POST['gateway_mode'] ?? 'manual'));
$dueDate = trim((string) ($_POST['due_date'] ?? ''));
$paidOn = trim((string) ($_POST['paid_on'] ?? ''));
$reference = trim((string) ($_POST['transaction_reference'] ?? ''));
$payerPhone = trim((string) ($_POST['payer_phone'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$autoConfirm = isset($_POST['auto_confirm_sandbox']) && $_POST['auto_confirm_sandbox'] === '1';

if (
    $bookingId <= 0
    || !array_key_exists($paymentMethod, paymentGatewayMethods())
    || !in_array($paymentStatus, ['paid', 'partial', 'unpaid', 'overdue'], true)
    || !in_array($gatewayMode, ['manual', 'sandbox'], true)
) {
    header('Location: rent_payments.php?error=' . urlencode('Invalid payment details.'));
    exit;
}

$methodConfig = paymentGatewayMethods()[$paymentMethod];
$normalizedPhone = paymentGatewayNormalizePhone($payerPhone);

if ($gatewayMode === 'sandbox' && !$methodConfig['integrated']) {
    header('Location: rent_payments.php?booking_id=' . $bookingId . '&error=' . urlencode('Sandbox integration is available only for bank transfer and mobile money methods.'));
    exit;
}

if ($gatewayMode === 'sandbox' && $methodConfig['requires_phone'] && $normalizedPhone === '') {
    header('Location: rent_payments.php?booking_id=' . $bookingId . '&error=' . urlencode('A valid payer phone number is required for mobile money sandbox integration.'));
    exit;
}

$stmt = $conn->prepare("
    SELECT b.id, b.tenant_id, h.owner_id AS landlord_id, h.title, r.room_name, COALESCE(hd.price, 0) AS expected_rent
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    LEFT JOIN house_details hd ON hd.house_id = h.id
    WHERE b.id = ?
    LIMIT 1
");
$stmt->bind_param('i', $bookingId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    header('Location: rent_payments.php?error=' . urlencode('Application not found for payment.'));
    exit;
}

$isAllowed = $userType === 'admin'
    || ($userType === 'landlord' && $userId === (int) $booking['landlord_id'])
    || ($userType === 'tenant' && $userId === (int) $booking['tenant_id']);

if (!$isAllowed) {
    header('Location: rent_payments.php?error=' . urlencode('You are not allowed to record this payment.'));
    exit;
}

$expectedRent = (float) ($booking['expected_rent'] ?? 0);
if ($amountPaid < 0) {
    header('Location: rent_payments.php?booking_id=' . $bookingId . '&error=' . urlencode('Amount paid cannot be negative.'));
    exit;
}

$balanceAmount = max(0, $expectedRent - $amountPaid);

if ($amountPaid > 0 && $expectedRent > 0) {
    if ($balanceAmount <= 0.00001) {
        $paymentStatus = 'paid';
    } elseif ($amountPaid < $expectedRent && !in_array($paymentStatus, ['overdue', 'unpaid'], true)) {
        $paymentStatus = 'partial';
    }
}

$gatewayName = null;
$gatewayStatus = 'manual';
$providerReference = null;
$checkoutRequestId = null;
$rawResponse = null;

if ($gatewayMode === 'sandbox') {
    $simulation = paymentGatewaySimulate($paymentMethod, $amountPaid, $normalizedPhone !== '' ? $normalizedPhone : null);
    $gatewayName = $simulation['gateway_name'];
    $gatewayStatus = $autoConfirm ? 'success' : 'pending';
    $providerReference = $simulation['provider_reference'];
    $checkoutRequestId = $simulation['checkout_request_id'];
    $rawResponse = $simulation['raw_response'];
    if ($reference === '') {
        $reference = $providerReference;
    }
    if ($paidOn === '' && $autoConfirm) {
        $paidOn = date('Y-m-d');
    }
}

$dueDateValue = $dueDate !== '' ? $dueDate : null;
$paidOnValue = $paidOn !== '' ? $paidOn : null;

$finalPaymentStatus = $paymentStatus;
if ($gatewayMode === 'sandbox' && !$autoConfirm) {
    $finalPaymentStatus = 'unpaid';
}

$insert = $conn->prepare("
    INSERT INTO rent_payments (
        booking_id, tenant_id, landlord_id, amount_paid, balance_amount,
        payment_method, payment_status, due_date, paid_on, transaction_reference, notes,
        gateway_name, gateway_mode, gateway_status, payer_phone, provider_reference, checkout_request_id, raw_response
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$insert->bind_param(
    'iiiddsssssssssssss',
    $bookingId,
    $booking['tenant_id'],
    $booking['landlord_id'],
    $amountPaid,
    $balanceAmount,
    $paymentMethod,
    $finalPaymentStatus,
    $dueDateValue,
    $paidOnValue,
    $reference,
    $notes,
    $gatewayName,
    $gatewayMode,
    $gatewayStatus,
    $normalizedPhone,
    $providerReference,
    $checkoutRequestId,
    $rawResponse
);
$ok = $insert->execute();
$paymentId = (int) $insert->insert_id;
$insert->close();

if (!$ok) {
    header('Location: rent_payments.php?booking_id=' . $bookingId . '&error=' . urlencode('Failed to save the payment record.'));
    exit;
}

$targetName = !empty($booking['room_name']) ? $booking['room_name'] . ' / ' . $booking['title'] : $booking['title'];
$tenantMessage = "A rent payment update was recorded for '{$targetName}'. Status: " . paymentStatusLabel($finalPaymentStatus) . '.';
$landlordMessage = "Rent payment record saved for '{$targetName}'. Status: " . paymentStatusLabel($finalPaymentStatus) . '.';

if ($gatewayMode === 'sandbox') {
    $tenantMessage .= ' Sandbox gateway status: ' . paymentGatewayStatusLabel($gatewayStatus) . '.';
    $landlordMessage .= ' Sandbox gateway status: ' . paymentGatewayStatusLabel($gatewayStatus) . '.';
}

createNotification($conn, (int) $booking['tenant_id'], 'payment_update', $tenantMessage, (string) $paymentId);
createNotification($conn, (int) $booking['landlord_id'], 'payment_update', $landlordMessage, (string) $paymentId);

$successMessage = $gatewayMode === 'sandbox'
    ? ($autoConfirm ? 'Sandbox payment simulated and confirmed successfully.' : 'Sandbox payment request initiated successfully. Confirmation can be completed later via real API integration.')
    : 'Payment record saved successfully.';

header('Location: rent_payments.php?booking_id=' . $bookingId . '&success=' . urlencode($successMessage));
exit;
