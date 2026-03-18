<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];
$userId = (int) $user['id'];
$userType = (string) ($user['user_type'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_houses.php?error=' . urlencode('Invalid house deletion request.'));
    exit;
}

joynestRequireCsrfOrAbort('my_houses.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

$houseId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
if ($houseId <= 0) {
    header('Location: my_houses.php?error=' . urlencode('Invalid house selected.'));
    exit;
}

$houseStmt = $conn->prepare('SELECT id, owner_id FROM houses WHERE id = ? LIMIT 1');
$houseStmt->bind_param('i', $houseId);
$houseStmt->execute();
$house = $houseStmt->get_result()->fetch_assoc();
$houseStmt->close();

if (!$house) {
    header('Location: my_houses.php?error=' . urlencode('House not found.'));
    exit;
}

if (!in_array($userType, ['admin', 'landlord'], true)) {
    header('Location: dashboard.php?error=' . urlencode('You are not authorized to delete houses.'));
    exit;
}

if ($userType === 'landlord' && (int) $house['owner_id'] !== $userId) {
    header('Location: my_houses.php?error=' . urlencode('You are not authorized to delete this house.'));
    exit;
}

$imagesStmt = $conn->prepare('SELECT image_url FROM house_images WHERE house_id = ?');
$imagesStmt->bind_param('i', $houseId);
$imagesStmt->execute();
$imageRows = $imagesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$imagesStmt->close();

$conn->begin_transaction();

try {
    $deleteBookings = $conn->prepare('DELETE FROM bookings WHERE house_id = ?');
    $deleteBookings->bind_param('i', $houseId);
    $deleteBookings->execute();
    $deleteBookings->close();

    $deleteImages = $conn->prepare('DELETE FROM house_images WHERE house_id = ?');
    $deleteImages->bind_param('i', $houseId);
    $deleteImages->execute();
    $deleteImages->close();

    $deleteDetails = $conn->prepare('DELETE FROM house_details WHERE house_id = ?');
    $deleteDetails->bind_param('i', $houseId);
    $deleteDetails->execute();
    $deleteDetails->close();

    $deleteLocations = $conn->prepare('DELETE FROM house_locations WHERE house_id = ?');
    $deleteLocations->bind_param('i', $houseId);
    $deleteLocations->execute();
    $deleteLocations->close();

    $deleteRooms = $conn->prepare('DELETE FROM rooms WHERE house_id = ?');
    $deleteRooms->bind_param('i', $houseId);
    $deleteRooms->execute();
    $deleteRooms->close();

    $deleteHouse = $conn->prepare('DELETE FROM houses WHERE id = ?');
    $deleteHouse->bind_param('i', $houseId);
    $deleteHouse->execute();
    $deleteHouse->close();

    foreach ($imageRows as $imageRow) {
        $imagePath = trim((string) ($imageRow['image_url'] ?? ''));
        if ($imagePath === '') {
            continue;
        }

        $relativePath = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imagePath), DIRECTORY_SEPARATOR);
        $fullPath = __DIR__ . DIRECTORY_SEPARATOR . $relativePath;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    $conn->commit();
    header('Location: my_houses.php?success=' . urlencode('House deleted successfully.'));
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    error_log('delete_house failed: ' . $e->getMessage());
    header('Location: my_houses.php?error=' . urlencode('Failed to delete the house.'));
    exit;
}
