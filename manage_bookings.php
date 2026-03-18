<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/notification_helper.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    echo "<div class='alert alert-danger' style='max-width:420px;margin:50px auto;text-align:center;'>Access denied. You must be an admin to view this page.</div>";
    exit;
}

$page_title = 'Manage Rental Applications';

rentalApplicationEnsureSchema($conn);

$sql = "SELECT b.id, b.status, b.start_date, b.end_date, b.created_at, b.application_code,
               COALESCE(u.name, 'Unknown tenant') AS tenant_name,
               h.id AS house_id, h.title AS house_title, h.location,
               COALESCE(hd.price, 0) AS price,
               (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url
        FROM bookings b
        LEFT JOIN users u ON u.id = COALESCE(b.user_id, b.tenant_id)
        JOIN houses h ON h.id = b.house_id
        LEFT JOIN house_details hd ON hd.house_id = h.id
        ORDER BY b.created_at DESC";
$result = $conn->query($sql);

$bookings = [];
$statusCount = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'cancelled' => 0, 'completed' => 0];
while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
    $status = strtolower((string) $row['status']);
    if (isset($statusCount[$status])) {
        $statusCount[$status]++;
    }
}

include 'header.php';
?>
<style>
.booking-stack{display:grid;gap:22px}.booking-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.booking-grid{display:grid;gap:16px}.booking-card{display:grid;grid-template-columns:160px minmax(0,1fr) auto;gap:18px;padding:18px;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.booking-card img{width:160px;height:125px;object-fit:cover;border-radius:18px}.booking-title{margin:0;font-family:'Sora',sans-serif;font-size:1.15rem}.booking-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700;margin:8px 0}.booking-actions{display:grid;gap:10px;align-content:start}.booking-actions a,.booking-actions button{white-space:nowrap}.status-pill{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.empty-bookings{padding:28px;text-align:center}@media (max-width:900px){.booking-card{grid-template-columns:1fr}.booking-card img{width:100%;height:220px}}
</style>
<div class="page-shell booking-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-clipboard-check"></i> Admin rental application control</span>
    <h2 class="hero-title">Review and manage system rental applications with the same JoyNest look.</h2>
    <p class="hero-text">This page keeps approval actions, tenant information, and property previews in one uniform admin flow using rental application language.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="booking-summary">
    <div class="glass-stat"><strong><?= count($bookings) ?></strong><span>All applications</span></div>
    <div class="glass-stat"><strong><?= $statusCount['pending'] ?></strong><span>Pending</span></div>
    <div class="glass-stat"><strong><?= $statusCount['approved'] ?></strong><span>Approved</span></div>
    <div class="glass-stat"><strong><?= $statusCount['rejected'] + $statusCount['cancelled'] ?></strong><span>Closed</span></div>
  </section>

  <section class="booking-grid">
    <?php if ($bookings): ?>
      <?php foreach ($bookings as $row): ?>
        <?php
          $status = strtolower((string) $row['status']);
          $period = ($row['start_date'] && $row['end_date'])
            ? date('M j, Y', strtotime($row['start_date'])) . ' - ' . date('M j, Y', strtotime($row['end_date']))
            : 'Dates not set yet';
        ?>
        <article class="booking-card">
          <img src="<?= htmlspecialchars($row['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($row['house_title']) ?>">
          <div>
            <span class="status-pill"><?= htmlspecialchars(rentalApplicationStatusLabel($status)) ?></span>
            <h3 class="booking-title"><?= htmlspecialchars($row['house_title']) ?></h3>
            <div class="booking-meta">
              <?php if (!empty($row['application_code'])): ?><span><i class="fas fa-hashtag"></i> <?= htmlspecialchars($row['application_code']) ?></span><?php endif; ?>
              <span><i class="fas fa-user"></i> <?= htmlspecialchars($row['tenant_name']) ?></span>
              <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($row['location']) ?></span>
              <span><i class="fas fa-wallet"></i> <?= number_format((float) $row['price']) ?> TZS</span>
              <span><i class="fas fa-calendar"></i> <?= htmlspecialchars($period) ?></span>
            </div>
            <p class="mini-note">Created on <?= htmlspecialchars(date('F j, Y', strtotime($row['created_at']))) ?></p>
          </div>
          <div class="booking-actions">
            <a class="btn-brand-outline" href="view_house.php?id=<?= (int) $row['house_id'] ?>">View House</a>
            <?php if ($status !== 'approved'): ?>
              <form method="POST" action="approve_booking.php" onsubmit="return confirm('Approve this rental application?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <button class="btn-brand" type="submit">Approve</button>
              </form>
            <?php endif; ?>
            <?php if (!in_array($status, ['rejected', 'cancelled'], true)): ?>
              <form method="POST" action="cancel_booking_admin.php" onsubmit="return confirm('Reject this rental application?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <button class="btn-brand-outline" type="submit">Reject</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card empty-bookings">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No rental applications found</h3>
        <p class="mini-note">When tenants start sending requests to rent, they will appear here for admin review.</p>
      </section>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>

