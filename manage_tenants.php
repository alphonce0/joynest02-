<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/tenant_management_helper.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/input_validation.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'landlord') {
    header('Location: login.php');
    exit;
}

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);

$landlordId = (int) $_SESSION['user']['id'];
$bookingId = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : 0;
$page_title = 'Manage Tenant';

if ($bookingId <= 0 || !isTenantManagementEnabled($conn, $landlordId)) {
    header('Location: landlord_bookings.php?error=' . urlencode('Tenant management is disabled or the application is missing.'));
    exit;
}

sendContractEndingAlerts($conn, $landlordId, null);

$stmt = $conn->prepare("
    SELECT b.id AS booking_id, b.house_id, b.room_id, b.tenant_id, b.start_date, b.end_date, b.status AS booking_status,
           b.contract_file, b.contract_signed, b.contract_status, b.contract_termination_reason, b.contract_terminated_at, b.tenant_notes,
           u.name AS tenant_name, u.email AS tenant_email, u.phone AS tenant_phone,
           up.bio AS tenant_bio, up.occupation, up.identity_number, up.document_type,
           h.title AS house_title, h.location AS house_location,
           r.room_name,
           hd.price AS house_price,
           (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    LEFT JOIN house_details hd ON hd.house_id = h.id
    JOIN users u ON u.id = b.tenant_id
    LEFT JOIN user_profiles up ON up.user_id = u.id
    WHERE b.id = ? AND h.owner_id = ? LIMIT 1
");
$stmt->bind_param('ii', $bookingId, $landlordId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($booking && !empty($booking['contract_signed']) && !empty($booking['contract_file']) && (($booking['contract_status'] ?? '') === 'not_signed' || ($booking['contract_status'] ?? '') === '')) {
    $booking['contract_status'] = 'active';
}

if (!$booking || !$booking['contract_signed'] || $booking['contract_status'] !== 'active') {
    header('Location: landlord_bookings.php?error=' . urlencode('This tenant can only be managed after an active signed contract exists.'));
    exit;
}

$requestStmt = $conn->prepare("
    SELECT id, request_type, priority, subject, message, attachment_path, status, landlord_response, created_at, updated_at
    FROM tenant_service_requests
    WHERE booking_id = ? AND landlord_id = ?
    ORDER BY created_at DESC
");
$requestStmt->bind_param('ii', $bookingId, $landlordId);
$requestStmt->execute();
$requests = $requestStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$requestStmt->close();

$targetName = activeContractTargetLabel($booking);
$daysLeft = null;
if (!empty($booking['end_date'])) {
    $daysLeft = max(0, (int) floor((strtotime((string) $booking['end_date']) - strtotime(date('Y-m-d'))) / 86400));
}

include 'header.php';
?>
<style>
.manage-stack{display:grid;gap:22px}
.hero-grid,.panel-grid{display:grid;grid-template-columns:1.1fr .9fr;gap:18px}
.tenant-card,.request-card,.panel-card{padding:24px}
.tenant-overview{display:grid;grid-template-columns:200px minmax(0,1fr);gap:18px;align-items:start}
.tenant-overview img{width:100%;height:180px;object-fit:cover;border-radius:22px}
.detail-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:18px}
.detail-box{padding:16px;border-radius:18px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}
.detail-box strong{display:block;font-size:.85rem;text-transform:uppercase;letter-spacing:.08em;color:var(--shell-muted);margin-bottom:8px}
.form-grid{display:grid;gap:12px}
.request-list{display:grid;gap:14px}
.request-card{padding:24px;border-radius:22px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}
.request-head{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}
.badge-soft{display:inline-flex;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}
@media (max-width:980px){.hero-grid,.panel-grid,.tenant-overview{grid-template-columns:1fr}}
</style>
<div class="page-shell manage-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-user-gear"></i> Active tenant control</span>
    <h2 class="hero-title">Manage <?= htmlspecialchars($booking['tenant_name']) ?> for <?= htmlspecialchars($targetName) ?>.</h2>
    <p class="hero-text">See the signed contract, keep tenancy details current, respond to maintenance reports, track progress, and terminate the contract when needed.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="hero-grid">
    <article class="section-card tenant-card">
      <div class="tenant-overview">
        <img src="<?= htmlspecialchars($booking['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($booking['house_title']) ?>">
        <div>
          <span class="badge-soft"><?= htmlspecialchars($booking['contract_status']) ?></span>
          <h3 style="margin:12px 0 6px;font-family:'Sora',sans-serif;"><?= htmlspecialchars($targetName) ?></h3>
          <p class="mini-note" style="margin:0;"><?= htmlspecialchars($booking['house_location']) ?></p>
          <div class="detail-grid">
            <div class="detail-box"><strong>Tenant</strong><?= htmlspecialchars($booking['tenant_name']) ?></div>
            <div class="detail-box"><strong>Email</strong><?= htmlspecialchars($booking['tenant_email']) ?></div>
            <div class="detail-box"><strong>Phone</strong><?= htmlspecialchars($booking['tenant_phone'] ?: 'Not provided') ?></div>
            <div class="detail-box"><strong>Occupation</strong><?= htmlspecialchars($booking['occupation'] ?: 'Not provided') ?></div>
            <div class="detail-box"><strong>Document</strong><?= htmlspecialchars(!empty($booking['identity_number']) ? joynestDocumentTypeLabel((string) ($booking['document_type'] ?? '')) . ': ' . $booking['identity_number'] : 'Not provided') ?></div>
            <div class="detail-box"><strong>Amount</strong><?= number_format((float) $booking['house_price'], 2) ?> TZS</div>
            <div class="detail-box"><strong>Start</strong><?= htmlspecialchars($booking['start_date'] ?: 'Not set') ?></div>
            <div class="detail-box"><strong>End</strong><?= htmlspecialchars($booking['end_date'] ?: 'Not set') ?></div>
            <div class="detail-box"><strong>Days Left</strong><?= $daysLeft === null ? 'Unknown' : $daysLeft . ' day(s)' ?></div>
            <div class="detail-box"><strong>Contract File</strong><?php if (!empty($booking['contract_file'])): ?><a href="contracts/<?= htmlspecialchars(basename($booking['contract_file'])) ?>" target="_blank">Open contract</a><?php else: ?>None<?php endif; ?></div>
          </div>
        </div>
      </div>
    </article>

    <article class="section-card panel-card">
      <h3 style="margin:0 0 12px;font-family:'Sora',sans-serif;">Terminate contract</h3>
      <p class="mini-note">Ending the contract will notify the tenant, send SMS if a phone number exists, and return the house to the market immediately.</p>
      <form method="POST" action="tenant_management_action.php" class="form-grid">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <input type="hidden" name="action" value="terminate_contract">
        <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
        <label for="termination_reason">Reason</label>
        <textarea id="termination_reason" name="termination_reason" rows="5" required placeholder="Explain why the contract is ending..."></textarea>
        <button class="btn-brand" type="submit" onclick="return confirm('Terminate this contract and make the property available again?');">Terminate Contract</button>
      </form>
    </article>
  </section>

  <section class="panel-grid">
    <article class="section-card panel-card">
      <h3 style="margin:0 0 12px;font-family:'Sora',sans-serif;">Edit tenant details</h3>
      <form method="POST" action="tenant_management_action.php" class="form-grid">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <input type="hidden" name="action" value="update_tenant">
        <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
        <label for="tenant_name">Full name</label>
        <input id="tenant_name" type="text" name="tenant_name" required value="<?= htmlspecialchars($booking['tenant_name']) ?>">
        <label for="tenant_phone">Phone</label>
        <input id="tenant_phone" type="text" name="tenant_phone" value="<?= htmlspecialchars((string) (($booking['tenant_phone'] ?? '') !== '' ? joynestPhoneForInput((string) $booking['tenant_phone']) : '')) ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone>
        <label for="tenant_document_type">Document type</label>
        <select id="tenant_document_type" name="tenant_document_type">
          <option value="">Select document type</option>
          <?php foreach (joynestSupportedDocumentTypes() as $docValue => $docLabel): ?>
            <option value="<?= htmlspecialchars($docValue) ?>" <?= (($booking['document_type'] ?? '') === $docValue) ? 'selected' : '' ?>><?= htmlspecialchars($docLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <label for="tenant_identity_number">Document number</label>
        <input id="tenant_identity_number" type="text" name="tenant_identity_number" value="<?= htmlspecialchars((string) ($booking['identity_number'] ?? '')) ?>" placeholder="<?= htmlspecialchars(joynestDocumentPlaceholder((string) ($booking['document_type'] ?? ''))) ?>">
        <label for="tenant_bio">Tenant bio</label>
        <textarea id="tenant_bio" name="tenant_bio" rows="4" placeholder="Add tenancy notes or profile details..."><?= htmlspecialchars((string) $booking['tenant_bio']) ?></textarea>
        <label for="tenant_notes">Landlord notes</label>
        <textarea id="tenant_notes" name="tenant_notes" rows="4" placeholder="Private notes for this contract..."><?= htmlspecialchars((string) $booking['tenant_notes']) ?></textarea>
        <button class="btn-brand" type="submit">Save Tenant Details</button>
      </form>
    </article>

    <article class="section-card panel-card">
      <h3 style="margin:0 0 12px;font-family:'Sora',sans-serif;">Quick actions</h3>
      <div class="hero-actions">
        <a class="btn-brand-outline" href="chat.php?house_id=<?= (int) $booking['house_id'] ?>&user_id=<?= (int) $booking['tenant_id'] ?>">Open Chat</a>
        <a class="btn-brand-outline" href="rent_payments.php?booking_id=<?= (int) $booking['booking_id'] ?>">Open Payments</a>
        <a class="btn-brand-outline" href="landlord_bookings.php">Back to Applications</a>
      </div>
      <?php if (!empty($booking['contract_termination_reason'])): ?>
        <div class="detail-box" style="margin-top:16px;">
          <strong>Termination Reason</strong>
          <?= htmlspecialchars($booking['contract_termination_reason']) ?>
        </div>
      <?php endif; ?>
    </article>
  </section>

  <section class="section-card panel-card">
    <div class="request-head">
      <h3 style="margin:0;font-family:'Sora',sans-serif;">Tenant maintenance and support requests</h3>
      <span class="badge-soft"><?= count($requests) ?> request(s)</span>
    </div>
    <div class="request-list" style="margin-top:16px;">
      <?php if ($requests): ?>
        <?php foreach ($requests as $request): ?>
          <article class="request-card">
            <div class="request-head">
              <div>
                <strong><?= htmlspecialchars($request['subject']) ?></strong>
                <div class="mini-note"><?= htmlspecialchars(ucfirst((string) $request['request_type'])) ?> request | <?= htmlspecialchars(ucfirst((string) $request['priority'])) ?> priority | <?= htmlspecialchars(date('M j, Y g:i A', strtotime($request['created_at']))) ?></div>
              </div>
              <span class="badge-soft"><?= htmlspecialchars(maintenanceStatusLabel((string) $request['status'])) ?></span>
            </div>
            <p class="mini-note" style="margin:14px 0 0;white-space:pre-wrap;"><?= htmlspecialchars($request['message']) ?></p>
            <?php if (!empty($request['attachment_path'])): ?>
              <div class="detail-box" style="margin-top:14px;">
                <strong>Attachment</strong>
                <a href="<?= htmlspecialchars($request['attachment_path']) ?>" target="_blank">Open uploaded file</a>
              </div>
            <?php endif; ?>
            <?php if (!empty($request['landlord_response'])): ?>
              <div class="detail-box" style="margin-top:14px;">
                <strong>Latest response</strong>
                <?= nl2br(htmlspecialchars($request['landlord_response'])) ?>
              </div>
            <?php endif; ?>
            <form method="POST" action="tenant_management_action.php" class="form-grid" style="margin-top:14px;">
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
              <input type="hidden" name="action" value="respond_request">
              <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
              <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
              <label for="request_status_<?= (int) $request['id'] ?>">Status</label>
              <select id="request_status_<?= (int) $request['id'] ?>" name="request_status" required>
                <option value="under_review" <?= $request['status'] === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                <option value="in_progress" <?= $request['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                <option value="resolved" <?= $request['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                <option value="closed" <?= $request['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                <option value="rejected" <?= $request['status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
              </select>
              <label for="landlord_response_<?= (int) $request['id'] ?>">Response</label>
              <textarea id="landlord_response_<?= (int) $request['id'] ?>" name="landlord_response" rows="4" required><?= htmlspecialchars((string) $request['landlord_response']) ?></textarea>
              <button class="btn-brand" type="submit">Update Request</button>
            </form>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <p class="mini-note" style="margin:12px 0 0;">No maintenance or support requests have been sent by this tenant yet.</p>
      <?php endif; ?>
    </div>
  </section>
</div>
<script>
const tenantDocumentType = document.getElementById('tenant_document_type');
const tenantIdentityNumber = document.getElementById('tenant_identity_number');
const tenantDocumentPlaceholders = {
  nida: '19901234-12345-00001-00',
  passport: 'AB1234567',
  driving_license: 'TZ-DL-1234567',
  voter_id: 'VOTER-123456789',
  other: 'Enter document number'
};
function updateTenantDocumentPlaceholder() {
  tenantIdentityNumber.placeholder = tenantDocumentPlaceholders[tenantDocumentType.value] || 'Enter document number';
}
function normalizeTenantPhoneInput(event) {
  const digits = event.target.value.replace(/\D+/g, '');
  if (digits === '') {
    event.target.value = '';
    return;
  }
  event.target.value = digits.startsWith('255') ? digits : '255' + digits.replace(/^0+/, '');
}
tenantDocumentType.addEventListener('change', updateTenantDocumentPlaceholder);
updateTenantDocumentPlaceholder();
document.querySelectorAll('[data-tz-phone]').forEach((input) => {
  input.addEventListener('blur', normalizeTenantPhoneInput);
});
</script>
<?php include 'footer.php'; ?>
