<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
require_once __DIR__ . '/includes/rental_application_helper.php';
require_once __DIR__ . '/sms_sender.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php?error=Only+tenants+can+submit+rental+applications');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php?error=Invalid+request+method');
    exit;
}

if (!joynestVerifyCsrf($_POST['csrf'] ?? null)) {
    header('Location: dashboard.php?error=Your+session+expired.+Please+refresh+and+try+again');
    exit;
}

$tenant_id = (int) $_SESSION['user']['id'];
$house_id = isset($_POST['house_id']) ? (int) $_POST['house_id'] : 0;
$room_id = isset($_POST['room_id']) ? (int) $_POST['room_id'] : 0;
$application_message = trim((string) ($_POST['application_message'] ?? ''));

if ($room_id > 0) {
    $stmt = $conn->prepare("SELECT r.id, r.room_name, r.house_id, h.title AS house_title, h.owner_id, hs.status_name
        FROM rooms r
        JOIN houses h ON r.house_id = h.id
        JOIN house_statuses hs ON hs.id = r.status_id
        WHERE r.id = ? LIMIT 1");
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        header('Location: dashboard.php?error=Room+not+found');
        exit;
    }
    if (strtolower((string) ($room['status_name'] ?? '')) !== 'available') {
        header('Location: fetch_tenant_bookings.php?error=That+room+is+not+available+for+rent');
        exit;
    }

    $landlord_id = (int) $room['owner_id'];
    if ($landlord_id === $tenant_id) {
        header('Location: dashboard.php?error=You+cannot+request+to+rent+your+own+room');
        exit;
    }

    $dupStmt = $conn->prepare("SELECT id FROM bookings WHERE tenant_id = ? AND room_id = ? AND status IN ('pending', 'approved', 'completed') LIMIT 1");
    $dupStmt->bind_param('ii', $tenant_id, $room_id);
    $dupStmt->execute();
    $duplicate = $dupStmt->get_result()->fetch_assoc();
    $dupStmt->close();

    if ($duplicate) {
        header('Location: fetch_tenant_bookings.php?error=You+already+have+an+active+rental+application+for+this+room');
        exit;
    }

    $insertStmt = $conn->prepare("INSERT INTO bookings (tenant_id, user_id, house_id, room_id, application_code, application_message, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())");
    $applicationCode = '';
    $insertStmt->bind_param('iiiiss', $tenant_id, $tenant_id, $room['house_id'], $room_id, $applicationCode, $application_message);

    if ($insertStmt->execute()) {
        $bookingId = (int) $insertStmt->insert_id;
        $applicationCode = 'APP-' . str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT);
        $codeStmt = $conn->prepare('UPDATE bookings SET application_code = ? WHERE id = ?');
        $codeStmt->bind_param('si', $applicationCode, $bookingId);
        $codeStmt->execute();
        $codeStmt->close();
        $insertStmt->close();

        createNotification($conn, $landlord_id, 'rental_application', "New rental application {$applicationCode} for room '{$room['room_name']}' in '{$room['house_title']}'.", (string) $bookingId);
        createNotification($conn, $tenant_id, 'rental_application', "Your rental application {$applicationCode} for room '{$room['room_name']}' is now pending landlord review.", (string) $bookingId);

        $phoneStmt = $conn->prepare('SELECT phone FROM users WHERE id = ? LIMIT 1');
        $phoneStmt->bind_param('i', $landlord_id);
        $phoneStmt->execute();
        $phone = $phoneStmt->get_result()->fetch_assoc();
        $phoneStmt->close();

        if (!empty($phone['phone'])) {
            sendSMS($phone['phone'], "New rental application {$applicationCode} for room '{$room['room_name']}' in '{$room['house_title']}'.");
        }

        header('Location: fetch_tenant_bookings.php?success=Rental+application+sent+successfully');
        exit;
    }

    header('Location: fetch_tenant_bookings.php?error=Room+rental+application+failed');
    exit;
}

if ($house_id > 0) {
    $stmt = $conn->prepare('SELECT h.id, h.title, h.owner_id, hs.status_name, h.rental_type FROM houses h JOIN house_statuses hs ON hs.id = h.status_id WHERE h.id = ? LIMIT 1');
    $stmt->bind_param('i', $house_id);
    $stmt->execute();
    $house = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$house) {
        header('Location: dashboard.php?error=House+not+found');
        exit;
    }
    if (($house['rental_type'] ?? 'full') !== 'full') {
        header('Location: fetch_tenant_bookings.php?error=This+listing+requires+choosing+an+available+room');
        exit;
    }
    if (strtolower((string) ($house['status_name'] ?? '')) !== 'available') {
        header('Location: fetch_tenant_bookings.php?error=That+house+is+not+available+for+rent');
        exit;
    }

    $landlord_id = (int) $house['owner_id'];
    if ($landlord_id === $tenant_id) {
        header('Location: dashboard.php?error=You+cannot+request+to+rent+your+own+house');
        exit;
    }

    $dupStmt = $conn->prepare("SELECT id FROM bookings WHERE tenant_id = ? AND house_id = ? AND room_id IS NULL AND status IN ('pending', 'approved', 'completed') LIMIT 1");
    $dupStmt->bind_param('ii', $tenant_id, $house_id);
    $dupStmt->execute();
    $duplicate = $dupStmt->get_result()->fetch_assoc();
    $dupStmt->close();

    if ($duplicate) {
        header('Location: fetch_tenant_bookings.php?error=You+already+have+an+active+rental+application+for+this+house');
        exit;
    }

    $insertStmt = $conn->prepare("INSERT INTO bookings (tenant_id, user_id, house_id, application_code, application_message, status, created_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
    $applicationCode = '';
    $insertStmt->bind_param('iiiss', $tenant_id, $tenant_id, $house_id, $applicationCode, $application_message);

    if ($insertStmt->execute()) {
        $bookingId = (int) $insertStmt->insert_id;
        $applicationCode = 'APP-' . str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT);
        $codeStmt = $conn->prepare('UPDATE bookings SET application_code = ? WHERE id = ?');
        $codeStmt->bind_param('si', $applicationCode, $bookingId);
        $codeStmt->execute();
        $codeStmt->close();
        $insertStmt->close();

        createNotification($conn, $landlord_id, 'rental_application', "New rental application {$applicationCode} for '{$house['title']}'.", (string) $bookingId);
        createNotification($conn, $tenant_id, 'rental_application', "Your rental application {$applicationCode} for '{$house['title']}' is now pending landlord review.", (string) $bookingId);

        $phoneStmt = $conn->prepare('SELECT phone FROM users WHERE id = ? LIMIT 1');
        $phoneStmt->bind_param('i', $landlord_id);
        $phoneStmt->execute();
        $phone = $phoneStmt->get_result()->fetch_assoc();
        $phoneStmt->close();

        if (!empty($phone['phone'])) {
            sendSMS($phone['phone'], "New rental application {$applicationCode} for your house '{$house['title']}'.");
        }

        header('Location: fetch_tenant_bookings.php?success=Rental+application+sent+successfully');
        exit;
    }

    header('Location: fetch_tenant_bookings.php?error=House+rental+application+failed');
    exit;
}

header('Location: dashboard.php?error=Invalid+rental+application+request');
exit;

