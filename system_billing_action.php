<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/payment_gateway_helper.php';
require_once 'includes/system_billing_helper.php';
require_once 'includes/notification_helper.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

systemBillingEnsureSchema($conn);

$user = $_SESSION['user'];
$actorId = (int) $user['id'];
$actorType = (string) $user['user_type'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: system_billing.php?error=' . urlencode('Invalid billing request.'));
    exit;
}

joynestRequireCsrfOrAbort('system_billing.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

$targetUserId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : $actorId;
$billingItemId = isset($_POST['billing_item_id']) ? (int) $_POST['billing_item_id'] : 0;
$targetHouseId = isset($_POST['target_house_id']) ? (int) $_POST['target_house_id'] : 0;
$itemName = trim((string) ($_POST['item_name'] ?? ''));
$billingType = trim((string) ($_POST['billing_type'] ?? 'subscription'));
$amount = (float) ($_POST['amount'] ?? 0);
$paymentMethod = trim((string) ($_POST['payment_method'] ?? 'cash'));
$paymentStatus = trim((string) ($_POST['payment_status'] ?? 'paid'));
$startsOn = trim((string) ($_POST['starts_on'] ?? ''));
$endsOn = trim((string) ($_POST['ends_on'] ?? ''));
$reference = trim((string) ($_POST['transaction_reference'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

if (!in_array($actorType, ['admin', 'landlord'], true)) {
    header('Location: system_billing.php?error=' . urlencode('Only admin or landlord can record system billing manually right now.'));
    exit;
}

if ($actorType === 'landlord') {
    $targetUserId = $actorId;
}

if (
    $targetUserId <= 0
    || $amount <= 0
    || !in_array($billingType, ['subscription', 'premium_listing', 'featured_listing', 'verification', 'sms_bundle', 'other'], true)
    || !array_key_exists($paymentMethod, paymentGatewayMethods())
    || !in_array($paymentStatus, ['paid', 'partial', 'unpaid', 'overdue'], true)
) {
    header('Location: system_billing.php?error=' . urlencode('Invalid system billing details.'));
    exit;
}

$targetStmt = $conn->prepare('SELECT id, name FROM users WHERE id = ? LIMIT 1');
$targetStmt->bind_param('i', $targetUserId);
$targetStmt->execute();
$targetUser = $targetStmt->get_result()->fetch_assoc();
$targetStmt->close();

if (!$targetUser) {
    header('Location: system_billing.php?error=' . urlencode('Target user for billing was not found.'));
    exit;
}

$itemCode = null;
if ($billingItemId > 0) {
    $itemStmt = $conn->prepare('SELECT item_code, item_name, billing_type, amount FROM system_billing_items WHERE id = ? LIMIT 1');
    $itemStmt->bind_param('i', $billingItemId);
    $itemStmt->execute();
    $item = $itemStmt->get_result()->fetch_assoc();
    $itemStmt->close();
    if ($item) {
        $itemCode = $item['item_code'];
        $itemName = $itemName !== '' ? $itemName : (string) $item['item_name'];
        $billingType = (string) $item['billing_type'];
        if ($amount <= 0) {
            $amount = (float) $item['amount'];
        }
    }
}

if ($itemName === '') {
    header('Location: system_billing.php?error=' . urlencode('Billing item name is required.'));
    exit;
}

if (systemBillingFeatureTargetNeeded($billingType)) {
    if ($targetHouseId <= 0) {
        header('Location: system_billing.php?error=' . urlencode('Please choose the target house for this listing feature.'));
        exit;
    }

    if ($actorType === 'landlord') {
        $ownershipStmt = $conn->prepare('SELECT id FROM houses WHERE id = ? AND owner_id = ? LIMIT 1');
        $ownershipStmt->bind_param('ii', $targetHouseId, $actorId);
        $ownershipStmt->execute();
        $ownsHouse = $ownershipStmt->get_result()->num_rows > 0;
        $ownershipStmt->close();
        if (!$ownsHouse) {
            header('Location: system_billing.php?error=' . urlencode('You can only activate listing features on your own houses.'));
            exit;
        }
    }
}

if ($reference === '') {
    $reference = paymentGatewayReference('BILL');
}

$startsOnValue = $startsOn !== '' ? $startsOn : null;
$endsOnValue = $endsOn !== '' ? $endsOn : null;
$gatewayName = 'Manual Entry';
$gatewayMode = 'manual';
$gatewayStatus = 'manual';

$insert = $conn->prepare("
    INSERT INTO system_billing_payments (
        user_id, recorded_by_user_id, billing_item_id, target_house_id, item_code, item_name, billing_type, amount,
        payment_method, payment_status, starts_on, ends_on, transaction_reference, notes,
        gateway_name, gateway_mode, gateway_status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$insert->bind_param(
    'iiiisssdsssssssss',
    $targetUserId,
    $actorId,
    $billingItemId,
    $targetHouseId,
    $itemCode,
    $itemName,
    $billingType,
    $amount,
    $paymentMethod,
    $paymentStatus,
    $startsOnValue,
    $endsOnValue,
    $reference,
    $notes,
    $gatewayName,
    $gatewayMode,
    $gatewayStatus
);
$ok = $insert->execute();
$paymentId = (int) $insert->insert_id;
$insert->close();

if (!$ok) {
    header('Location: system_billing.php?error=' . urlencode('Failed to save system billing record.'));
    exit;
}

$activation = systemBillingApplyActivation($conn, $paymentId);
$message = "A system billing record was added for '{$itemName}'. Status: " . paymentStatusLabel($paymentStatus) . '. ' . ($activation['message'] ?? '');
createNotification($conn, $targetUserId, 'system_billing', $message, (string) $paymentId);

$success = 'System billing record saved successfully.';
if (!empty($activation['message'])) {
    $success .= ' ' . $activation['message'];
}

header('Location: system_billing.php?success=' . urlencode($success));
exit;
