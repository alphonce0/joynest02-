<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/notification_helper.php';
include 'lang_loader.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    header('Location: login.php');
    exit;
}

$statuses = [];
$statusQuery = $conn->query("SELECT id, status_name FROM house_statuses");
if ($statusQuery) {
    while ($statusRow = $statusQuery->fetch_assoc()) {
        $statuses[$statusRow['status_name']] = (int) $statusRow['id'];
    }
}
$available_status_id = $statuses['Available'] ?? 0;
$booked_status_id = $statuses['Booked'] ?? 0;
$unavailable_status_id = $statuses['Unavailable'] ?? 0;

$landlord_id = (int) $_SESSION['user']['id'];
$house_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($house_id <= 0) {
    exit($lang['no_house_selected'] ?? 'No house selected.');
}

$houseStmt = $conn->prepare(
    "SELECT h.id, h.title, h.location, h.rental_type, h.created_at, h.updated_at,
            hd.description, hd.price, hd.duration_type,
            hl.latitude, hl.longitude,
            hs.status_name,
            (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id) AS booking_count,
            (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id AND b.status = 'pending') AS pending_count,
            (SELECT COUNT(DISTINCT b.tenant_id) FROM bookings b WHERE b.house_id = h.id AND b.tenant_id IS NOT NULL) AS tenant_count
     FROM houses h
     LEFT JOIN house_details hd ON hd.house_id = h.id
     LEFT JOIN house_locations hl ON hl.house_id = h.id
     LEFT JOIN house_statuses hs ON hs.id = h.status_id
     WHERE h.id = ? AND h.owner_id = ?"
);
$houseStmt->bind_param('ii', $house_id, $landlord_id);
$houseStmt->execute();
$house = $houseStmt->get_result()->fetch_assoc();
$houseStmt->close();

if (!$house) {
    exit($lang['house_not_found_or_not_yours'] ?? 'House not found or not yours.');
}

$roomsStmt = $conn->prepare('SELECT id, room_name, price, status_id FROM rooms WHERE house_id = ? ORDER BY id ASC');
$roomsStmt->bind_param('i', $house_id);
$roomsStmt->execute();
$houseRooms = $roomsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$roomsStmt->close();

