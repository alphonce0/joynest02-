<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/tenant_management_helper.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);

$user = $_SESSION['user'];
$userId = (int) $user['id'];
$userType = (string) $user['user_type'];
$page_title = 'Maintenance Requests';

$sql = "
    SELECT tsr.*, h.title, h.location, r.room_name, u.name AS tenant_name
    FROM tenant_service_requests tsr
    JOIN bookings b ON b.id = tsr.booking_id
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    JOIN users u ON u.id = tsr.tenant_id
    WHERE 1=1
";
$types = '';
$params = [];
if ($userType === 'tenant') {
    $sql .= ' AND tsr.tenant_id = ?';
    $types .= 'i';
    $params[] = $userId;
} elseif ($userType === 'landlord') {
    $sql .= ' AND tsr.landlord_id = ?';
    $types .= 'i';
    $params[] = $userId;
}
$sql .= ' ORDER BY tsr.created_at DESC';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$summary = ['submitted' => 0, 'under_review' => 0, 'in_progress' => 0, 'resolved' => 0, 'closed' => 0, 'rejected' => 0];
foreach ($requests as $request) {
    $status = strtolower((string) $request['status']);
    if (isset($summary[$status])) {
        $summary[$status]++;
    }
}

include 'header.php';
?>
<style>
.maintenance-stack{display:grid;gap:22px}.summary-grid,.request-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.request-card{padding:22px}.status-chip{display:inline-flex;padding:6px 10px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}
</style>
<div class="page-shell maintenance-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-screwdriver-wrench"></i> Maintenance center</span>
    <h2 class="hero-title">Track all maintenance and repair requests in one place.</h2>
    <p class="hero-text">Monitor urgent issues, see attachments, and keep tenants informed as problems move from submission to resolution.</p>
  </section>

  <section class="summary-grid">
    <div class="glass-stat"><strong><?= count($requests) ?></strong><span>Total requests</span></div>
    <div class="glass-stat"><strong><?= $summary['submitted'] + $summary['under_review'] ?></strong><span>Waiting</span></div>
    <div class="glass-stat"><strong><?= $summary['in_progress'] ?></strong><span>In progress</span></div>
    <div class="glass-stat"><strong><?= $summary['resolved'] + $summary['closed'] ?></strong><span>Resolved</span></div>
  </section>

  <section class="request-list">
    <?php if ($requests): ?>
      <?php foreach ($requests as $request): ?>
        <?php $targetLabel = !empty($request['room_name']) ? $request['room_name'] . ' / ' . $request['title'] : $request['title']; ?>
        <article class="section-card request-card">
          <span class="status-chip"><?= htmlspecialchars(maintenanceStatusLabel((string) $request['status'])) ?></span>
          <h3 style="margin:12px 0 8px;font-family:'Sora',sans-serif;"><?= htmlspecialchars($request['subject']) ?></h3>
          <p class="mini-note"><?= htmlspecialchars($targetLabel) ?> | <?= htmlspecialchars($request['location']) ?></p>
          <p class="mini-note">Tenant: <?= htmlspecialchars($request['tenant_name']) ?> | Priority: <?= htmlspecialchars(ucfirst((string) $request['priority'])) ?></p>
          <p style="margin-top:12px;"><?= nl2br(htmlspecialchars($request['message'])) ?></p>
          <?php if (!empty($request['attachment_path'])): ?><p class="mini-note"><a href="<?= htmlspecialchars($request['attachment_path']) ?>" target="_blank">Open attachment</a></p><?php endif; ?>
          <?php if (!empty($request['landlord_response'])): ?><p class="mini-note">Latest response: <?= nl2br(htmlspecialchars($request['landlord_response'])) ?></p><?php endif; ?>
          <div class="hero-actions" style="margin-top:14px;">
            <?php if ($userType === 'landlord'): ?>
              <a class="btn-brand-outline" href="manage_tenants.php?booking_id=<?= (int) $request['booking_id'] ?>">Manage Request</a>
            <?php endif; ?>
            <?php if ($userType === 'tenant'): ?>
              <a class="btn-brand-outline" href="fetch_tenant_bookings.php">Open My Applications</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card request-card">No maintenance requests found yet.</section>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>
