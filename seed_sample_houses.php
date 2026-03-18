<?php
http_response_code(403);
exit('Seed utilities are disabled in production builds.');

$conn->set_charset('utf8mb4');

function firstValue(mysqli $conn, string $sql) {
    $res = $conn->query($sql);
    if (!$res) {
        throw new RuntimeException($conn->error);
    }
    return $res->fetch_row()[0] ?? null;
}

$availableId = (int) firstValue($conn, "SELECT id FROM house_statuses WHERE LOWER(status_name)='available' LIMIT 1");
if (!$availableId) {
    throw new RuntimeException('Available status not found.');
}

$landlordEmail = 'landlord@joynest.local';
$tenantEmail = 'tenant@joynest.local';
$defaultPassword = password_hash('Password@123', PASSWORD_DEFAULT);

function ensureUser(mysqli $conn, string $name, string $email, string $phone, string $role, string $passwordHash): int {
    $check = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->bind_param('s', $email);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existing) {
        return (int) $existing['id'];
    }

    $stmt = $conn->prepare('INSERT INTO users (name, email, password, phone, user_type, trial_started_at, trial_ends_at, subscription_status) VALUES (?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 3 MONTH), "trial")');
    $stmt->bind_param('sssss', $name, $email, $passwordHash, $phone, $role);
    $stmt->execute();
    $userId = (int) $stmt->insert_id;
    $stmt->close();

    $profile = $conn->prepare('INSERT INTO user_profiles (user_id, name, phone, bio) VALUES (?, ?, ?, ?)');
    $bio = $role === 'landlord' ? 'Demo JoyNest landlord account for showcasing houses.' : 'Demo JoyNest tenant account for testing booking and messaging.';
    $profile->bind_param('isss', $userId, $name, $phone, $bio);
    $profile->execute();
    $profile->close();

    return $userId;
}

$landlordId = ensureUser($conn, 'JoyNest Demo Landlord', $landlordEmail, '+255710000111', 'landlord', $defaultPassword);
ensureUser($conn, 'JoyNest Demo Tenant', $tenantEmail, '+255710000222', 'tenant', $defaultPassword);

$imageFiles = [];
$patterns = [
    __DIR__ . '/uploads/sample*.jpg',
    __DIR__ . '/uploads/sample*.jpeg',
    __DIR__ . '/uploads/IMG-20250710-WA*.jpg',
    __DIR__ . '/uploads/*.jpg',
    __DIR__ . '/uploads/*.jpeg',
    __DIR__ . '/uploads/houses/*.jpg',
    __DIR__ . '/uploads/houses/*.jpeg',
    __DIR__ . '/uploads/houses/*.png'
];
foreach ($patterns as $pattern) {
    foreach (glob($pattern) as $file) {
        if (is_file($file) && !str_contains(strtolower($file), 'logo')) {
            $imageFiles[] = str_replace('\\', '/', str_replace(__DIR__ . '/', '', $file));
        }
    }
}
$imageFiles = array_values(array_unique($imageFiles));
if (!$imageFiles) {
    throw new RuntimeException('No sample images found in uploads folder.');
}

