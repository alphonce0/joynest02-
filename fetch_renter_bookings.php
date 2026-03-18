<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require 'includes/db.php';

if (!isset($_SESSION['user']['id']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

$uid = (int) $_SESSION['user']['id'];
$page_title = 'My Rental Applications';

$r = $conn->prepare("SELECT b.id, b.house_id, b.status, b.start_date, b.end_date, b.created_at,
                            h.title, h.location,
                            COALESCE(hd.price, 0) AS price,
                            (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url
                     FROM bookings b
                     JOIN houses h ON b.house_id = h.id
                     LEFT JOIN house_details hd ON hd.house_id = h.id
                     WHERE b.tenant_id = ?
                     ORDER BY b.created_at DESC");
$r->bind_param('i', $uid);
$r->execute();
$rs = $r->get_result();

$bookings = [];
$statusCount = ['pending' => 0, 'approved' => 0, 'cancelled' => 0, 'completed' => 0];
while ($row = $rs->fetch_assoc()) {
    $bookings[] = $row;
    $status = strtolower((string) $row['status']);
    if (isset($statusCount[$status])) {
        $statusCount[$status]++;
    }
}
$r->close();

include 'header.php';
?>
<style>
.booking-stack{display:grid;gap:22px}.booking-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.booking-grid{display:grid;gap:16px}.booking-card{display:grid;grid-template-columns:160px minmax(0,1fr) auto;gap:18px;padding:18px;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.booking-card img{width:160px;height:125px;object-fit:cover;border-radius:18px}.booking-title{margin:0;font-family:'Sora',sans-serif;font-size:1.15rem}.booking-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700;margin:8px 0}.booking-actions{display:grid;gap:10px;align-content:start}.booking-actions a,.booking-actions button{white-space:nowrap}.status-pill{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.empty-bookings{padding:28px;text-align:center}@media (max-width:900px){.booking-card{grid-template-columns:1fr}.booking-card img{width:100%;height:220px}}
</style>
<div class="page-shell booking-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-calendar-check"></i> Your application center</span>
    <h2 class="hero-title">Track every rental application in one clean JoyNest page.</h2>
    <p class="hero-text">See pending, approved, cancelled, and completed applications with a more uniform design, clearer house previews, and quick actions.</p>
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
    <div class="glass-stat"><strong><?= $statusCount['cancelled'] ?></strong><span>Cancelled</span></div>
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
          <img src="<?= htmlspecialchars($row['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($row['title']) ?>">
          <div>
            <span class="status-pill"><?= htmlspecialchars($status) ?></span>
            <h3 class="booking-title"><?= htmlspecialchars($row['title']) ?></h3>
            <div class="booking-meta">
              <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($row['location']) ?></span>
              <span><i class="fas fa-wallet"></i> <?= number_format((float) $row['price']) ?> TZS</span>
              <span><i class="fas fa-calendar"></i> <?= htmlspecialchars($period) ?></span>
            </div>
            <p class="mini-note">Requested on <?= htmlspecialchars(date('F j, Y', strtotime($row['created_at']))) ?></p>
          </div>
          <div class="booking-actions">
            <a class="btn-brand-outline" href="view_house.php?id=<?= (int) $row['house_id'] ?>">View House</a>
            <?php if ($status !== 'cancelled' && $status !== 'completed'): ?>
              <a class="btn-brand" href="cancel_booking.php?id=<?= (int) $row['id'] ?>" onclick="return confirm('Withdraw this application?');">Withdraw Application</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card empty-bookings">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No applications yet</h3>
        <p class="mini-note">When you request a house or room, it will appear here with its latest status.</p>
        <div class="hero-actions" style="justify-content:center;"><a class="btn-brand" href="houses.php">Browse Houses</a></div>
      </section>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>

