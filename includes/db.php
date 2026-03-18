<?php
require_once __DIR__ . '/app_bootstrap.php';

mysqli_report(MYSQLI_REPORT_OFF);

$dbHost = getenv('JOYNEST_DB_HOST') ?: '127.0.0.1';
$dbUser = getenv('JOYNEST_DB_USER') ?: 'root';
$dbPass = getenv('JOYNEST_DB_PASS') ?: '';
$dbName = getenv('JOYNEST_DB_NAME') ?: 'house_renting';
$dbPort = (int) (getenv('JOYNEST_DB_PORT') ?: 3306);

$conn = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort);

if ($conn->connect_error) {
    http_response_code(500);
    $message = 'Database connection failed. Please make sure XAMPP MySQL/MariaDB is running on port ' . $dbPort . '.';

    if (PHP_SAPI === 'cli') {
        die($message . ' ' . $conn->connect_error);
    }

    die('<div style="max-width:720px;margin:60px auto;padding:24px;border-radius:18px;background:#fff3f3;border:1px solid #e3b8b8;color:#8a1f1f;font-family:Segoe UI,Arial,sans-serif;">'
        . '<h2 style="margin-top:0;">Database Connection Error</h2>'
        . '<p style="margin-bottom:0;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '</div>');
}

$conn->set_charset('utf8mb4');
