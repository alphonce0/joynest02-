<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
include 'lang_loader.php';
require_once 'includes/rental_application_helper.php';

rentalApplicationEnsureSchema($conn);

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('Invalid house ID.');
}
$house_id = (int) $_GET['id'];

$house_stmt = $conn->prepare("SELECT h.*, hd.description, hd.price, hd.duration_type, hs.status_name, u.name AS owner_name, u.phone AS owner_phone, u.id AS owner_id, up.payment_account_name, up.mpesa_number, up.tigo_pesa_number, up.airtel_money_number, up.bank_name, up.bank_account_name, up.bank_account_number FROM houses h JOIN house_details hd ON h.id = hd.house_id JOIN users u ON h.owner_id = u.id JOIN house_statuses hs ON h.status_id = hs.id LEFT JOIN user_profiles up ON up.user_id = u.id WHERE h.id = ? LIMIT 1");
$house_stmt->bind_param('i', $house_id);
$house_stmt->execute();
$house = $house_stmt->get_result()->fetch_assoc();
$house_stmt->close();
if (!$house) {
    exit('House not found.');
}

$page_title = $house['title'] . ' - JoyNest';
$current_user = $_SESSION['user'] ?? null;
$user_id = (int) ($current_user['id'] ?? 0);
$user_type = $current_user['user_type'] ?? 'guest';
$is_tenant = $user_type === 'tenant';
$is_owner = $user_type === 'landlord' && $user_id === (int) $house['owner_id'];
$is_admin = $user_type === 'admin';
$is_booked = strtolower((string) $house['status_name']) === 'booked';

$imagesStmt = $conn->prepare('SELECT image_url FROM house_images WHERE house_id = ? ORDER BY id ASC');
$imagesStmt->bind_param('i', $house_id);
$imagesStmt->execute();
$imagesResult = $imagesStmt->get_result();
$galleryImages = [];
while ($img = $imagesResult->fetch_assoc()) {
    $galleryImages[] = $img['image_url'];
}
$imagesStmt->close();
if (!$galleryImages) {
    $galleryImages[] = 'uploads/sample6.jpg';
}

$locStmt = $conn->prepare('SELECT latitude, longitude FROM house_locations WHERE house_id = ? LIMIT 1');
$locStmt->bind_param('i', $house_id);
$locStmt->execute();
$location = $locStmt->get_result()->fetch_assoc();
$locStmt->close();

$rooms = [];
$availableRoomCount = 0;
if ($house['rental_type'] === 'room') {
    $roomsStmt = $conn->prepare('SELECT r.*, hs.status_name FROM rooms r JOIN house_statuses hs ON r.status_id = hs.id WHERE r.house_id = ? ORDER BY r.id ASC');
    $roomsStmt->bind_param('i', $house_id);
    $roomsStmt->execute();
    $roomsResult = $roomsStmt->get_result();
    while ($room = $roomsResult->fetch_assoc()) {
        $rooms[] = $room;
        if (strtolower((string) ($room['status_name'] ?? '')) === 'available') {
            $availableRoomCount++;
        }
    }
    $roomsStmt->close();
}

$reviewsStmt = $conn->prepare('SELECT r.*, u.name FROM house_reviews r JOIN users u ON u.id = r.user_id WHERE r.house_id = ? ORDER BY r.created_at DESC');
$reviewsStmt->bind_param('i', $house_id);
$reviewsStmt->execute();
$reviewsResult = $reviewsStmt->get_result();
$reviews = $reviewsResult ? $reviewsResult->fetch_all(MYSQLI_ASSOC) : [];
$reviewsStmt->close();

$avgStmt = $conn->prepare('SELECT AVG(rating) AS avg_rating, COUNT(*) AS total_reviews FROM house_reviews WHERE house_id = ?');
$avgStmt->bind_param('i', $house_id);
$avgStmt->execute();
$avgData = $avgStmt->get_result()->fetch_assoc();
$averageRating = $avgData['avg_rating'] ? round((float) $avgData['avg_rating'], 1) : 0;
$totalReviews = (int) ($avgData['total_reviews'] ?? 0);
$avgStmt->close();

