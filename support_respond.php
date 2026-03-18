<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    die("Access denied.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    joynestRequireCsrfOrAbort('support_admin.php');
    $id = (int)$_POST['id'];
    $response = trim($_POST['response']);

    if ($response !== '') {
        $stmt = $conn->prepare("UPDATE support_messages SET response = ?, status = 'responded' WHERE id = ?");
        $stmt->bind_param("si", $response, $id);
        $stmt->execute();
    }
}

header("Location: support_admin.php");
exit;

