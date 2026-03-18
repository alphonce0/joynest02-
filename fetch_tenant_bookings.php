<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require 'includes/db.php';
require 'includes/tenant_management_helper.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user']['id']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

$uid = (int) $_SESSION['user']['id'];
$page_title = 'My Rental Applications';

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);
sendContractEndingAlerts($conn, null, $uid);

$bookings = [];
$statusCount = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'cancelled' => 0, 'completed' => 0];
$loadError = null;

$r = $conn->prepare("SELECT b.id, b.house_id, b.room_id, b.status, b.start_date, b.end_date, b.created_at,
                            b.application_code, b.application_message, b.landlord_response_note,
                            b.contract_file, b.contract_signed, b.contract_status, b.contract_termination_reason, b.tenant_notes,
                            h.title, h.location, h.owner_id,
                            u.tenant_management_enabled,
                            r.room_name,
                            COALESCE(hd.price, 0) AS price,
                            (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url
                     FROM bookings b
                     JOIN houses h ON b.house_id = h.id
                     JOIN users u ON u.id = h.owner_id
                     LEFT JOIN rooms r ON r.id = b.room_id
                     LEFT JOIN house_details hd ON hd.house_id = h.id
                     WHERE b.tenant_id = ?
                     ORDER BY b.created_at DESC");

if ($r) {
    $r->bind_param('i', $uid);
    $r->execute();
    $rs = $r->get_result();

    while ($row = $rs->fetch_assoc()) {
        $bookings[] = $row;
        $status = strtolower((string) $row['status']);
        if (isset($statusCount[$status])) {
            $statusCount[$status]++;
        }
    }

    $r->close();
} else {
    error_log('fetch_tenant_bookings.php query prepare failed: ' . $conn->error);
    $loadError = 'We could not load your rental applications right now. Please try again shortly.';
}

$requestMap = [];
$requestStmt = $conn->prepare("
    SELECT id, booking_id, request_type, priority, subject, attachment_path, status, landlord_response, created_at, updated_at
    FROM tenant_service_requests
    WHERE tenant_id = ?
    ORDER BY created_at DESC
");
$requestStmt->bind_param('i', $uid);
$requestStmt->execute();
$requestRes = $requestStmt->get_result();
while ($requestRow = $requestRes->fetch_assoc()) {
    $requestMap[(int) $requestRow['booking_id']][] = $requestRow;
}
$requestStmt->close();

include 'header.php';
?>
<style>
.booking-stack{display:grid;gap:22px}.booking-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.booking-grid{display:grid;gap:16px}.booking-card{display:grid;grid-template-columns:160px minmax(0,1fr) auto;gap:18px;padding:18px;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.booking-card img{width:160px;height:125px;object-fit:cover;border-radius:18px}.booking-title{margin:0;font-family:'Sora',sans-serif;font-size:1.15rem}.booking-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700;margin:8px 0}.booking-actions{display:grid;gap:10px;align-content:start}.booking-actions a,.booking-actions button{white-space:nowrap}.status-pill{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.empty-bookings{padding:28px;text-align:center}@media (max-width:900px){.booking-card{grid-template-columns:1fr}.booking-card img{width:100%;height:220px}}
</style>
<div class="page-shell booking-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-file-signature"></i> Your rental applications</span>
    <h2 class="hero-title">Track every request to rent in one clean JoyNest page.</h2>
    <p class="hero-text">See pending review, approved, rejected, withdrawn, lease-active requests, and maintenance follow-ups with clearer status language and quicker actions.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>
  <?php if ($loadError !== null): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($loadError) ?></div>
  <?php endif; ?>

  <section class="booking-summary">
    <div class="glass-stat"><strong><?= count($bookings) ?></strong><span>All applications</span></div>
    <div class="glass-stat"><strong><?= $statusCount['pending'] ?></strong><span>Pending</span></div>
    <div class="glass-stat"><strong><?= $statusCount['approved'] + $statusCount['completed'] ?></strong><span>Approved</span></div>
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
          $targetLabel = !empty($row['room_name']) ? $row['room_name'] . ' / ' . $row['title'] : $row['title'];
          $displayContractStatus = (!empty($row['contract_signed']) && !empty($row['contract_file']) && (($row['contract_status'] ?? '') === 'not_signed' || ($row['contract_status'] ?? '') === ''))
            ? 'active'
            : (string) ($row['contract_status'] ?? '');
          $canRequestSupport = !empty($row['tenant_management_enabled']) && !empty($row['contract_signed']) && $displayContractStatus === 'active';
          $canCancelBooking = !in_array($status, ['cancelled', 'rejected', 'completed'], true) && empty($row['contract_signed']);
          $daysLeft = null;
          if (!empty($row['end_date'])) {
              $daysLeft = max(0, (int) floor((strtotime((string) $row['end_date']) - strtotime(date('Y-m-d'))) / 86400));
          }
          $bookingRequests = $requestMap[(int) $row['id']] ?? [];
        ?>
        <article class="booking-card">
          <img src="<?= htmlspecialchars($row['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($row['title']) ?>">
          <div>
            <span class="status-pill"><?= htmlspecialchars(rentalApplicationStatusLabel($status)) ?></span>
            <h3 class="booking-title"><?= htmlspecialchars($targetLabel) ?></h3>
            <div class="booking-meta">
              <?php if (!empty($row['application_code'])): ?><span><i class="fas fa-hashtag"></i> <?= htmlspecialchars($row['application_code']) ?></span><?php endif; ?>
              <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($row['location']) ?></span>
              <span><i class="fas fa-wallet"></i> <?= number_format((float) $row['price']) ?> TZS</span>
              <span><i class="fas fa-calendar"></i> <?= htmlspecialchars($period) ?></span>
              <?php if (!empty($row['room_name'])): ?><span><i class="fas fa-door-open"></i> <?= htmlspecialchars($row['room_name']) ?></span><?php endif; ?>
            </div>
            <p class="mini-note">Submitted on <?= htmlspecialchars(date('F j, Y', strtotime($row['created_at']))) ?></p>
            <?php if (!empty($row['application_message'])): ?><p class="mini-note" style="margin-top:8px;">Application note: <?= htmlspecialchars($row['application_message']) ?></p><?php endif; ?>
            <?php if (!empty($row['landlord_response_note'])): ?><p class="mini-note" style="margin-top:8px;">Landlord response: <?= htmlspecialchars($row['landlord_response_note']) ?></p><?php endif; ?>
            <?php if (!empty($row['contract_signed'])): ?>
              <div class="contract-box" style="margin-top:12px;padding:12px;border-radius:16px;background:var(--shell-card-strong);border:1px solid var(--shell-line);">
                <strong>Lease Details</strong>
                <div class="mini-note" style="margin-top:6px;">Status: <?= htmlspecialchars(ucfirst($displayContractStatus)) ?></div>
                <div class="mini-note">House/Room: <?= htmlspecialchars($targetLabel) ?></div>
                <div class="mini-note">Amount: <?= number_format((float) $row['price']) ?> TZS</div>
                <div class="mini-note">Duration: <?= htmlspecialchars($period) ?></div>
                <?php if ($daysLeft !== null): ?><div class="mini-note">Time remaining: <?= $daysLeft ?> day(s)</div><?php endif; ?>
                <?php if (!empty($row['contract_file'])): ?><div class="mini-note"><a href="contracts/<?= htmlspecialchars(basename($row['contract_file'])) ?>" target="_blank">Open signed contract</a></div><?php endif; ?>
                <?php if (!empty($row['tenant_notes'])): ?><div class="mini-note">Landlord notes: <?= htmlspecialchars($row['tenant_notes']) ?></div><?php endif; ?>
                <?php if (!empty($row['contract_termination_reason'])): ?><div class="mini-note" style="color:#9f2f2f;">Termination reason: <?= htmlspecialchars($row['contract_termination_reason']) ?></div><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($bookingRequests): ?>
              <div class="contract-box" style="margin-top:12px;padding:12px;border-radius:16px;background:var(--shell-card-strong);border:1px solid var(--shell-line);">
                <strong>Maintenance Requests</strong>
                <?php foreach (array_slice($bookingRequests, 0, 3) as $request): ?>
                  <div class="mini-note" style="margin-top:8px;">
                    <strong><?= htmlspecialchars($request['subject']) ?></strong> | <?= htmlspecialchars(maintenanceStatusLabel((string) $request['status'])) ?>
                    <div><?= htmlspecialchars(ucfirst((string) $request['request_type'])) ?> request | <?= htmlspecialchars(ucfirst((string) $request['priority'])) ?> priority | sent on <?= htmlspecialchars(date('M j, Y', strtotime($request['created_at']))) ?></div>
                    <?php if (!empty($request['attachment_path'])): ?><div><a href="<?= htmlspecialchars($request['attachment_path']) ?>" target="_blank">Open attachment</a></div><?php endif; ?>
                    <?php if (!empty($request['landlord_response'])): ?><div>Landlord response: <?= nl2br(htmlspecialchars($request['landlord_response'])) ?></div><?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="booking-actions">
            <a class="btn-brand-outline" href="view_house.php?id=<?= (int) $row['house_id'] ?>">View House</a>
            <?php if ($canCancelBooking): ?>
              <form method="POST" action="cancel_booking.php" onsubmit="return confirm('Withdraw this rental application?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <button class="btn-brand" type="submit">Withdraw Application</button>
              </form>
            <?php endif; ?>
            <?php if ($canRequestSupport): ?>
              <button class="btn-brand-outline" type="button" data-bs-toggle="modal" data-bs-target="#tenantRequestModal<?= (int) $row['id'] ?>">Request Maintenance</button>
            <?php endif; ?>
          </div>
        </article>
        <?php if ($canRequestSupport): ?>
          <div class="modal fade" id="tenantRequestModal<?= (int) $row['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <form method="POST" action="tenant_request_action.php" class="modal-content" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="booking_id" value="<?= (int) $row['id'] ?>">
                <div class="modal-header"><h5 class="modal-title">Request maintenance or report a problem</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <label for="request_type_<?= (int) $row['id'] ?>">Type</label>
                  <select id="request_type_<?= (int) $row['id'] ?>" name="request_type" class="form-control" required>
                    <option value="service">Maintenance Service</option>
                    <option value="problem">Problem Report</option>
                    <option value="other">Other</option>
                  </select>
                  <label for="priority_<?= (int) $row['id'] ?>" style="margin-top:12px;">Priority</label>
                  <select id="priority_<?= (int) $row['id'] ?>" name="priority" class="form-control" required>
                    <option value="normal">Normal</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                    <option value="low">Low</option>
                  </select>
                  <label for="subject_<?= (int) $row['id'] ?>" style="margin-top:12px;">Subject</label>
                  <input id="subject_<?= (int) $row['id'] ?>" type="text" name="subject" class="form-control" required>
                  <label for="message_<?= (int) $row['id'] ?>" style="margin-top:12px;">Details</label>
                  <textarea id="message_<?= (int) $row['id'] ?>" name="message" rows="5" class="form-control" required></textarea>
                  <label for="attachment_<?= (int) $row['id'] ?>" style="margin-top:12px;">Attachment (optional)</label>
                  <input id="attachment_<?= (int) $row['id'] ?>" type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                </div>
                <div class="modal-footer"><button type="submit" class="btn-brand">Send Request</button><button type="button" class="btn-brand-outline" data-bs-dismiss="modal">Close</button></div>
              </form>
            </div>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card empty-bookings">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No rental applications yet</h3>
        <p class="mini-note">When you request to rent a house or room, it will appear here with its latest status.</p>
        <div class="hero-actions" style="justify-content:center;"><a class="btn-brand" href="houses.php">Browse Houses</a></div>
      </section>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>