$wishExists = false;
if ($is_tenant) {
    $wishStmt = $conn->prepare('SELECT id FROM wishlist WHERE user_id = ? AND house_id = ? LIMIT 1');
    $wishStmt->bind_param('ii', $user_id, $house_id);
    $wishStmt->execute();
    $wishExists = $wishStmt->get_result()->num_rows > 0;
    $wishStmt->close();
}

$bookings = [];
$calendarStmt = $conn->prepare("SELECT b.id, b.room_id, b.start_date, b.end_date, u.name AS tenant_name FROM bookings b LEFT JOIN users u ON u.id = COALESCE(b.user_id, b.tenant_id) WHERE b.house_id = ? AND b.start_date IS NOT NULL AND b.end_date IS NOT NULL");
$calendarStmt->bind_param('i', $house_id);
$calendarStmt->execute();
$res = $calendarStmt->get_result();
while ($row = $res->fetch_assoc()) {
    $bookings[] = [
        'title' => $row['room_id'] ? 'Room rental - ' . ($row['tenant_name'] ?: 'Guest') : 'House rental - ' . ($row['tenant_name'] ?: 'Guest'),
        'start' => $row['start_date'],
        'end' => date('Y-m-d', strtotime($row['end_date'] . ' +1 day')),
        'display' => 'background',
        'color' => '#f58a07',
    ];
}
$calendarStmt->close();

$statusName = strtolower((string) $house['status_name']);
$statusClass = $statusName === 'available' ? 'is-available' : ($statusName === 'booked' ? 'is-booked' : 'is-unavailable');
$displayStatus = $statusName === 'booked' ? 'Occupied' : (string) $house['status_name'];
if ($house['rental_type'] === 'room') {
    $displayStatus = $availableRoomCount > 0 ? 'Rooms Available' : 'Fully Occupied';
    $statusClass = $availableRoomCount > 0 ? 'is-available' : 'is-booked';
}

