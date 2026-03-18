<?php
http_response_code(403);
exit('Seed utilities are disabled in production builds.');

// Get a list of house IDs to attach images to
$result = $conn->query("SELECT id FROM houses LIMIT 10"); // adjust LIMIT as needed
$houses = $result->fetch_all(MYSQLI_ASSOC);

// Sample image names in the uploads/ folder
$sampleImages = ['sample1.jpeg', 'sample2.jpeg', 'sample3.jpeg',',sample4.jpeg','sample5.jpeg','sample6.jpeg','sample7.jpeg','sample8.jpg','sample9.jpeg','sample10.jpeg',];

$stmt = $conn->prepare("INSERT INTO house_images (house_id, image_url) VALUES (?, ?)");

foreach ($houses as $house) {
    foreach ($sampleImages as $img) {
        // Full server path to simulate how you're storing currently
        $imageFullPath = realpath(__DIR__ . '/uploads/' . $img);

        if ($imageFullPath && file_exists($imageFullPath)) {
            $stmt->bind_param("is", $house['id'], $imageFullPath);
            $stmt->execute();
        } else {
            echo "❌ Image not found: uploads/{$img}\n";
        }
    }
}

$stmt->close();
$conn->close();

echo "✅ Sample images inserted.\n";