$alert = '';
$alertType = 'success';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_image_id'])) {
    if (!joynestVerifyCsrf($_POST['csrf'] ?? null)) {
        $alert = $lang['invalid_csrf'] ?? 'Invalid request token.';
        $alertType = 'danger';
    } else {
        $img_id = (int) $_POST['delete_image_id'];
        $getPath = $conn->prepare('SELECT image_url FROM house_images WHERE id = ? AND house_id = ?');
        $getPath->bind_param('ii', $img_id, $house_id);
        $getPath->execute();
        $getPath->bind_result($imgPath);
        $getPath->fetch();
        $getPath->close();

        if (!empty($imgPath)) {
            $absolutePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imgPath);
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }
        }

        $delStmt = $conn->prepare('DELETE FROM house_images WHERE id = ? AND house_id = ?');
        $delStmt->bind_param('ii', $img_id, $house_id);
        $delStmt->execute();
        $delStmt->close();

        $alert = $lang['image_deleted_success'] ?? 'Image deleted successfully.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['title'])) {
    if (!joynestVerifyCsrf($_POST['csrf'] ?? null)) {
        $alert = $lang['invalid_csrf'] ?? 'Invalid request token.';
        $alertType = 'danger';
    } else {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = (float) ($_POST['price'] ?? 0);
        $location = trim($_POST['location'] ?? '');
        $duration_type = $_POST['duration_type'] ?? 'monthly';
        $latitude = trim((string) ($_POST['latitude'] ?? ''));
        $longitude = trim((string) ($_POST['longitude'] ?? ''));

        if ($title === '' || $description === '' || $location === '') {
            $errors[] = 'Title, location, and description are required.';
        }
        if (!in_array($duration_type, ['daily', 'monthly', 'yearly'], true)) {
            $errors[] = 'Invalid duration selected.';
        }
        if ($house['rental_type'] === 'full' && $price <= 0) {
            $errors[] = 'Price must be greater than zero.';
        }
        $submittedRooms = $_POST['rooms'] ?? [];
        if ($house['rental_type'] === 'room') {
            $validRoomCount = 0;
            foreach ($submittedRooms as $room) {
                $roomName = trim((string) ($room['room_name'] ?? ''));
                $roomPrice = (float) ($room['price'] ?? 0);
                if ($roomName !== '' && $roomPrice > 0) {
                    $validRoomCount++;
                }
            }
            if ($validRoomCount === 0) {
                $errors[] = 'Add at least one room option for room-based rentals.';
            }
        }
        if ($latitude !== '' && !is_numeric($latitude)) {
            $errors[] = 'Latitude must be a valid number.';
        }
        if ($longitude !== '' && !is_numeric($longitude)) {
            $errors[] = 'Longitude must be a valid number.';
        }

        if (!$errors) {
            $updateHouse = $conn->prepare('UPDATE houses SET title = ?, location = ? WHERE id = ? AND owner_id = ?');
            $updateHouse->bind_param('ssii', $title, $location, $house_id, $landlord_id);
            $updateHouse->execute();
            $updateHouse->close();

            $detailPrice = $price;
            if ($house['rental_type'] === 'room') {
                $detailPrice = 0;
                foreach ($submittedRooms as $room) {
                    $roomName = trim((string) ($room['room_name'] ?? ''));
                    $roomPrice = (float) ($room['price'] ?? 0);
                    if ($roomName !== '' && $roomPrice > 0 && ($detailPrice == 0 || $roomPrice < $detailPrice)) {
                        $detailPrice = $roomPrice;
                    }
                }
            }

            $updateDetails = $conn->prepare('UPDATE house_details SET description = ?, price = ?, duration_type = ? WHERE house_id = ?');
            $updateDetails->bind_param('sdsi', $description, $detailPrice, $duration_type, $house_id);
            $updateDetails->execute();
            $updateDetails->close();

            if ($house['rental_type'] === 'room') {
                $existingRoomIds = [];
                foreach ($houseRooms as $existingRoom) {
                    $existingRoomIds[] = (int) $existingRoom['id'];
                }
                $keptRoomIds = [];

                foreach ($submittedRooms as $room) {
                    $roomId = (int) ($room['id'] ?? 0);
                    $roomName = trim((string) ($room['room_name'] ?? ''));
                    $roomPrice = (float) ($room['price'] ?? 0);
                    $roomStatusId = (int) ($room['status_id'] ?? $available_status_id);
                    if (!in_array($roomStatusId, [$available_status_id, $booked_status_id, $unavailable_status_id], true)) {
                        $roomStatusId = $available_status_id;
                    }
                    if ($roomName === '' || $roomPrice <= 0) {
                        continue;
                    }

                    if ($roomId > 0) {
                        $updateRoom = $conn->prepare('UPDATE rooms SET room_name = ?, price = ?, status_id = ? WHERE id = ? AND house_id = ?');
                        $updateRoom->bind_param('sdiii', $roomName, $roomPrice, $roomStatusId, $roomId, $house_id);
                        $updateRoom->execute();
                        $updateRoom->close();
                        $keptRoomIds[] = $roomId;
                    } else {
                        $insertRoom = $conn->prepare('INSERT INTO rooms (house_id, room_name, price, status_id) VALUES (?, ?, ?, ?)');
                        $insertRoom->bind_param('isdi', $house_id, $roomName, $roomPrice, $roomStatusId);
                        $insertRoom->execute();
                        $newRoomId = (int) $insertRoom->insert_id;
                        $insertRoom->close();
                        $keptRoomIds[] = $newRoomId;
                    }
                }

                foreach ($existingRoomIds as $existingRoomId) {
                    if (!in_array($existingRoomId, $keptRoomIds, true)) {
                        $deleteRoom = $conn->prepare('DELETE FROM rooms WHERE id = ? AND house_id = ?');
                        $deleteRoom->bind_param('ii', $existingRoomId, $house_id);
                        $deleteRoom->execute();
                        $deleteRoom->close();
                    }
                }

                foreach ($keptRoomIds as $keptRoomId) {
                    syncRoomAvailability($conn, $keptRoomId);
                }
                syncHouseAvailability($conn, $house_id);
            }

            if ($latitude !== '' && $longitude !== '') {
                $checkLoc = $conn->prepare('SELECT id FROM house_locations WHERE house_id = ?');
                $checkLoc->bind_param('i', $house_id);
                $checkLoc->execute();
                $existingLoc = $checkLoc->get_result()->fetch_assoc();
                $checkLoc->close();

                if ($existingLoc) {
                    $locStmt = $conn->prepare('UPDATE house_locations SET latitude = ?, longitude = ? WHERE house_id = ?');
                    $locStmt->bind_param('ddi', $latitude, $longitude, $house_id);
                } else {
                    $locStmt = $conn->prepare('INSERT INTO house_locations (latitude, longitude, house_id) VALUES (?, ?, ?)');
                    $locStmt->bind_param('ddi', $latitude, $longitude, $house_id);
                }
                $locStmt->execute();
                $locStmt->close();
            }

            if (!empty($_FILES['images']['name'][0])) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $insertImg = $conn->prepare('INSERT INTO house_images (house_id, image_url) VALUES (?, ?)');

                foreach ($_FILES['images']['name'] as $idx => $name) {
                    if (($_FILES['images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        $errors[] = $name . ': upload failed.';
                        continue;
                    }

                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowed, true)) {
                        $errors[] = $name . ': invalid image type.';
                        continue;
                    }

                    $newName = 'uploads/' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $dest = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $newName);

                    if (move_uploaded_file($_FILES['images']['tmp_name'][$idx], $dest)) {
                        $insertImg->bind_param('is', $house_id, $newName);
                        $insertImg->execute();
                    } else {
                        $errors[] = $name . ': failed to save image.';
                    }
                }
                $insertImg->close();
            }

            $alert = $errors ? 'House updated, but some images could not be saved.' : ($lang['house_updated'] ?? 'House updated successfully.');
            $alertType = $errors ? 'warning' : 'success';

            $refreshStmt = $conn->prepare(
                "SELECT h.id, h.title, h.location, h.rental_type, h.created_at, h.updated_at,
                        hd.description, hd.price, hd.duration_type,
                        hl.latitude, hl.longitude,
                        hs.status_name,
                        (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id) AS booking_count,
                        (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id AND b.status = 'pending') AS pending_count,
                        (SELECT COUNT(DISTINCT b.tenant_id) FROM bookings b WHERE b.house_id = h.id AND b.tenant_id IS NOT NULL) AS tenant_count
                 FROM houses h
                 LEFT JOIN house_details hd ON hd.house_id = h.id
                 LEFT JOIN house_locations hl ON hl.house_id = h.id
                 LEFT JOIN house_statuses hs ON hs.id = h.status_id
                 WHERE h.id = ? AND h.owner_id = ?"
            );
            $refreshStmt->bind_param('ii', $house_id, $landlord_id);
            $refreshStmt->execute();
            $house = $refreshStmt->get_result()->fetch_assoc();
            $refreshStmt->close();

            $roomsStmt = $conn->prepare('SELECT id, room_name, price, status_id FROM rooms WHERE house_id = ? ORDER BY id ASC');
            $roomsStmt->bind_param('i', $house_id);
            $roomsStmt->execute();
            $houseRooms = $roomsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $roomsStmt->close();
        } else {
            $alert = 'Please correct the highlighted details and try again.';
            $alertType = 'danger';
        }
    }
}

