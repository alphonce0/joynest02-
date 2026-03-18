<?php
http_response_code(403);
exit('Seed utilities are disabled in production builds.');

// List of your table names (adjust as per your schema)
$tables = [
    'house_images',
    'house_locations',
    'house_reviews',
    'house_statuses',
    'houses',
    'messages',
    'bookings',
    'notifications',
    'user_profiles',
    'users'
];

// Disable foreign key checks to allow truncating
$conn->query("SET FOREIGN_KEY_CHECKS = 0");

// Truncate each table
foreach ($tables as $table) {
    $conn->query("TRUNCATE TABLE $table");
    echo "✅ Truncated: $table<br>";
}

// Re-enable foreign key checks
$conn->query("SET FOREIGN_KEY_CHECKS = 1");

echo "<hr>🎉 All tables cleared successfully!";
?>