include 'header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/main.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
.house-view{display:grid;gap:22px}.house-layout{display:grid;grid-template-columns:minmax(0,1.35fr) 360px;gap:22px}.primary-stack{display:grid;gap:22px}.detail-card,.booking-card{padding:24px}.slideshow-shell{display:grid;gap:14px}.slideshow-stage{position:relative;overflow:hidden;border-radius:28px;background:var(--shell-card-strong);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.slide-image{width:100%;height:460px;object-fit:cover;display:block;cursor:pointer}.slide-nav{position:absolute;top:50%;transform:translateY(-50%);width:50px;height:50px;border:none;border-radius:999px;background:rgba(12,16,24,.45);color:#fff;display:inline-flex;align-items:center;justify-content:center;z-index:2}.slide-nav.prev{left:18px}.slide-nav.next{right:18px}.slide-counter{position:absolute;left:18px;bottom:18px;padding:8px 12px;border-radius:999px;background:rgba(12,16,24,.55);color:#fff;font-weight:800;font-size:.82rem}.slide-open{position:absolute;right:18px;bottom:18px;padding:10px 14px;border:none;border-radius:999px;background:rgba(255,255,255,.92);color:#111;font-weight:800}.thumb-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(96px,1fr));gap:12px}.thumb-btn{padding:0;border:none;background:none}.thumb-btn img{width:100%;height:88px;object-fit:cover;border-radius:16px;border:2px solid transparent;display:block}.thumb-btn.active img{border-color:var(--shell-brand)}.property-head{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;flex-wrap:wrap}.property-head h2{margin:0;font-family:'Sora',sans-serif;font-size:clamp(1.6rem,3vw,2.4rem)}.status-pill{display:inline-flex;align-items:center;padding:8px 13px;border-radius:999px;font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em}.status-pill.is-available{background:rgba(41,132,90,.12);color:#25684b}.status-pill.is-booked{background:rgba(195,110,34,.14);color:#b56317}.status-pill.is-unavailable{background:rgba(195,62,62,.12);color:#9f2f2f}.property-meta{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0}.meta-chip{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand-2);font-weight:800}.property-copy{color:var(--shell-muted);line-height:1.8}.property-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-top:16px}.fact-card{padding:16px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.fact-card small{display:block;color:var(--shell-muted);font-weight:700;text-transform:uppercase;letter-spacing:.08em}.fact-card strong{display:block;margin-top:6px;font-family:'Sora',sans-serif;font-size:1.05rem}.owner-card{display:grid;grid-template-columns:auto 1fr;gap:14px;align-items:center;padding:18px;border-radius:22px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.owner-avatar{width:54px;height:54px;border-radius:18px;display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(135deg,var(--shell-brand),var(--shell-brand-2));color:#fff;font-size:1.2rem}.owner-card p{margin:4px 0 0;color:var(--shell-muted)}#houseMap{height:300px;border-radius:24px;overflow:hidden;border:1px solid var(--shell-line)}.room-grid,.review-list{display:grid;gap:14px}.room-card,.review-card{padding:18px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.room-head{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.room-price{font-family:'Sora',sans-serif;font-size:1.15rem}.room-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}.rating-line{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.star-row{color:#f6a63c;letter-spacing:.08em;font-size:1rem}.review-card strong{display:block;font-family:'Outfit',sans-serif}.review-card time{display:block;color:var(--shell-muted);font-size:.88rem;margin-top:4px}.sticky-col{position:sticky;top:96px;display:grid;gap:16px;align-self:start}.price-block{font-family:'Sora',sans-serif;font-size:2rem}.price-subtitle{color:var(--shell-muted);margin-top:6px}.action-stack{display:grid;gap:12px;margin-top:18px}.action-stack form{margin:0}.sidebar-note{color:var(--shell-muted);line-height:1.7}.feature-list{display:grid;gap:10px;margin-top:14px}.feature-list span{display:flex;align-items:center;gap:10px;color:var(--shell-muted);font-weight:700}.lightbox{position:fixed;inset:0;background:rgba(7,10,15,.92);display:none;align-items:center;justify-content:center;padding:24px;z-index:1400}.lightbox.active{display:flex}.lightbox-content{position:relative;width:min(1100px,100%);display:grid;gap:14px}.lightbox img{width:100%;max-height:76vh;object-fit:contain;border-radius:22px;background:#111827}.lightbox-close,.lightbox-arrow{position:absolute;border:none;border-radius:999px;width:52px;height:52px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.14);color:#fff}.lightbox-close{top:16px;right:16px}.lightbox-arrow.prev{left:16px;top:50%;transform:translateY(-50%)}.lightbox-arrow.next{right:16px;top:50%;transform:translateY(-50%)}.lightbox-strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(80px,1fr));gap:10px}.lightbox-strip button{padding:0;border:none;background:none}.lightbox-strip img{height:72px;width:100%;object-fit:cover;border-radius:14px;border:2px solid transparent}.lightbox-strip button.active img{border-color:#fff}#calendar{min-height:360px}.calendar-note{margin-top:12px;color:var(--shell-muted)}@media (max-width:1024px){.house-layout{grid-template-columns:1fr}.sticky-col{position:static}.slide-image{height:340px}}@media (max-width:640px){.slide-nav{width:42px;height:42px}.slide-image{height:270px}.detail-card,.booking-card{padding:20px}}
</style>
<div class="page-shell house-view">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-house-chimney-window"></i> House preview</span>
    <h2 class="hero-title">See every part of this home before you request to rent.</h2>
    <p class="hero-text">Slide through images, check the map, review the landlord details, and understand the property clearly before sending your rental application.</p>
  </section>

  <div class="house-layout">
    <div class="primary-stack">
      <section class="section-card detail-card">
        <div class="slideshow-shell">
          <div class="slideshow-stage">
            <button class="slide-nav prev" type="button" onclick="changeSlide(-1)" aria-label="Previous image"><i class="fas fa-chevron-left"></i></button>
            <img id="mainSlideImage" class="slide-image" src="<?= htmlspecialchars($galleryImages[0]) ?>" alt="<?= htmlspecialchars($house['title']) ?>" onclick="openLightbox()">
            <button class="slide-nav next" type="button" onclick="changeSlide(1)" aria-label="Next image"><i class="fas fa-chevron-right"></i></button>
            <div class="slide-counter" id="slideCounter">1 / <?= count($galleryImages) ?></div>
            <button class="slide-open" type="button" onclick="openLightbox()"><i class="fas fa-expand"></i> Preview</button>
          </div>
          <div class="thumb-row" id="thumbRow">
            <?php foreach ($galleryImages as $index => $image): ?>
              <button class="thumb-btn<?= $index === 0 ? ' active' : '' ?>" type="button" onclick="goToSlide(<?= $index ?>)" aria-label="View image <?= $index + 1 ?>">
                <img src="<?= htmlspecialchars($image) ?>" alt="House image <?= $index + 1 ?>">
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <section class="section-card detail-card">
        <div class="property-head">
          <div>
            <span class="status-pill <?= $statusClass ?>"><?= htmlspecialchars($displayStatus) ?></span>
            <h2><?= htmlspecialchars($house['title']) ?></h2>
          </div>
          <div class="price-block"><?= number_format((float) $house['price']) ?> TZS</div>
        </div>
        <div class="property-meta">
          <span class="meta-chip"><i class="fas fa-location-dot"></i><?= htmlspecialchars($house['location']) ?></span>
          <span class="meta-chip"><i class="fas fa-clock"></i><?= htmlspecialchars($house['duration_type']) ?> billing</span>
          <span class="meta-chip"><i class="fas fa-building"></i><?= htmlspecialchars(ucfirst((string) $house['rental_type'])) ?> rental</span>
          <?php if ($house['rental_type'] === 'room'): ?><span class="meta-chip"><i class="fas fa-door-open"></i><?= $availableRoomCount ?> room(s) remaining</span><?php endif; ?>
          <span class="meta-chip"><i class="fas fa-star"></i><?= $averageRating ?>/5 rating</span>
        </div>
        <p class="property-copy"><?= nl2br(htmlspecialchars($house['description'])) ?></p>
        <div class="property-grid">
          <div class="fact-card"><small>Host</small><strong><?= htmlspecialchars($house['owner_name']) ?></strong></div>
          <div class="fact-card"><small>Contact</small><strong><?= htmlspecialchars($house['owner_phone']) ?></strong></div>
          <div class="fact-card"><small>Reviews</small><strong><?= $totalReviews ?> total review(s)</strong></div>
          <div class="fact-card"><small>Availability</small><strong><?= htmlspecialchars($displayStatus) ?></strong></div>
        </div>
      </section>

      <section class="section-card detail-card">
        <div class="owner-card">
          <div class="owner-avatar"><i class="fas fa-user"></i></div>
          <div>
            <strong style="font-family:'Sora',sans-serif;">Hosted by <?= htmlspecialchars($house['owner_name']) ?></strong>
            <p>Talk directly with the landlord to ask questions, confirm details, and move faster without intermediaries.</p>
          </div>
        </div>
      </section>

      <?php if ($location): ?>
      <section class="section-card detail-card">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">Location on map</h3>
        <p class="sidebar-note" style="margin-bottom:14px;">Use the map marker to understand where the property is located before visiting or applying.</p>
        <div id="houseMap"></div>
      </section>
      <?php endif; ?>

      <?php if ($rooms): ?>
      <section class="section-card detail-card">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">Available room options</h3>
        <p class="sidebar-note" style="margin:0 0 12px;"><?= $availableRoomCount > 0 ? $availableRoomCount . ' room(s) are still available for rent.' : 'All rooms in this property are currently occupied or under review.' ?></p>
        <div class="room-grid">
          <?php foreach ($rooms as $room): ?>
            <?php $roomStatus = strtolower((string) $room['status_name']); ?>
            <article class="room-card">
              <div class="room-head">
                <div>
                  <strong style="font-family:'Outfit',sans-serif;font-size:1.05rem;"><?= htmlspecialchars($room['room_name']) ?></strong>
                  <div class="sidebar-note">Status: <?= htmlspecialchars($room['status_name']) ?></div>
                </div>
                <div class="room-price"><?= number_format((float) $room['price']) ?> TZS</div>
              </div>
              <div class="room-actions">
                <?php if ($is_tenant && $roomStatus === 'available'): ?>
                  <form method="POST" action="book_house.php">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                    <input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>">
                    <textarea name="application_message" class="form-control" rows="3" style="margin-bottom:10px;" placeholder="Tell the landlord about yourself, move-in plan, or employment details (optional)."></textarea>
                    <button class="btn-brand" type="submit"><i class="fas fa-file-signature"></i>Request to Rent Room</button>
                  </form>
                <?php else: ?>
                  <button class="btn-brand-outline" type="button" disabled><?= $roomStatus === 'available' ? 'Tenant login required' : 'Not available now' ?></button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <section class="section-card detail-card">
        <div class="rating-line">
          <h3 style="margin:0;font-family:'Sora',sans-serif;">Reviews</h3>
          <span class="star-row"><?= str_repeat('?', (int) round($averageRating)) ?: '?????' ?></span>
          <span class="sidebar-note"><?= $averageRating ?>/5 from <?= $totalReviews ?> review(s)</span>
        </div>
        <div class="review-list" style="margin-top:16px;">
          <?php if ($reviews): ?>
            <?php foreach ($reviews as $rev): ?>
              <article class="review-card">
                <strong><?= htmlspecialchars($rev['name']) ?></strong>
                <time><?= htmlspecialchars(date('F j, Y', strtotime($rev['created_at']))) ?></time>
                <div class="star-row"><?= str_repeat('?', (int) $rev['rating']) ?><?= str_repeat('?', 5 - (int) $rev['rating']) ?></div>
                <div class="sidebar-note"><?= nl2br(htmlspecialchars($rev['review'])) ?></div>
              </article>
            <?php endforeach; ?>
          <?php else: ?>
            <article class="review-card">No reviews yet for this property.</article>
          <?php endif; ?>
        </div>
      </section>

      <?php if (!empty($bookings)): ?>
      <section class="section-card detail-card">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">Rental schedule</h3>
        <div id="calendar"></div>
        <p class="calendar-note">Highlighted dates already have active stays or approved lease periods so tenants can plan around availability more easily.</p>
      </section>
      <?php endif; ?>
    </div>

    <aside class="sticky-col">
      <section class="section-card booking-card">
        <div class="price-block"><?= number_format((float) $house['price']) ?> TZS</div>
        <div class="price-subtitle"><?= $house['rental_type'] === 'room' ? 'Starting room price' : htmlspecialchars($house['duration_type']) . ' rental price' ?></div>
        <div class="action-stack">
          <?php if ($house['rental_type'] === 'full' && $is_tenant && !$is_booked): ?>
            <form method="POST" action="book_house.php">
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
              <input type="hidden" name="house_id" value="<?= (int) $house['id'] ?>">
              <textarea name="application_message" class="form-control" rows="4" placeholder="Add a short rental application note for the landlord (optional)."></textarea>
              <button class="btn-brand" type="submit"><i class="fas fa-file-signature"></i>Request to Rent House</button>
            </form>
          <?php elseif ($is_booked && $house['rental_type'] === 'full'): ?>
            <button class="btn-brand-outline" type="button" disabled>Currently occupied</button>
          <?php elseif (!$is_tenant && !$is_owner && !$is_admin): ?>
            <a href="login.php" class="btn-brand"><i class="fas fa-right-to-bracket"></i>Login to continue</a>
          <?php endif; ?>
          <?php if ($house['rental_type'] === 'room'): ?>
            <div class="sidebar-note"><?= $availableRoomCount > 0 ? "This landlord posted the property as individual rooms. {$availableRoomCount} room(s) remain available, so select one of the room options below to apply for." : 'This landlord posted the property as individual rooms, but all rooms are occupied or under review right now.' ?></div>
          <?php endif; ?>

          <?php if ($is_tenant): ?>
            <a href="chat.php?house_id=<?= (int) $house['id'] ?>&user_id=<?= (int) $house['owner_id'] ?>" class="btn-brand-outline"><i class="fas fa-comments"></i>Message landlord</a>
            <form method="POST" action="wishlist_action.php">
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
              <input type="hidden" name="house_id" value="<?= (int) $house_id ?>">
              <?php if ($wishExists): ?>
                <button class="btn-brand-outline" name="remove" type="submit"><i class="fas fa-heart-crack"></i>Remove from wishlist</button>
              <?php else: ?>
                <button class="btn-brand-outline" name="add" type="submit"><i class="fas fa-heart"></i>Add to wishlist</button>
              <?php endif; ?>
            </form>
          <?php endif; ?>

          <?php if ($is_owner || $is_admin): ?>
            <a href="edit_house.php?id=<?= (int) $house_id ?>" class="btn-brand-outline"><i class="fas fa-pen"></i>Edit listing</a>
          <?php endif; ?>
          <a href="houses.php" class="btn-brand-outline"><i class="fas fa-arrow-left"></i>Back to houses</a>
        </div>
      </section>

      <?php if ($is_tenant && (!empty($house['mpesa_number']) || !empty($house['tigo_pesa_number']) || !empty($house['airtel_money_number']) || !empty($house['bank_name']) || !empty($house['bank_account_number']))): ?>
      <section class="section-card booking-card">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">Landlord Payment Details</h3>
        <div class="feature-list">
          <?php if (!empty($house['payment_account_name'])): ?><span><i class="fas fa-user-tag"></i>Receiver: <?= htmlspecialchars($house['payment_account_name']) ?></span><?php endif; ?>
          <?php if (!empty($house['mpesa_number'])): ?><span><i class="fas fa-mobile-screen"></i>M-Pesa: <?= htmlspecialchars($house['mpesa_number']) ?></span><?php endif; ?>
          <?php if (!empty($house['tigo_pesa_number'])): ?><span><i class="fas fa-mobile-screen-button"></i>Tigo Pesa: <?= htmlspecialchars($house['tigo_pesa_number']) ?></span><?php endif; ?>
          <?php if (!empty($house['airtel_money_number'])): ?><span><i class="fas fa-sim-card"></i>Airtel Money: <?= htmlspecialchars($house['airtel_money_number']) ?></span><?php endif; ?>
          <?php if (!empty($house['bank_name']) || !empty($house['bank_account_name']) || !empty($house['bank_account_number'])): ?>
            <span><i class="fas fa-building-columns"></i>Bank: <?= htmlspecialchars(trim(($house['bank_name'] ?: '') . (!empty($house['bank_account_name']) ? ' - ' . $house['bank_account_name'] : '') . (!empty($house['bank_account_number']) ? ' - ' . $house['bank_account_number'] : ''))) ?></span>
          <?php endif; ?>
        </div>
        <p class="sidebar-note" style="margin-top:12px;">These details help tenants confirm where manual rent payments should be sent before live direct-payment APIs are enabled.</p>
      </section>
      <?php endif; ?>

      <section class="section-card booking-card">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">Why this page works better</h3>
        <div class="feature-list">
          <span><i class="fas fa-images"></i>Clear slideshow and large image preview</span>
          <span><i class="fas fa-map-pin"></i>Visible location marker on the map</span>
          <span><i class="fas fa-calendar-days"></i>Rental schedule for availability context</span>
          <span><i class="fas fa-phone-volume"></i>Direct landlord contact without middlemen</span>
        </div>
      </section>
    </aside>
  </div>
</div>

<div class="lightbox" id="galleryLightbox" aria-hidden="true">
  <div class="lightbox-content">
    <button class="lightbox-close" type="button" onclick="closeLightbox()" aria-label="Close preview"><i class="fas fa-xmark"></i></button>
    <button class="lightbox-arrow prev" type="button" onclick="changeSlide(-1, true)" aria-label="Previous image"><i class="fas fa-chevron-left"></i></button>
    <img id="lightboxImage" src="<?= htmlspecialchars($galleryImages[0]) ?>" alt="<?= htmlspecialchars($house['title']) ?> preview">
    <button class="lightbox-arrow next" type="button" onclick="changeSlide(1, true)" aria-label="Next image"><i class="fas fa-chevron-right"></i></button>
    <div class="lightbox-strip" id="lightboxStrip">
      <?php foreach ($galleryImages as $index => $image): ?>
        <button class="<?= $index === 0 ? 'active' : '' ?>" type="button" onclick="goToSlide(<?= $index ?>, true)" aria-label="Open image <?= $index + 1 ?>">
          <img src="<?= htmlspecialchars($image) ?>" alt="Preview image <?= $index + 1 ?>">
        </button>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/main.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const galleryImages = <?= json_encode($galleryImages) ?>;
let currentSlide = 0;
const mainSlideImage = document.getElementById('mainSlideImage');
const lightboxImage = document.getElementById('lightboxImage');
const slideCounter = document.getElementById('slideCounter');
const thumbButtons = Array.from(document.querySelectorAll('#thumbRow .thumb-btn'));
const lightboxButtons = Array.from(document.querySelectorAll('#lightboxStrip button'));

function renderSlide() {
  if (mainSlideImage) {
    mainSlideImage.src = galleryImages[currentSlide];
  }
  if (lightboxImage) {
    lightboxImage.src = galleryImages[currentSlide];
  }
  if (slideCounter) {
    slideCounter.textContent = `${currentSlide + 1} / ${galleryImages.length}`;
  }
  thumbButtons.forEach((btn, index) => btn.classList.toggle('active', index === currentSlide));
  lightboxButtons.forEach((btn, index) => btn.classList.toggle('active', index === currentSlide));
}

function goToSlide(index, fromLightbox = false) {
  currentSlide = (index + galleryImages.length) % galleryImages.length;
  renderSlide();
  if (fromLightbox) {
    openLightbox();
  }
}

function changeSlide(step, fromLightbox = false) {
  currentSlide = (currentSlide + step + galleryImages.length) % galleryImages.length;
  renderSlide();
  if (fromLightbox) {
    openLightbox();
  }
}

function openLightbox() {
  const lightbox = document.getElementById('galleryLightbox');
  if (lightbox) {
    lightbox.classList.add('active');
    lightbox.setAttribute('aria-hidden', 'false');
  }
}

function closeLightbox() {
  const lightbox = document.getElementById('galleryLightbox');
  if (lightbox) {
    lightbox.classList.remove('active');
    lightbox.setAttribute('aria-hidden', 'true');
  }
}

renderSlide();

document.addEventListener('keydown', function (event) {
  const lightboxOpen = document.getElementById('galleryLightbox')?.classList.contains('active');
  if (event.key === 'ArrowRight') {
    changeSlide(1, lightboxOpen);
  }
  if (event.key === 'ArrowLeft') {
    changeSlide(-1, lightboxOpen);
  }
  if (event.key === 'Escape') {
    closeLightbox();
  }
});

<?php if ($location): ?>
const houseMap = L.map('houseMap').setView([<?= (float) $location['latitude'] ?>, <?= (float) $location['longitude'] ?>], 15);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(houseMap);
L.marker([<?= (float) $location['latitude'] ?>, <?= (float) $location['longitude'] ?>]).addTo(houseMap).bindPopup('<?= htmlspecialchars(addslashes($house['title'])) ?>');
<?php endif; ?>
<?php if (!empty($bookings)): ?>
const calendarEl = document.getElementById('calendar');
if (calendarEl) {
  const calendar = new FullCalendar.Calendar(calendarEl, { initialView: 'dayGridMonth', height: 380, events: <?= json_encode($bookings) ?> });
  calendar.render();
}
<?php endif; ?>
</script>
<?php include 'footer.php'; ?>
