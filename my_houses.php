<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/system_billing_helper.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    header('Location: login.php');
    exit;
}

systemBillingEnsureSchema($conn);

$landlord_id = (int) $_SESSION['user']['id'];
$page_title = 'My Houses';

$sql = "
    SELECT h.id, h.title, h.location, h.created_at, h.updated_at, h.rental_type, h.featured_until, h.premium_until, hs.status_name, hd.price, hd.duration_type,
           (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url,
           (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id) AS total_bookings,
           (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id AND b.status = 'pending') AS pending_bookings,
           (SELECT COUNT(DISTINCT b.tenant_id) FROM bookings b WHERE b.house_id = h.id AND b.tenant_id IS NOT NULL) AS total_tenants,
           (SELECT COUNT(*) FROM rooms r WHERE r.house_id = h.id) AS room_count,
           (SELECT COUNT(*) FROM rooms r JOIN house_statuses rhs ON rhs.id = r.status_id WHERE r.house_id = h.id AND LOWER(rhs.status_name) = 'available') AS available_room_count
    FROM houses h
    JOIN house_statuses hs ON hs.id = h.status_id
    LEFT JOIN house_details hd ON hd.house_id = h.id
    WHERE h.owner_id = ?
    ORDER BY h.created_at DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $landlord_id);
$stmt->execute();
$houses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$summary = [
    'houses' => count($houses),
    'tenants' => 0,
    'pending' => 0,
    'bookings' => 0,
];
foreach ($houses as $house) {
    $summary['tenants'] += (int) $house['total_tenants'];
    $summary['pending'] += (int) $house['pending_bookings'];
    $summary['bookings'] += (int) $house['total_bookings'];
}

include 'header.php';
?>
<style>
.landlord-stack{display:grid;gap:22px}.summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.house-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px}.manage-card{overflow:hidden;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.manage-card img{width:100%;height:220px;object-fit:cover;display:block}.manage-body{padding:20px;display:grid;gap:12px}.manage-title{margin:0;font-family:'Sora',sans-serif;font-size:1.25rem}.manage-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700}.stat-line{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.stat-chip{padding:12px;border-radius:16px;background:var(--shell-card-strong);border:1px solid var(--shell-line);text-align:center}.stat-chip strong{display:block;font-family:'Sora',sans-serif}.detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.detail-chip{padding:12px 14px;border-radius:16px;background:linear-gradient(135deg,var(--shell-brand-soft),transparent);border:1px solid var(--shell-line)}.detail-chip span{display:block;color:var(--shell-muted);font-size:.8rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em}.detail-chip strong{display:block;margin-top:4px}.manage-actions{display:flex;flex-wrap:wrap;gap:10px}.manage-actions form{margin:0}.empty-card{padding:24px}
</style>
<div class="page-shell landlord-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-city"></i> Landlord control area</span>
    <h2 class="hero-title">Manage all your houses in one clear place.</h2>
    <p class="hero-text">See each property, review the main listing information, track tenant activity, monitor pending requests, and move quickly into editing or tenant management.</p>
  </section>

  <section class="summary-grid">
    <div class="glass-stat"><strong><?= $summary['houses'] ?></strong><span>Your houses</span></div>
    <div class="glass-stat"><strong><?= $summary['bookings'] ?></strong><span>Total applications</span></div>
    <div class="glass-stat"><strong><?= $summary['pending'] ?></strong><span>Pending requests</span></div>
    <div class="glass-stat"><strong><?= $summary['tenants'] ?></strong><span>Connected tenants</span></div>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="house-grid">
    <?php if ($houses): ?>
      <?php foreach ($houses as $house): ?>
        <?php
          $isRoomRental = strtolower((string) ($house['rental_type'] ?? 'full')) === 'room';
          $roomCount = (int) ($house['room_count'] ?? 0);
          $availableRoomCount = (int) ($house['available_room_count'] ?? 0);
          $statusLabel = $isRoomRental ? ($availableRoomCount > 0 ? $availableRoomCount . ' room(s) remaining' : 'Fully occupied') : (strcasecmp((string) $house['status_name'], 'Booked') === 0 ? 'Occupied' : (string) $house['status_name']);
          $isFeatured = !empty($house['featured_until']) && strtotime((string) $house['featured_until']) >= time();
          $isPremium = !empty($house['premium_until']) && strtotime((string) $house['premium_until']) >= time();
        ?>
        <article class="manage-card">
          <img src="<?= htmlspecialchars($house['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($house['title']) ?>">
          <div class="manage-body">
            <div class="manage-meta">
              <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($house['location']) ?></span>
              <span><i class="fas fa-circle"></i> <?= htmlspecialchars($statusLabel) ?></span>
              <?php if ($isFeatured): ?><span><i class="fas fa-star"></i> Featured</span><?php endif; ?>
              <?php if ($isPremium): ?><span><i class="fas fa-crown"></i> Premium</span><?php endif; ?>
            </div>
            <h3 class="manage-title"><?= htmlspecialchars($house['title']) ?></h3>
            <div class="detail-grid">
              <div class="detail-chip"><span>Price</span><strong><?= number_format((float) ($house['price'] ?? 0)) ?> TZS</strong></div>
              <div class="detail-chip"><span>Billing</span><strong><?= htmlspecialchars($house['duration_type'] ?: 'monthly') ?></strong></div>
              <div class="detail-chip"><span>Rental Type</span><strong><?= htmlspecialchars(ucfirst((string) ($house['rental_type'] ?? 'full'))) ?></strong></div>
              <div class="detail-chip"><span><?= $isRoomRental ? 'Rooms Left' : 'Last Update' ?></span><strong><?= $isRoomRental ? $availableRoomCount . ' / ' . $roomCount : htmlspecialchars(date('M j, Y', strtotime((string) $house['updated_at']))) ?></strong></div>
            </div>
            <div class="stat-line">
              <div class="stat-chip"><strong><?= (int) $house['total_bookings'] ?></strong><span>Applications</span></div>
              <div class="stat-chip"><strong><?= (int) $house['pending_bookings'] ?></strong><span>Pending</span></div>
              <div class="stat-chip"><strong><?= (int) $house['total_tenants'] ?></strong><span>Tenants</span></div>
            </div>
            <div class="manage-actions">
              <a class="btn-brand-outline" href="view_house.php?id=<?= (int) $house['id'] ?>">Preview</a>
              <a class="btn-brand-outline" href="edit_house.php?id=<?= (int) $house['id'] ?>">Edit</a>
              <a class="btn-brand" href="landlord_bookings.php?house_id=<?= (int) $house['id'] ?>">Open Applications</a>
              <form method="POST" action="delete_house.php" onsubmit="return confirm('Delete this house?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int) $house['id'] ?>">
                <button class="btn-brand-outline" type="submit">Delete</button>
              </form>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card empty-card">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No houses listed yet</h3>
        <p class="mini-note">Add your first property to start receiving rental applications from tenants.</p>
        <div class="hero-actions"><a class="btn-brand" href="add_house.php">Add House</a></div>
      </section>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>

