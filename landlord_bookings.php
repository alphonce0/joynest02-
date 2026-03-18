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

$landlord_id = (int) $_SESSION['user']['id'];
$houseFilter = isset($_GET['house_id']) ? (int) $_GET['house_id'] : 0;
$page_title = 'Rental Application Management';

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);
sendContractEndingAlerts($conn, $landlord_id, null);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_tenant_management'])) {
    joynestRequireCsrfOrAbort('landlord_bookings.php?error=' . urlencode('Your session expired. Please refresh and try again.'));
    $enabled = ($_POST['tenant_management_enabled'] ?? '0') === '1';
    setTenantManagementEnabled($conn, $landlord_id, $enabled);
    header('Location: landlord_bookings.php?success=' . urlencode($enabled ? 'Tenant management enabled.' : 'Tenant management disabled.'));
    exit;
}

$tenantManagementEnabled = isTenantManagementEnabled($conn, $landlord_id);

$sql = "
    SELECT b.id AS booking_id, b.house_id, b.room_id, b.tenant_id, b.start_date, b.end_date, b.status AS booking_status,
           b.application_code, b.application_message, b.landlord_response_note,
           b.contract_file, b.contract_signed, b.contract_status, b.contract_termination_reason, b.contract_terminated_at,
           b.tenant_notes, b.created_at,
           u.name AS tenant_name, u.email AS tenant_email, u.phone AS tenant_phone,
           up.occupation AS tenant_occupation, up.identity_number, up.document_type,
           h.title AS house_title, h.location AS house_location,
           r.room_name,
           d.price AS house_price,
            (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url
    FROM bookings b
    JOIN houses h ON b.house_id = h.id
    JOIN house_details d ON h.id = d.house_id
    JOIN users u ON b.tenant_id = u.id
    LEFT JOIN user_profiles up ON up.user_id = u.id
    LEFT JOIN rooms r ON r.id = b.room_id
    WHERE h.owner_id = ?" . ($houseFilter ? " AND h.id = ?" : "") . "
    ORDER BY b.created_at DESC
";
$stmt = $conn->prepare($sql);
if ($houseFilter) {
    $stmt->bind_param('ii', $landlord_id, $houseFilter);
} else {
    $stmt->bind_param('i', $landlord_id);
}
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$housesRes = $conn->prepare('SELECT id, title FROM houses WHERE owner_id = ? ORDER BY title ASC');
$housesRes->bind_param('i', $landlord_id);
$housesRes->execute();
$houseOptions = $housesRes->get_result()->fetch_all(MYSQLI_ASSOC);
$housesRes->close();

include 'header.php';
?>
<style>
.booking-stack{display:grid;gap:22px}
.filter-bar,.toggle-card{padding:22px}
.tenant-grid{display:grid;gap:16px}
.tenant-card{display:grid;grid-template-columns:140px minmax(0,1fr) auto;gap:18px;padding:18px;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}
.tenant-card img{width:140px;height:110px;object-fit:cover;border-radius:18px}
.tenant-title{margin:0;font-family:'Sora',sans-serif;font-size:1.2rem}
.tenant-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700;margin:8px 0}
.tenant-actions{display:grid;gap:10px;align-content:start}
.tenant-actions a,.tenant-actions button{white-space:nowrap}
.contract-box{padding:12px;border-radius:16px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}
.tenant-contact{display:grid;gap:6px;color:var(--shell-muted)}
.status-pill{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}
.toggle-row{display:flex;justify-content:space-between;gap:16px;align-items:center;flex-wrap:wrap}
.toggle-chip{display:inline-flex;align-items:center;gap:10px;padding:10px 14px;border-radius:999px;background:var(--shell-card-strong);border:1px solid var(--shell-line);font-weight:800}
.toggle-chip input{width:18px;height:18px}
.inline-note{color:var(--shell-muted)}
@media (max-width:900px){.tenant-card{grid-template-columns:1fr}.tenant-card img{width:100%;height:200px}}
</style>
<div class="page-shell booking-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-users-gear"></i> Landlord rental applications</span>
    <h2 class="hero-title">Manage applicants, approvals, and tenancy information.</h2>
    <p class="hero-text">This page gives landlords a cleaner operational view of rental applications, applicant profiles, contract status, and next actions for each house.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="section-card toggle-card">
    <div class="toggle-row">
      <div>
        <h3 style="margin:0 0 8px;font-family:'Sora',sans-serif;">Optional tenant management</h3>
        <p class="inline-note" style="margin:0;">Enable this if you want active-tenant controls, service requests, tenant detail editing, and contract termination tools.</p>
      </div>
      <form method="POST" class="hero-actions" style="margin-top:0;">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <input type="hidden" name="toggle_tenant_management" value="1">
        <label class="toggle-chip">
          <input type="hidden" name="tenant_management_enabled" value="0">
          <input type="checkbox" name="tenant_management_enabled" value="1" <?= $tenantManagementEnabled ? 'checked' : '' ?> onchange="this.form.submit()">
          <?= $tenantManagementEnabled ? 'Enabled' : 'Disabled' ?>
        </label>
      </form>
    </div>
  </section>

  <section class="section-card filter-bar">
    <form method="GET" class="search-grid" style="grid-template-columns:minmax(0,1fr) auto;">
      <select name="house_id">
        <option value="0">All houses</option>
        <?php foreach ($houseOptions as $house): ?>
          <option value="<?= (int) $house['id'] ?>" <?= $houseFilter === (int) $house['id'] ? 'selected' : '' ?>><?= htmlspecialchars($house['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn-brand" type="submit">Filter</button>
    </form>
  </section>

  <section class="tenant-grid">
    <?php if ($bookings): ?>
      <?php foreach ($bookings as $b): ?>
        <?php
          $period = ($b['start_date'] && $b['end_date']) ? date('M j, Y', strtotime($b['start_date'])) . ' - ' . date('M j, Y', strtotime($b['end_date'])) : 'Dates not set yet';
          $targetLabel = !empty($b['room_name']) ? $b['room_name'] . ' / ' . $b['house_title'] : $b['house_title'];
          $hasSignedContract = !empty($b['contract_signed']) && !empty($b['contract_file']);
          $displayContractStatus = $hasSignedContract ? (($b['contract_status'] === 'not_signed' || $b['contract_status'] === '') ? 'active' : (string) $b['contract_status']) : (string) $b['contract_status'];
          $isActiveContract = $hasSignedContract && $displayContractStatus === 'active';
        ?>
        <article class="tenant-card">
          <img src="<?= htmlspecialchars($b['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($b['house_title']) ?>">
          <div>
            <span class="status-pill"><?= htmlspecialchars(rentalApplicationStatusLabel((string) $b['booking_status'])) ?></span>
            <h3 class="tenant-title"><?= htmlspecialchars($targetLabel) ?></h3>
            <div class="tenant-meta">
              <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($b['house_location']) ?></span>
              <span><i class="fas fa-wallet"></i> <?= number_format((float) $b['house_price'], 2) ?> TZS</span>
              <?php if (!empty($b['application_code'])): ?><span><i class="fas fa-hashtag"></i> <?= htmlspecialchars($b['application_code']) ?></span><?php endif; ?>
              <span><i class="fas fa-calendar"></i> <?= htmlspecialchars($period) ?></span>
              <?php if (!empty($b['room_name'])): ?><span><i class="fas fa-door-open"></i> <?= htmlspecialchars($b['room_name']) ?></span><?php endif; ?>
            </div>
            <div class="tenant-contact">
              <div><strong>Tenant:</strong> <?= htmlspecialchars($b['tenant_name']) ?></div>
              <div><strong>Email:</strong> <?= htmlspecialchars($b['tenant_email']) ?></div>
              <div><strong>Phone:</strong> <?= htmlspecialchars($b['tenant_phone'] ?: 'Not provided') ?></div>
              <div><strong>Occupation:</strong> <?= htmlspecialchars($b['tenant_occupation'] ?: 'Not provided') ?></div>
              <div><strong>Document:</strong> <?= htmlspecialchars($b['identity_number'] ? joynestDocumentTypeLabel((string) ($b['document_type'] ?? '')) . ' - ' . $b['identity_number'] : 'Not provided') ?></div>
            </div>
            <?php if (!empty($b['application_message'])): ?><div class="mini-note" style="margin-top:10px;"><strong>Applicant note:</strong> <?= htmlspecialchars($b['application_message']) ?></div><?php endif; ?>
            <?php if (!empty($b['landlord_response_note'])): ?><div class="mini-note" style="margin-top:6px;"><strong>Response note:</strong> <?= htmlspecialchars($b['landlord_response_note']) ?></div><?php endif; ?>
            <div class="contract-box" style="margin-top:14px;">
              <strong>Contract</strong>
              <div class="mini-note">
                <?php if (!empty($b['contract_file']) && $b['contract_signed']): ?>
                  <?= htmlspecialchars(ucfirst($displayContractStatus)) ?> • <a href="contracts/<?= htmlspecialchars(basename($b['contract_file'])) ?>" target="_blank">View uploaded contract</a>
                <?php else: ?>
                  No signed contract uploaded yet.
                <?php endif; ?>
              </div>
              <?php if (!empty($b['tenant_notes'])): ?><div class="mini-note" style="margin-top:6px;"><strong>Notes:</strong> <?= htmlspecialchars($b['tenant_notes']) ?></div><?php endif; ?>
              <?php if (!empty($b['contract_termination_reason'])): ?><div class="mini-note" style="margin-top:6px;color:#9f2f2f;"><strong>Termination:</strong> <?= htmlspecialchars($b['contract_termination_reason']) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="tenant-actions">
            <?php if ($b['booking_status'] === 'pending'): ?>
              <form method="POST" action="booking_action.php" onsubmit="return confirm('Approve this rental application?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int) $b['booking_id'] ?>">
                <input type="hidden" name="action" value="approve">
                <button class="btn-brand" type="submit">Approve Application</button>
              </form>
              <form method="POST" action="booking_action.php" onsubmit="return confirm('Reject this rental application?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int) $b['booking_id'] ?>">
                <input type="hidden" name="action" value="reject">
                <button class="btn-brand-outline" type="submit">Reject Application</button>
              </form>
            <?php endif; ?>
            <button class="btn-brand-outline" type="button" data-bs-toggle="modal" data-bs-target="#setContractModal<?= (int) $b['booking_id'] ?>">Prepare Lease</button>
            <a class="btn-brand-outline" href="chat.php?house_id=<?= (int) $b['house_id'] ?>&user_id=<?= (int) $b['tenant_id'] ?>">Message tenant</a>
            <?php if ($tenantManagementEnabled && $isActiveContract): ?>
              <a class="btn-brand" href="manage_tenants.php?booking_id=<?= (int) $b['booking_id'] ?>">Manage Tenant</a>
            <?php elseif (!$tenantManagementEnabled && $isActiveContract): ?>
              <span class="mini-note">Enable tenant management to control this tenant.</span>
            <?php endif; ?>
          </div>
        </article>

        <div class="modal fade" id="setContractModal<?= (int) $b['booking_id'] ?>" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog">
            <form method="post" enctype="multipart/form-data" class="set-contract-form modal-content">
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
              <input type="hidden" name="booking_id" value="<?= (int) $b['booking_id'] ?>">
              <div class="modal-header"><h5 class="modal-title">Set lease dates and upload contract</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
              <div class="modal-body">
                <label>Start Date</label>
                <input type="date" name="start_date" class="form-control" required value="<?= htmlspecialchars((string) $b['start_date']) ?>">
                <label style="margin-top:12px;">End Date</label>
                <input type="date" name="end_date" class="form-control" required value="<?= htmlspecialchars((string) $b['end_date']) ?>">
                <label style="margin-top:12px;">Contract File</label>
                <input type="file" name="contract_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
              </div>
              <div class="modal-footer"><button type="submit" class="btn-brand">Save Lease Details</button><button type="button" class="btn-brand-outline" data-bs-dismiss="modal">Close</button></div>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card" style="padding:24px;">No rental applications found for your houses yet.</section>
    <?php endif; ?>
  </section>
</div>
<script>
document.querySelectorAll('.set-contract-form').forEach(form => {
  form.addEventListener('submit', function(e) {
    e.preventDefault();
    const data = new FormData(this);
    const modalElement = this.closest('.modal');
    const modalInstance = bootstrap.Modal.getInstance(modalElement);
    fetch('set_contract.php', { method: 'POST', body: data })
      .then(async (r) => {
        const text = await r.text();
        try {
          return JSON.parse(text);
        } catch (error) {
          throw new Error(text || 'Unexpected server response');
        }
      })
      .then(data => {
        alert(data.message);
        if (data.status === 'success') {
          if (modalInstance) modalInstance.hide();
          if (data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
          }
          location.reload();
        }
      })
      .catch((error) => alert(error.message || 'An error occurred while uploading the contract.'));
  });
});
</script>
<?php include 'footer.php'; ?>
