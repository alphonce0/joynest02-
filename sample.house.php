<?php
http_response_code(403);
exit('Sample utilities are disabled in production builds.');

// Sample houses data
$houses = [
    [
        'owner_id' => 1,
        'title' => 'Cozy Apartment in Kariakoo',
        'location' => 'Kariakoo, Dar es Salaam',
        'price' => 1200000,
        'description' => 'Comfortable and affordable apartment near city center.'
    ],
    [
        'owner_id' => 2,
        'title' => 'Modern 2-Bedroom House',
        'location' => 'Mikocheni, Dar es Salaam',
        'price' => 2200000,
        'description' => 'Spacious house with modern amenities and garden.'
    ],
    [
        'owner_id' => 3,
        'title' => 'Luxury Villa with Pool',
        'location' => 'Masaki, Dar es Salaam',
        'price' => 5000000,
        'description' => 'Exclusive villa with swimming pool and sea views.'
    ],
    [
        'owner_id' => 1,
        'title' => 'Affordable Studio Flat',
        'location' => 'Ilala, Dar es Salaam',
        'price' => 700000,
        'description' => 'Perfect studio for students or single professionals.'
    ],
    [
        'owner_id' => 2,
        'title' => 'Family House in Oyster Bay',
        'location' => 'Oyster Bay, Dar es Salaam',
        'price' => 3500000,
        'description' => 'Safe family home with spacious backyard.'
    ],
];

// Prepare statements
$insertHouse = $conn->prepare("INSERT INTO houses (owner_id, title, location) VALUES (?, ?, ?)");
$insertDetails = $conn->prepare("INSERT INTO house_details (house_id, price, description) VALUES (?, ?, ?)");

foreach ($houses as $house) {
    $owner_id = $house['owner_id'];
    $title = $house['title'];
    $location = $house['location'];
    $price = $house['price'];
    $description = $house['description'];

    // Insert into houses
    $insertHouse->bind_param('iss', $owner_id, $title, $location);
    if ($insertHouse->execute()) {
        $house_id = $conn->insert_id;

        // Insert into house_details
        $insertDetails->bind_param('iis', $house_id, $price, $description);
        if ($insertDetails->execute()) {
            echo "Inserted house: {$title} successfully.<br>";
        } else {
            echo "Failed to insert details for house: {$title}. Error: " . $insertDetails->error . "<br>";
        }
    } else {
        echo "Failed to insert house: {$title}. Error: " . $insertHouse->error . "<br>";
    }
}

$insertHouse->close();
$insertDetails->close();
$conn->close();
?>