$locations = [
    ['Mikocheni, Dar es Salaam', -6.7690, 39.2490],
    ['Masaki, Dar es Salaam', -6.7465, 39.2894],
    ['Sinza, Dar es Salaam', -6.7821, 39.2315],
    ['Oysterbay, Dar es Salaam', -6.7720, 39.2667],
    ['Kijitonyama, Dar es Salaam', -6.7884, 39.2452],
    ['Tegeta, Dar es Salaam', -6.6541, 39.2260],
    ['Kariakoo, Dar es Salaam', -6.8181, 39.2782],
    ['Mbezi Beach, Dar es Salaam', -6.6744, 39.2147],
    ['Mwananyamala, Dar es Salaam', -6.7828, 39.2661],
    ['Kigamboni, Dar es Salaam', -6.8493, 39.3382],
    ['Arusha CBD, Arusha', -3.3869, 36.6829],
    ['Njiro, Arusha', -3.4296, 36.7158],
    ['Sakina, Arusha', -3.3344, 36.6912],
    ['Moshi Town, Kilimanjaro', -3.3349, 37.3404],
    ['Shanty Town, Moshi', -3.3577, 37.3303],
    ['Mwanza City, Mwanza', -2.5164, 32.9175],
    ['Ilemela, Mwanza', -2.5063, 32.9006],
    ['Nyakato, Mwanza', -2.5347, 32.8792],
    ['Mbeya CBD, Mbeya', -8.9094, 33.4608],
    ['Iyunga, Mbeya', -8.8798, 33.4589],
    ['Morogoro Town, Morogoro', -6.8235, 37.6613],
    ['Mazimbu, Morogoro', -6.7911, 37.6585],
    ['Dodoma CBD, Dodoma', -6.1630, 35.7516],
    ['Area C, Dodoma', -6.1665, 35.7441],
    ['Mtwapa Road, Zanzibar', -6.1659, 39.2026],
    ['Stone Town, Zanzibar', -6.1659, 39.2026],
    ['Mikocheni B, Dar es Salaam', -6.7623, 39.2480],
    ['Tabata, Dar es Salaam', -6.8240, 39.2309],
    ['Goba, Dar es Salaam', -6.7663, 39.1779],
    ['Kimara, Dar es Salaam', -6.7768, 39.1654],
    ['Temeke, Dar es Salaam', -6.8646, 39.2704],
    ['Mbagala, Dar es Salaam', -6.9101, 39.2637],
    ['Mlandizi, Pwani', -6.7002, 38.7401],
    ['Tanga City, Tanga', -5.0689, 39.0988],
    ['Mtwara Town, Mtwara', -10.2660, 40.1836],
    ['Kahama, Shinyanga', -3.8382, 32.6000],
    ['Bukoba Town, Kagera', -1.3317, 31.8139],
    ['Iringa Town, Iringa', -7.7705, 35.6954],
    ['Songea Town, Ruvuma', -10.6836, 35.6500],
    ['Kisutu, Dar es Salaam', -6.8158, 39.2869],
    ['Upanga, Dar es Salaam', -6.8037, 39.2897],
    ['Mbezi Luis, Dar es Salaam', -6.7239, 39.1885],
    ['Mikocheni Regent, Dar es Salaam', -6.7678, 39.2511],
    ['Makumbusho, Dar es Salaam', -6.7960, 39.2384],
    ['Kurasini, Dar es Salaam', -6.8506, 39.2924],
    ['Ilala, Dar es Salaam', -6.8225, 39.2630],
    ['Buguruni, Dar es Salaam', -6.8247, 39.2551],
    ['Kinondoni, Dar es Salaam', -6.7926, 39.2619],
    ['Pugu, Dar es Salaam', -6.8692, 39.1300],
    ['Mwanza Capri Point, Mwanza', -2.5125, 32.9023],
    ['Mbeya Forest, Mbeya', -8.9074, 33.4617],
    ['Arusha Kaloleni, Arusha', -3.3617, 36.6898],
    ['Moshi Majengo, Kilimanjaro', -3.3502, 37.3423],
    ['Morogoro Kichangani, Morogoro', -6.8240, 37.6650],
    ['Dodoma Kisasa, Dodoma', -6.1602, 35.7432],
    ['Zanzibar Mbweni, Zanzibar', -6.2297, 39.1979],
];

$titlesA = ['Sunrise', 'Palm', 'Skyline', 'Serenity', 'Pearl', 'Coral', 'Golden', 'Harbor', 'Emerald', 'Urban', 'Cozy', 'Royal', 'Vista', 'Garden'];
$titlesB = ['Villa', 'Residence', 'Haven', 'Court', 'Retreat', 'Suite', 'Loft', 'Manor', 'Place', 'Nest'];
$descriptions = [
    'A bright and comfortable JoyNest sample home with a welcoming layout and easy access to nearby amenities.',
    'A stylish rental property prepared for demos, browsing, bookings, and attractive presentation across the system.',
    'A clean modern house with strong natural light, practical room flow, and a location ideal for everyday living.',
    'A polished sample listing with a friendly neighborhood feel and enough detail to make testing realistic.'
];

$existing = (int) firstValue($conn, "SELECT COUNT(*) FROM houses WHERE owner_id = {$landlordId}");
$target = 56;
$toCreate = max(0, $target - $existing);

if ($toCreate === 0) {
    echo "Sample houses already seeded.";
    exit;
}

for ($i = 0; $i < $toCreate; $i++) {
    $index = $existing + $i;
    $loc = $locations[$index % count($locations)];
    $image = $imageFiles[$index % count($imageFiles)];
    $title = $titlesA[$index % count($titlesA)] . ' ' . $titlesB[$index % count($titlesB)] . ' ' . ($index + 1);
    $price = 250000 + (($index % 14) * 75000);
    $duration = ['monthly', 'monthly', 'yearly', 'daily'][$index % 4];
    $description = $descriptions[$index % count($descriptions)];

    $house = $conn->prepare('INSERT INTO houses (owner_id, title, location, status_id, rental_type, is_available) VALUES (?, ?, ?, ?, "full", 1)');
    $house->bind_param('issi', $landlordId, $title, $loc[0], $availableId);
    $house->execute();
    $houseId = (int) $house->insert_id;
    $house->close();

    $details = $conn->prepare('INSERT INTO house_details (house_id, description, duration_type, price) VALUES (?, ?, ?, ?)');
    $details->bind_param('issd', $houseId, $description, $duration, $price);
    $details->execute();
    $details->close();

    $coords = $conn->prepare('INSERT INTO house_locations (house_id, latitude, longitude) VALUES (?, ?, ?)');
    $coords->bind_param('idd', $houseId, $loc[1], $loc[2]);
    $coords->execute();
    $coords->close();

    $img = $conn->prepare('INSERT INTO house_images (house_id, image_url) VALUES (?, ?)');
    $img->bind_param('is', $houseId, $image);
    $img->execute();
    $img->close();
}

echo "Created {$toCreate} JoyNest sample houses successfully.";
?>

