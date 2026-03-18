<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';

$lang_code = $_SESSION['lang'] ?? 'en';
include "lang/{$lang_code}.php";

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    header('Location: login.php');
    exit;
}

$statuses = [];
$stq = $conn->query("SELECT id, status_name FROM house_statuses");
if ($stq) {
    while ($row = $stq->fetch_assoc()) {
        $statuses[$row['status_name']] = (int) $row['id'];
    }
}
$available_status_id = $statuses['Available'] ?? null;
$booked_status_id = $statuses['Booked'] ?? null;
$unavailable_status_id = $statuses['Unavailable'] ?? null;

if (!$available_status_id || !$booked_status_id || !$unavailable_status_id) {
    die("Missing statuses in `house_statuses`. Please insert: 'Available', 'Booked', 'Unavailable'.");
}

$error = '';

function to_int($value)
{
    return (int) $value;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $owner_id = to_int($_SESSION['user']['id']);
    $title = trim($_POST['title'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = (float) ($_POST['price'] ?? 0);
    $duration = $_POST['duration_type'] ?? 'daily';
    $lat = $_POST['latitude'] ?? null;
    $lng = $_POST['longitude'] ?? null;
    $rental_type = $_POST['rental_type'] ?? 'full';
    $csrf_token = $_POST['csrf'] ?? '';

    if (!$title || !$location || !$description || $lat === null || $lng === null) {
        $error = $lang['all_fields_required'] ?? 'All fields are required.';
    } elseif (!is_numeric($lat) || !is_numeric($lng)) {
        $error = $lang['lat_lng_must_be_number'] ?? 'Latitude and Longitude must be numbers.';
    } elseif (!joynestVerifyCsrf($csrf_token)) {
        $error = $lang['invalid_csrf'] ?? 'Invalid CSRF token.';
    } elseif ($rental_type === 'full' && $price <= 0) {
        $error = $lang['price_required'] ?? 'Price is required for Full House.';
    } elseif ($rental_type === 'room') {
        $validRoomCount = 0;
        foreach (($_POST['rooms'] ?? []) as $room) {
            $room_name = trim((string) ($room['room_name'] ?? ''));
            $room_price = (float) ($room['price'] ?? 0);
            if ($room_name !== '' && $room_price > 0) {
                $validRoomCount++;
            }
        }
        if ($validRoomCount === 0) {
            $error = 'Add at least one available room option for room-based rentals.';
        }
    }

    if (!$error) {
        $stmt = $conn->prepare('INSERT INTO houses (owner_id, title, location, status_id, rental_type) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('issis', $owner_id, $title, $location, $available_status_id, $rental_type);

        if ($stmt->execute()) {
            $house_id = $stmt->insert_id;
            $stmt->close();

            if ($rental_type === 'full') {
                $stmt2 = $conn->prepare('INSERT INTO house_details (house_id, description, duration_type, price) VALUES (?, ?, ?, ?)');
                $stmt2->bind_param('issd', $house_id, $description, $duration, $price);
            } else {
                $roomMinPrice = 0;
                foreach (($_POST['rooms'] ?? []) as $room) {
                    $room_name = trim((string) ($room['room_name'] ?? ''));
                    $room_price = (float) ($room['price'] ?? 0);
                    if ($room_name !== '' && $room_price > 0 && ($roomMinPrice == 0 || $room_price < $roomMinPrice)) {
                        $roomMinPrice = $room_price;
                    }
                }
                $stmt2 = $conn->prepare('INSERT INTO house_details (house_id, description, duration_type, price) VALUES (?, ?, ?, ?)');
                $stmt2->bind_param('issd', $house_id, $description, $duration, $roomMinPrice);
            }
            $stmt2->execute();
            $stmt2->close();

            $total_rooms = 0;
            $available_rooms = 0;
            if ($rental_type === 'room' && !empty($_POST['rooms'])) {
                foreach ($_POST['rooms'] as $room) {
                    $room_name = trim($room['room_name'] ?? '');
                    $room_price = (float) ($room['price'] ?? 0);
                    $status_id = (int) ($room['status_id'] ?? $available_status_id);
                    if (!in_array($status_id, [$available_status_id, $booked_status_id, $unavailable_status_id], true)) {
                        $status_id = $available_status_id;
                    }

                    if ($room_name && $room_price > 0) {
                        $rStmt = $conn->prepare('INSERT INTO rooms (house_id, room_name, price, status_id) VALUES (?, ?, ?, ?)');
                        $rStmt->bind_param('isdi', $house_id, $room_name, $room_price, $status_id);
                        $rStmt->execute();
                        $rStmt->close();

                        $total_rooms++;
                        if ($status_id === $available_status_id) {
                            $available_rooms++;
                        }
                    }
                }
            }

            $locStmt = $conn->prepare('INSERT INTO house_locations (house_id, latitude, longitude) VALUES (?, ?, ?)');
            $locStmt->bind_param('idd', $house_id, $lat, $lng);
            $locStmt->execute();
            $locStmt->close();

            $dir = 'uploads/houses/';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            if (!empty($_FILES['images']['name'][0])) {
                for ($i = 0; $i < count($_FILES['images']['name']); $i++) {
                    $tmp = $_FILES['images']['tmp_name'][$i];
                    $name = $_FILES['images']['name'][$i];
                    $size = $_FILES['images']['size'][$i];
                    if (!is_uploaded_file($tmp)) {
                        continue;
                    }
                    $imginfo = @getimagesize($tmp);
                    if (!$imginfo || $size > 3 * 1024 * 1024) {
                        continue;
                    }
                    $safe = preg_replace('/[^a-zA-Z0-9.\-_]/', '', basename($name));
                    $pathImage = $dir . uniqid('', true) . '_' . $safe;
                    if (move_uploaded_file($tmp, $pathImage)) {
                        $iStmt = $conn->prepare('INSERT INTO house_images (house_id, image_url) VALUES (?, ?)');
                        $iStmt->bind_param('is', $house_id, $pathImage);
                        $iStmt->execute();
                        $iStmt->close();
                    }
                }
            }

            if ($rental_type === 'room' && $total_rooms > 0 && $available_rooms === 0) {
                $upd = $conn->prepare('UPDATE houses SET status_id = ? WHERE id = ?');
                $upd->bind_param('ii', $booked_status_id, $house_id);
                $upd->execute();
                $upd->close();
                header('Location: add_house.php?success=1&all_booked=1');
                exit;
            }

            header('Location: add_house.php?success=1');
            exit;
        }

        $error = $lang['failed_add_house'] ?? 'Failed to add house.';
        if ($stmt) {
            $stmt->close();
        }
    }
}

$page_title = $lang['add_new_house'] ?? 'Add New House';
include 'header.php';

$room_status_options_html = '';
foreach (['Available', 'Booked', 'Unavailable'] as $sn) {
    if (isset($statuses[$sn])) {
        $sid = (int) $statuses[$sn];
        $room_status_options_html .= '<option value="' . $sid . '">' . htmlspecialchars($sn) . '</option>';
    }
}

$initial_rental_type = $_POST['rental_type'] ?? 'full';
$show_full = $initial_rental_type === 'full' ? 'block' : 'none';
$show_room = $initial_rental_type === 'room' ? 'grid' : 'none';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
<style>
.house-create-shell{display:grid;gap:22px}.house-create-grid{display:grid;grid-template-columns:minmax(0,1.2fr) 330px;gap:22px}.form-card,.side-card{padding:24px}.field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.field-grid .full{grid-column:1/-1}.form-label{display:block;margin:0 0 8px;font-weight:800;color:var(--shell-text)}.form-control,.form-select,.form-textarea{width:100%;min-height:52px;padding:14px 16px;border-radius:16px;border:1px solid var(--shell-line);background:var(--shell-card-strong);color:var(--shell-text)}.form-textarea{min-height:160px;resize:vertical}.form-actions{display:flex;flex-wrap:wrap;gap:12px}.summary-stack{display:grid;gap:14px}.summary-item{padding:18px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.summary-item strong{display:block;font-family:'Sora',sans-serif;font-size:1.15rem}.helper-note{color:var(--shell-muted);line-height:1.7}.rooms-panel{display:grid;gap:14px}.room-group{padding:16px;border-radius:18px;border:1px solid var(--shell-line);background:var(--shell-card-strong)}.room-group-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}#map{height:320px;margin-top:14px;border-radius:22px;border:1px solid var(--shell-line);overflow:hidden}.alert-card{padding:16px 18px;border-radius:18px;font-weight:700}.alert-card.success{background:rgba(41,132,90,.12);color:#25684b;border:1px solid rgba(41,132,90,.18)}.alert-card.error{background:rgba(195,62,62,.12);color:#9f2f2f;border:1px solid rgba(195,62,62,.16)}.badge-red{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;background:rgba(195,62,62,.12);color:#9f2f2f;font-size:.78rem;font-weight:800;letter-spacing:.04em;margin-left:8px}.map-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:14px}.upload-hint{margin-top:10px}.side-card .section-head{margin-bottom:12px}@media (max-width:980px){.house-create-grid,.field-grid,.room-group-grid{grid-template-columns:1fr}}
</style>

<div class="page-shell house-create-shell">
    <section class="section-card page-hero">
        <span class="info-pill"><i class="fas fa-house-circle-check"></i> Landlord listing studio</span>
        <h2 class="hero-title">Create a house page that looks clean, trusted, and ready for rental applications.</h2>
        <p class="hero-text">Add the main details, set the rental structure, place the property on the map, and upload clear images so tenants can understand the listing quickly.</p>
        <div class="hero-actions">
            <a class="btn-brand-outline" href="my_houses.php"><i class="fas fa-city"></i> My Houses</a>
            <a class="btn-brand-outline" href="dashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>
    </section>

    <?php if (!empty($_GET['success'])): ?>
        <div class="alert-card success">
            <?= htmlspecialchars($lang['house_added_successfully'] ?? 'House added successfully!') ?>
            <?php if (!empty($_GET['all_booked'])): ?>
                - <?= htmlspecialchars($lang['all_rooms_booked_msg'] ?? 'Note: All rooms are currently occupied or unavailable for new applications; house status set to Occupied.') ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert-card error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <section class="house-create-grid">
        <form class="section-card form-card" method="POST" enctype="multipart/form-data">
            <div class="section-head">
                <div>
                    <h2><?= htmlspecialchars($lang['add_new_house'] ?? 'Add New House') ?>
                        <?php if (!empty($_GET['all_booked'])): ?>
                            <span class="badge-red"><?= htmlspecialchars($lang['all_rooms_booked'] ?? 'All rooms are occupied') ?></span>
                        <?php endif; ?>
                    </h2>
                    <p class="mini-note">Complete the listing details once, then manage updates and tenant activity from your house dashboard.</p>
                </div>
            </div>

            <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">

            <div class="field-grid">
                <div>
                    <label class="form-label" for="title"><?= htmlspecialchars($lang['title'] ?? 'Title') ?></label>
                    <input class="form-control" id="title" type="text" name="title" value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" required>
                </div>
                <div>
                    <label class="form-label" for="location"><?= htmlspecialchars($lang['location_example'] ?? 'Location (e.g. Mikocheni)') ?></label>
                    <input class="form-control" id="location" type="text" name="location" value="<?= htmlspecialchars($_POST['location'] ?? '') ?>" required>
                </div>
                <div>
                    <label class="form-label" for="rentalType"><?= htmlspecialchars($lang['rental_type'] ?? 'Rental Type') ?></label>
                    <select class="form-select" name="rental_type" id="rentalType" required>
                        <option value="full" <?= ($initial_rental_type === 'full') ? 'selected' : '' ?>><?= htmlspecialchars($lang['full_house'] ?? 'Full House') ?></option>
                        <option value="room" <?= ($initial_rental_type === 'room') ? 'selected' : '' ?>><?= htmlspecialchars($lang['per_room'] ?? 'Per Room') ?></option>
                    </select>
                </div>

                <div id="fullFields" style="display:<?= $show_full ?>;" class="full">
                    <div class="field-grid">
                        <div>
                            <label class="form-label" for="duration_type"><?= htmlspecialchars($lang['duration_type'] ?? 'Rental Duration') ?></label>
                            <select class="form-select" id="duration_type" name="duration_type">
                                <option value="daily" <?= (($_POST['duration_type'] ?? '') === 'daily') ? 'selected' : '' ?>><?= htmlspecialchars($lang['daily'] ?? 'Daily') ?></option>
                                <option value="monthly" <?= (($_POST['duration_type'] ?? '') === 'monthly') ? 'selected' : '' ?>><?= htmlspecialchars($lang['monthly'] ?? 'Monthly') ?></option>
                                <option value="yearly" <?= (($_POST['duration_type'] ?? '') === 'yearly') ? 'selected' : '' ?>><?= htmlspecialchars($lang['yearly'] ?? 'Yearly') ?></option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="price"><?= htmlspecialchars($lang['price_tzs'] ?? 'Price (TZS)') ?></label>
                            <input class="form-control" id="price" type="number" name="price" step="0.01" min="0" value="<?= htmlspecialchars($_POST['price'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div id="roomFields" style="display:<?= $show_room ?>;" class="full rooms-panel">
                    <div class="section-head">
                        <div>
                            <h2><?= htmlspecialchars($lang['room_details'] ?? 'Room Details') ?></h2>
                            <p class="mini-note">Add each room with its own price and status when the house is rented per room.</p>
                        </div>
                    </div>
                    <div id="roomsContainer" class="rooms-panel"></div>
                    <div class="form-actions">
                        <button type="button" class="btn-brand-outline" onclick="addRoom()"><i class="fas fa-plus"></i> <?= htmlspecialchars($lang['add_room'] ?? 'Add Room') ?></button>
                    </div>
                </div>

                <div class="full">
                    <label class="form-label" for="description"><?= htmlspecialchars($lang['description'] ?? 'Description') ?></label>
                    <textarea class="form-textarea" id="description" name="description" rows="5" required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>

                <div class="full">
                    <div class="section-head">
                        <div>
                            <h2><?= htmlspecialchars($lang['pick_location_on_map'] ?? 'Pick Location on Map') ?></h2>
                            <p class="mini-note">Drop the marker accurately so tenants can trust where the property is located.</p>
                        </div>
                    </div>
                    <div class="map-actions">
                        <button type="button" class="btn-brand-outline" onclick="detectMyLocation()"><i class="fas fa-location-crosshairs"></i> <?= htmlspecialchars($lang['detect_location'] ?? 'Detect My Location') ?></button>
                    </div>
                    <div id="map"></div>
                </div>

                <div>
                    <label class="form-label" for="lat"><?= htmlspecialchars($lang['latitude'] ?? 'Latitude') ?></label>
                    <input class="form-control" type="text" name="latitude" id="lat" value="<?= htmlspecialchars($_POST['latitude'] ?? '') ?>" required>
                </div>
                <div>
                    <label class="form-label" for="lng"><?= htmlspecialchars($lang['longitude'] ?? 'Longitude') ?></label>
                    <input class="form-control" type="text" name="longitude" id="lng" value="<?= htmlspecialchars($_POST['longitude'] ?? '') ?>" required>
                </div>

                <div class="full">
                    <label class="form-label" for="images"><?= htmlspecialchars($lang['upload_images'] ?? 'Upload Images') ?></label>
                    <input class="form-control" id="images" type="file" name="images[]" multiple accept="image/*">
                    <p class="helper-note upload-hint">Add clear front, interior, kitchen, and bathroom images so tenants can preview the house with confidence.</p>
                </div>

                <div class="full form-actions">
                    <button type="submit" class="btn-brand"><i class="fas fa-circle-plus"></i> <?= htmlspecialchars($lang['add_house'] ?? 'Add House') ?></button>
                    <a href="dashboard.php" class="btn-brand-outline"><i class="fas fa-arrow-left"></i> <?= htmlspecialchars($lang['go_back_dashboard'] ?? 'Back to Dashboard') ?></a>
                </div>
            </div>
        </form>

        <aside class="summary-stack">
            <section class="section-card side-card">
                <div class="section-head">
                    <div>
                        <h2>Before You Publish</h2>
                        <p class="mini-note">Quick reminders that help your listing match the newer house pages.</p>
                    </div>
                </div>
                <div class="summary-stack">
                    <div class="summary-item"><strong>Clear title</strong><span class="helper-note">Use a short name tenants can remember and search easily.</span></div>
                    <div class="summary-item"><strong>Accurate map</strong><span class="helper-note">Pin the exact property location for easier visits and better trust.</span></div>
                    <div class="summary-item"><strong>Strong images</strong><span class="helper-note">Bright and complete photos make the house cards look much better.</span></div>
                    <div class="summary-item"><strong>Right rental type</strong><span class="helper-note">Choose full house or per-room to match how rental applications should work.</span></div>
                </div>
            </section>

            <section class="section-card side-card">
                <div class="section-head">
                    <div>
                        <h2>What Happens Next</h2>
                        <p class="mini-note">After saving, the listing becomes part of your house workflow.</p>
                    </div>
                </div>
                <div class="summary-stack">
                    <div class="summary-item"><strong>1. Preview it</strong><span class="helper-note">Open the public house view and check how the description and gallery feel.</span></div>
                    <div class="summary-item"><strong>2. Track requests</strong><span class="helper-note">Pending rental applications will show up in your landlord application screens.</span></div>
                    <div class="summary-item"><strong>3. Refine later</strong><span class="helper-note">You can come back to edit photos, map location, and pricing anytime.</span></div>
                </div>
            </section>
        </aside>
    </section>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const latInput = document.getElementById('lat');
    const lngInput = document.getElementById('lng');
    const rentalType = document.getElementById('rentalType');
    const fullFields = document.getElementById('fullFields');
    const roomFields = document.getElementById('roomFields');

    const ROOM_STATUS_OPTIONS_HTML = <?= json_encode($room_status_options_html) ?>;

    rentalType.addEventListener('change', function() {
        if (this.value === 'room') {
            fullFields.style.display = 'none';
            roomFields.style.display = 'grid';
        } else {
            fullFields.style.display = 'block';
            roomFields.style.display = 'none';
        }
    });

    window.addRoom = function() {
        const container = document.getElementById('roomsContainer');
        const index = container.children.length;
        container.insertAdjacentHTML('beforeend', `
            <div class="room-group">
                <div class="room-group-grid">
                    <div>
                        <label class="form-label">Room Name</label>
                        <input class="form-control" type="text" name="rooms[${index}][room_name]" placeholder="Room Name" required>
                    </div>
                    <div>
                        <label class="form-label">Price (TZS)</label>
                        <input class="form-control" type="number" name="rooms[${index}][price]" placeholder="Price (TZS)" step="0.01" min="0" required>
                    </div>
                    <div>
                        <label class="form-label">Status</label>
                        <select class="form-select" name="rooms[${index}][status_id]">
                            ${ROOM_STATUS_OPTIONS_HTML}
                        </select>
                    </div>
                </div>
            </div>
        `);
    };

    <?php if (!empty($_POST['rooms']) && is_array($_POST['rooms'])): ?>
    (function restoreRooms() {
        const data = <?= json_encode($_POST['rooms']) ?>;
        for (let i = 0; i < data.length; i++) {
            addRoom();
            const group = document.querySelectorAll('#roomsContainer .room-group')[i];
            if (!group) continue;
            const rn = group.querySelector(`input[name="rooms[${i}][room_name]"]`);
            const rp = group.querySelector(`input[name="rooms[${i}][price]"]`);
            const rs = group.querySelector(`select[name="rooms[${i}][status_id]"]`);
            if (rn) rn.value = (data[i].room_name || '');
            if (rp) rp.value = (data[i].price || '');
            if (rs && data[i].status_id) rs.value = data[i].status_id;
        }
    })();
    <?php endif; ?>

    function parseCoord(value, fallback) {
        const n = parseFloat(value);
        return isNaN(n) ? fallback : n;
    }

    const defaultLat = parseCoord(latInput.value, -6.7924);
    const defaultLng = parseCoord(lngInput.value, 39.2083);

    const map = L.map('map').setView([defaultLat, defaultLng], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const marker = L.marker([defaultLat, defaultLng], { draggable: true }).addTo(map);

    map.on('click', e => {
        marker.setLatLng(e.latlng);
        latInput.value = e.latlng.lat.toFixed(6);
        lngInput.value = e.latlng.lng.toFixed(6);
    });

    marker.on('dragend', () => {
        const pos = marker.getLatLng();
        latInput.value = pos.lat.toFixed(6);
        lngInput.value = pos.lng.toFixed(6);
    });

    function syncMap() {
        const la = parseCoord(latInput.value, null);
        const lo = parseCoord(lngInput.value, null);
        if (la !== null && lo !== null) {
            const newLatLng = L.latLng(la, lo);
            marker.setLatLng(newLatLng);
            map.setView(newLatLng, map.getZoom());
        }
    }

    latInput.addEventListener('change', syncMap);
    lngInput.addEventListener('change', syncMap);

    window.detectMyLocation = function() {
        if (!navigator.geolocation) {
            alert('Geolocation is not supported by your browser.');
            return;
        }
        navigator.geolocation.getCurrentPosition(
            function(position) {
                const lat = position.coords.latitude;
                const lng = position.coords.longitude;
                map.setView([lat, lng], 15);
                marker.setLatLng([lat, lng]);
                latInput.value = lat.toFixed(6);
                lngInput.value = lng.toFixed(6);
            },
            function() {
                alert('Failed to get your location.');
            }
        );
    };
});
</script>
<?php include 'footer.php'; ?>
