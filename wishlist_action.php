<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user']['id'];
$house_id = $_POST['house_id'] ?? 0;

joynestRequireCsrfOrAbort('houses.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

if (!is_numeric($house_id)) {
    header('Location: houses.php');
    exit;
}

if (isset($_POST['add'])) {
    // Add to wishlist
    $stmt = $conn->prepare("INSERT IGNORE INTO wishlist (user_id, house_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $user_id, $house_id);
    $stmt->execute();
    $stmt->close();
} elseif (isset($_POST['remove'])) {
    // Remove from wishlist
    $stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND house_id = ?");
    $stmt->bind_param("ii", $user_id, $house_id);
    $stmt->execute();
    $stmt->close();
}

header("Location: view_house.php?id=$house_id");
exit;
?>