$imgStmt = $conn->prepare('SELECT id, image_url FROM house_images WHERE house_id = ? ORDER BY id DESC');
$imgStmt->bind_param('i', $house_id);
$imgStmt->execute();
$existingImgs = $imgStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$imgStmt->close();

$room_status_options_html = '';
foreach (['Available', 'Booked', 'Unavailable'] as $statusName) {
    if (isset($statuses[$statusName])) {
        $sid = (int) $statuses[$statusName];
        $room_status_options_html .= '<option value="' . $sid . '">' . htmlspecialchars($statusName) . '</option>';
    }
}

$page_title = 'Edit House';
include 'header.php';
?>
<style>
.edit-shell{display:grid;gap:22px}.edit-grid{display:grid;grid-template-columns:minmax(0,1.2fr) 330px;gap:22px}.form-card,.side-card{padding:24px}.field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.field-grid .full{grid-column:1/-1}.form-label{display:block;margin:0 0 8px;font-weight:800;color:var(--shell-text)}.form-control,.form-select,.form-textarea{width:100%;min-height:52px;padding:14px 16px;border-radius:16px;border:1px solid var(--shell-line);background:var(--shell-card-strong);color:var(--shell-text)}.form-textarea{min-height:150px;resize:vertical}.summary-stack{display:grid;gap:14px}.summary-item{padding:18px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.summary-item strong{display:block;font-family:'Sora',sans-serif;font-size:1.4rem}.gallery-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px}.gallery-card{overflow:hidden;border-radius:22px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.gallery-card img{width:100%;height:170px;object-fit:cover;display:block}.gallery-card form{padding:14px}.helper-note{color:var(--shell-muted);line-height:1.65}.map-preview{padding:16px;border-radius:18px;background:linear-gradient(135deg,var(--shell-brand-soft),transparent);border:1px solid var(--shell-line)}@media (max-width:980px){.edit-grid,.field-grid{grid-template-columns:1fr}}
.rooms-panel{display:grid;gap:14px}.room-group{padding:16px;border-radius:18px;border:1px solid var(--shell-line);background:var(--shell-card-strong)}.room-group-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
</style>
<div class="page-shell edit-shell">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-pen-ruler"></i> Landlord editing studio</span>
    <h2 class="hero-title">Keep your house details clear, attractive, and ready for tenants.</h2>
    <p class="hero-text">Update the main information, refresh the location, improve the description, and manage the preview gallery from one place.</p>
    <div class="hero-actions">
      <a class="btn-brand" href="view_house.php?id=<?= (int) $house_id ?>"><i class="fas fa-eye"></i> Preview House</a>
      <a class="btn-brand-outline" href="landlord_bookings.php?house_id=<?= (int) $house_id ?>"><i class="fas fa-users"></i> Manage Tenants</a>
      <a class="btn-brand-outline" href="my_houses.php"><i class="fas fa-arrow-left"></i> Back to My Houses</a>
    </div>
  </section>

  <?php if ($alert): ?>
    <div class="alert alert-<?= htmlspecialchars($alertType) ?>" style="margin:0; border-radius:18px;"><?= htmlspecialchars($alert) ?></div>
  <?php endif; ?>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert-danger" style="margin:0; border-radius:18px;"><?= htmlspecialchars($e) ?></div>
  <?php endforeach; ?>

  <section class="edit-grid">
    <form class="section-card form-card" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
      <div class="section-head">
        <div>
          <h2>House Information</h2>
          <p class="mini-note">Make the preview stronger so tenants understand the home quickly.</p>
        </div>
        <span class="status-pill"><?= htmlspecialchars(strcasecmp((string) ($house['status_name'] ?? ''), 'Booked') === 0 ? 'Occupied' : ($house['status_name'] ?? 'Available')) ?></span>
      </div>

      <div class="field-grid">
        <div class="full">
          <label class="form-label" for="title">House title</label>
          <input class="form-control" id="title" name="title" required value="<?= htmlspecialchars((string) ($house['title'] ?? '')) ?>">
        </div>
        <div class="full">
          <label class="form-label" for="location">Location</label>
          <input class="form-control" id="location" name="location" required value="<?= htmlspecialchars((string) ($house['location'] ?? '')) ?>">
        </div>
        <div>
          <label class="form-label" for="price">Price (TZS)</label>
          <input class="form-control" id="price" type="number" step="0.01" min="0" name="price" value="<?= htmlspecialchars((string) ($house['price'] ?? '0')) ?>">
        </div>
        <div>
          <label class="form-label" for="duration_type">Billing period</label>
          <select class="form-select" id="duration_type" name="duration_type">
            <option value="daily" <?= ($house['duration_type'] ?? '') === 'daily' ? 'selected' : '' ?>>Daily</option>
            <option value="monthly" <?= ($house['duration_type'] ?? '') === 'monthly' ? 'selected' : '' ?>>Monthly</option>
            <option value="yearly" <?= ($house['duration_type'] ?? '') === 'yearly' ? 'selected' : '' ?>>Yearly</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="latitude">Latitude</label>
          <input class="form-control" id="latitude" name="latitude" value="<?= htmlspecialchars((string) ($house['latitude'] ?? '')) ?>">
        </div>
        <div>
          <label class="form-label" for="longitude">Longitude</label>
          <input class="form-control" id="longitude" name="longitude" value="<?= htmlspecialchars((string) ($house['longitude'] ?? '')) ?>">
        </div>
        <div class="full">
          <label class="form-label" for="description">Description</label>
          <textarea class="form-textarea" id="description" name="description" required><?= htmlspecialchars((string) ($house['description'] ?? '')) ?></textarea>
        </div>
        <div class="full">
          <label class="form-label" for="images">Add more photos</label>
          <input class="form-control" id="images" type="file" name="images[]" accept=".jpg,.jpeg,.png,.gif,.webp" multiple>
          <p class="helper-note" style="margin:10px 0 0;">Add clear front, interior, kitchen, and bathroom images so tenants can trust the listing before they apply.</p>
        </div>
        <?php if (($house['rental_type'] ?? 'full') === 'room'): ?>
          <div class="full rooms-panel">
            <div class="section-head">
              <div>
                <h2>Room Options</h2>
                <p class="mini-note">Keep room names, prices, and availability choices up to date for this listing.</p>
              </div>
            </div>
            <div id="roomsContainer" class="rooms-panel">
              <?php foreach ($houseRooms as $index => $room): ?>
                <div class="room-group">
                  <input type="hidden" name="rooms[<?= $index ?>][id]" value="<?= (int) $room['id'] ?>">
                  <div class="room-group-grid">
                    <div>
                      <label class="form-label">Room Name</label>
                      <input class="form-control" type="text" name="rooms[<?= $index ?>][room_name]" value="<?= htmlspecialchars($room['room_name']) ?>" required>
                    </div>
                    <div>
                      <label class="form-label">Price (TZS)</label>
                      <input class="form-control" type="number" name="rooms[<?= $index ?>][price]" value="<?= htmlspecialchars((string) $room['price']) ?>" step="0.01" min="0" required>
                    </div>
                    <div>
                      <label class="form-label">Status</label>
                      <select class="form-select" name="rooms[<?= $index ?>][status_id]">
                        <?php foreach (['Available', 'Booked', 'Unavailable'] as $statusName): ?>
                          <?php if (isset($statuses[$statusName])): ?>
                            <option value="<?= (int) $statuses[$statusName] ?>" <?= (int) $room['status_id'] === (int) $statuses[$statusName] ? 'selected' : '' ?>><?= htmlspecialchars($statusName === 'Booked' ? 'Occupied' : $statusName) ?></option>
                          <?php endif; ?>
                        <?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="form-actions">
              <button type="button" class="btn-brand-outline" onclick="addRoomToEdit()"><i class="fas fa-plus"></i> Add Room</button>
            </div>
          </div>
        <?php endif; ?>
        <div class="full">
          <button class="btn-brand" type="submit"><i class="fas fa-floppy-disk"></i> Save Changes</button>
        </div>
      </div>
    </form>

    <aside class="summary-stack">
      <section class="section-card side-card">
        <div class="section-head">
          <div>
            <h2>House Summary</h2>
            <p class="mini-note">Quick status for landlord operations.</p>
          </div>
        </div>
        <div class="summary-stack">
          <div class="summary-item"><strong><?= (int) ($house['booking_count'] ?? 0) ?></strong><span>Total applications</span></div>
          <div class="summary-item"><strong><?= (int) ($house['pending_count'] ?? 0) ?></strong><span>Pending requests</span></div>
          <div class="summary-item"><strong><?= (int) ($house['tenant_count'] ?? 0) ?></strong><span>Connected tenants</span></div>
          <div class="summary-item"><strong><?= htmlspecialchars(ucfirst((string) ($house['rental_type'] ?? 'full'))) ?></strong><span>Rental type</span></div>
        </div>
      </section>

      <section class="section-card side-card map-preview">
        <h2 style="margin-top:0; font-family:'Sora',sans-serif;">Location Snapshot</h2>
        <p class="helper-note">Set latitude and longitude so the live map can drop the marker correctly and help tenants find the property faster.</p>
        <div class="mini-note">Lat: <?= htmlspecialchars((string) ($house['latitude'] ?? 'Not set')) ?></div>
        <div class="mini-note">Lng: <?= htmlspecialchars((string) ($house['longitude'] ?? 'Not set')) ?></div>
      </section>
    </aside>
  </section>

  <section class="section-card form-card">
    <div class="section-head">
      <div>
        <h2>Gallery Manager</h2>
        <p class="mini-note">Delete weak photos and keep the strongest preview images for your listing.</p>
      </div>
      <span class="info-pill"><?= count($existingImgs) ?> images</span>
    </div>

    <div class="gallery-grid">
      <?php if ($existingImgs): ?>
        <?php foreach ($existingImgs as $img): ?>
          <article class="gallery-card">
            <img src="<?= htmlspecialchars($img['image_url']) ?>" alt="House image">
            <form method="post" onsubmit="return confirm('Delete this image?');">
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
              <input type="hidden" name="delete_image_id" value="<?= (int) $img['id'] ?>">
              <button class="btn-brand-outline" type="submit"><i class="fas fa-trash"></i> Remove Image</button>
            </form>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="summary-item">
          <strong>No images yet</strong>
          <span class="helper-note">Upload photos above so tenants can preview this house properly before contacting you.</span>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>
<?php if (($house['rental_type'] ?? 'full') === 'room'): ?>
<script>
const EDIT_ROOM_STATUS_OPTIONS_HTML = <?= json_encode($room_status_options_html) ?>;
function addRoomToEdit() {
  const container = document.getElementById('roomsContainer');
  const index = container.children.length;
  container.insertAdjacentHTML('beforeend', `
    <div class="room-group">
      <div class="room-group-grid">
        <div>
          <label class="form-label">Room Name</label>
          <input class="form-control" type="text" name="rooms[${index}][room_name]" required>
        </div>
        <div>
          <label class="form-label">Price (TZS)</label>
          <input class="form-control" type="number" name="rooms[${index}][price]" step="0.01" min="0" required>
        </div>
        <div>
          <label class="form-label">Status</label>
          <select class="form-select" name="rooms[${index}][status_id]">${EDIT_ROOM_STATUS_OPTIONS_HTML}</select>
        </div>
      </div>
    </div>
  `);
}
</script>
<?php endif; ?>
<?php include 'footer.php'; ?>

