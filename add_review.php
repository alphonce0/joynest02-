<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header("Location: login.php");
    exit;
}

$house_id = intval($_POST['house_id'] ?? 0);
$rating   = intval($_POST['rating'] ?? 0);
$review   = trim($_POST['review'] ?? '');
$user_id  = $_SESSION['user']['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: houses.php');
    exit;
}

joynestRequireCsrfOrAbort('view_house.php?id=' . $house_id . '&error=csrf');

if ($house_id && $rating >= 1 && $rating <= 5 && $review) {
    $stmt = $conn->prepare("INSERT INTO house_reviews (house_id, user_id, rating, review) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iiis", $house_id, $user_id, $rating, $review);
    $stmt->execute();
    $stmt->close();
    header("Location: view_house.php?id=$house_id&reviewed=1");
    exit;
}

header("Location: view_house.php?id=$house_id&error=1");
exit;


