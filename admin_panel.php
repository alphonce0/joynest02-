<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
include 'lang_loader.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    echo "<div class='alert alert-danger' style='max-width:420px;margin:50px auto;text-align:center;'>" . htmlspecialchars($lang['access_denied'] ?? 'Access denied. You must be an admin to view this page.') . "</div>";
    exit;
}

rentalApplicationEnsureSchema($conn);

$page_title = $lang['admin_panel'] ?? 'Admin Panel';

$pending_count = (int) (($conn->query("SELECT COUNT(*) AS total FROM landlord_verifications WHERE status = 'pending'")->fetch_assoc()['total'] ?? 0));
$totalUsers = (int) $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
$totalHouses = (int) $conn->query("SELECT COUNT(*) FROM houses")->fetch_row()[0];
$totalApplications = (int) $conn->query("SELECT COUNT(*) FROM bookings")->fetch_row()[0];
$pendingApplications = (int) $conn->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetch_row()[0];
$openSupport = (int) $conn->query("SELECT COUNT(*) FROM support_messages")->fetch_row()[0];
$openMaintenance = (int) $conn->query("SELECT COUNT(*) FROM tenant_service_requests WHERE status IN ('submitted','under_review','in_progress')")->fetch_row()[0];
$paymentsSummary = $conn->query("SELECT COALESCE(SUM(amount_paid),0) AS total_paid, COALESCE(SUM(balance_amount),0) AS total_balance FROM rent_payments")->fetch_assoc();

$recentUsers = $conn->query("SELECT id, name, email, user_type, created_at FROM users ORDER BY created_at DESC LIMIT 5");
$recentHouses = $conn->query("SELECT h.id, h.title, h.location, h.created_at, u.name AS owner_name, hs.status_name
                              FROM houses h
                              JOIN users u ON h.owner_id = u.id
                              JOIN house_statuses hs ON hs.id = h.status_id
                              ORDER BY h.created_at DESC LIMIT 5");
$applications = $conn->query("SELECT b.id, b.application_code, b.status, b.start_date, b.end_date, b.created_at,
                                     u.name AS tenant_name, h.title AS house_title, h.location AS house_location
                              FROM bookings b
                              LEFT JOIN users u ON b.tenant_id = u.id
                              JOIN houses h ON b.house_id = h.id
                              ORDER BY b.created_at DESC
                              LIMIT 8");

include 'header.php';
?>
<style>
.admin-stack{display:grid;gap:22px}.admin-hero{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(320px,.85fr);gap:20px;align-items:stretch}.quick-grid,.metric-grid,.panel-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.quick-card,.admin-panel-card{padding:22px}.admin-panel-card h3,.quick-card h3{margin:0 0 10px;font-family:'Sora',sans-serif;font-size:1.15rem}.admin-panel-card p,.quick-card p{margin:0;color:var(--shell-muted);line-height:1.65}.admin-spotlight{padding:22px;border-radius:24px;background:linear-gradient(135deg,var(--shell-brand-soft),transparent);border:1px solid var(--shell-line)}.metric-card{padding:20px;border-radius:22px;background:var(--shell-card-strong);border:1px solid var(--shell-line);box-shadow:0 12px 24px rgba(18,46,39,.07)}.metric-card small{display:block;color:var(--shell-muted);font-weight:800;text-transform:uppercase;letter-spacing:.08em;margin-bottom:12px}.metric-card strong{display:block;font-family:'Sora',sans-serif;font-size:2rem;margin-bottom:6px}.metric-card span{color:var(--shell-muted)}.activity-list,.mini-list{display:grid;gap:14px}.activity-card,.mini-card{padding:18px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.activity-meta,.mini-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700;font-size:.92rem;margin-top:8px}.status-tag{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.action-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}.action-row form{margin:0}.dashboard-link{display:inline-flex;align-items:center;gap:10px;padding:12px 16px;border-radius:16px;background:var(--shell-card-strong);border:1px solid var(--shell-line);font-weight:800}.note-box{padding:16px 18px;border-radius:20px;background:rgba(255,255,255,.55);border:1px solid var(--shell-line)}@media (max-width:1024px){.admin-hero{grid-template-columns:1fr}}
</style>
<div class="page-shell admin-stack">
  <section class="section-card page-hero">
    <div class="admin-hero">
      <div>
        <span class="info-pill"><i class="fas fa-screwdriver-wrench"></i> JoyNest admin workspace</span>
        <h2 class="hero-title">Keep the whole platform healthy, active, and easy to manage.</h2>
        <p class="hero-text">This admin dashboard brings users, properties, rental applications, payments, maintenance, landlord approvals, and support into one control center.</p>
        <div class="hero-actions">
          <a class="btn-brand" href="manage_users.php"><i class="fas fa-users"></i>Manage Users</a>
          <a class="btn-brand-outline" href="manage_bookings.php"><i class="fas fa-file-signature"></i>Manage Applications</a>
          <a class="btn-brand-outline" href="rent_payments.php"><i class="fas fa-wallet"></i>Payments</a>
          <a class="btn-brand-outline" href="maintenance_requests.php"><i class="fas fa-screwdriver-wrench"></i>Maintenance</a>
        </div>
      </div>
      <div class="admin-spotlight">
        <span class="info-pill"><i class="fas fa-bolt"></i> Needs attention</span>
        <div class="metric-grid" style="margin-top:16px;">
          <div class="metric-card"><small>Pending landlords</small><strong><?= $pending_count ?></strong><span>Verification requests waiting</span></div>
          <div class="metric-card"><small>Pending applications</small><strong><?= $pendingApplications ?></strong><span>Approval decisions needed</span></div>
          <div class="metric-card"><small>Open maintenance</small><strong><?= $openMaintenance ?></strong><span>Requests still unresolved</span></div>
        </div>
        <div class="note-box" style="margin-top:16px;">
          <strong style="display:block;font-family:'Sora',sans-serif;">Admin reminder</strong>
          <span class="mini-note">Keep applications flowing, payments clean, and maintenance issues resolved quickly so landlord and tenant trust stays high.</span>
        </div>
      </div>
    </div>
  </section>

  <section class="metric-grid">
    <div class="metric-card"><small>Total users</small><strong><?= $totalUsers ?></strong><span>All registered accounts</span></div>
    <div class="metric-card"><small>Total houses</small><strong><?= $totalHouses ?></strong><span>Listings inside JoyNest</span></div>
    <div class="metric-card"><small>Total applications</small><strong><?= $totalApplications ?></strong><span>All rental applications</span></div>
    <div class="metric-card"><small>Collected rent</small><strong><?= number_format((float) ($paymentsSummary['total_paid'] ?? 0), 2) ?></strong><span>Recorded paid amount (TZS)</span></div>
    <div class="metric-card"><small>Outstanding balance</small><strong><?= number_format((float) ($paymentsSummary['total_balance'] ?? 0), 2) ?></strong><span>Recorded balance amount (TZS)</span></div>
    <div class="metric-card"><small>Support inbox</small><strong><?= $openSupport ?></strong><span>Messages to review</span></div>
  </section>

  <section class="quick-grid">
    <a class="section-card quick-card" href="manage_landlord_requests.php">
      <h3><i class="fas fa-id-card"></i> Landlord Requests</h3>
      <p>Review pending landlord verification requests and keep onboarding moving.</p>
      <div class="action-row"><span class="status-tag"><?= $pending_count ?> pending</span></div>
    </a>
    <a class="section-card quick-card" href="manage_users.php">
      <h3><i class="fas fa-user-gear"></i> User Control</h3>
      <p>Change roles, remove bad accounts, and keep the customer base organized.</p>
    </a>
    <a class="section-card quick-card" href="rent_payments.php">
      <h3><i class="fas fa-wallet"></i> Payment Control</h3>
      <p>Track rent, balances, overdue amounts, and manual receipts across the system.</p>
    </a>
    <a class="section-card quick-card" href="maintenance_requests.php">
      <h3><i class="fas fa-screwdriver-wrench"></i> Maintenance</h3>
      <p>Watch submitted repairs, urgent issues, and resolution progress.</p>
    </a>
  </section>

  <section class="panel-grid">
    <section class="section-card admin-panel-card">
      <div class="section-head">
        <div>
          <h2>Recent Rental Application Activity</h2>
          <p class="mini-note">A cleaner view of what is happening across the platform right now.</p>
        </div>
      </div>
      <div class="activity-list">
        <?php if ($applications && $applications->num_rows > 0): ?>
          <?php while ($row = $applications->fetch_assoc()): ?>
            <article class="activity-card">
              <span class="status-tag"><?= htmlspecialchars(rentalApplicationStatusLabel((string) $row['status'])) ?></span>
              <h3 style="margin-top:12px;"><?= htmlspecialchars($row['house_title']) ?></h3>
              <div class="activity-meta">
                <?php if (!empty($row['application_code'])): ?><span><i class="fas fa-hashtag"></i> <?= htmlspecialchars($row['application_code']) ?></span><?php endif; ?>
                <span><i class="fas fa-user"></i> <?= htmlspecialchars($row['tenant_name'] ?: 'Unknown tenant') ?></span>
                <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($row['house_location']) ?></span>
                <span><i class="fas fa-calendar"></i> <?= htmlspecialchars((string) ($row['start_date'] ?: 'Dates pending')) ?><?= $row['end_date'] ? ' - ' . htmlspecialchars($row['end_date']) : '' ?></span>
              </div>
              <div class="action-row">
                <?php if (!in_array($row['status'], ['approved', 'completed'], true)): ?>
                  <form method="POST" action="approve_booking.php" onsubmit="return confirm('Approve this rental application?');">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                    <button class="btn-brand" type="submit">Approve</button>
                  </form>
                <?php endif; ?>
                <?php if (!in_array($row['status'], ['rejected', 'cancelled'], true)): ?>
                  <form method="POST" action="cancel_booking_admin.php" onsubmit="return confirm('Reject this rental application?');">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                    <button class="btn-brand-outline" type="submit">Reject</button>
                  </form>
                <?php endif; ?>
              </div>
            </article>
          <?php endwhile; ?>
        <?php else: ?>
          <article class="activity-card">No rental applications found.</article>
        <?php endif; ?>
      </div>
    </section>

    <section class="section-card admin-panel-card">
      <div class="section-head">
        <div>
          <h2>Latest Users</h2>
          <p class="mini-note">New accounts and role visibility for quick oversight.</p>
        </div>
        <a class="dashboard-link" href="manage_users.php">Open user manager</a>
      </div>
      <div class="mini-list">
        <?php if ($recentUsers && $recentUsers->num_rows > 0): ?>
          <?php while ($u = $recentUsers->fetch_assoc()): ?>
            <article class="mini-card">
              <strong><?= htmlspecialchars($u['name']) ?></strong>
              <div class="mini-meta">
                <span><?= htmlspecialchars($u['email']) ?></span>
                <span><?= htmlspecialchars($u['user_type']) ?></span>
                <span><?= htmlspecialchars(date('M j, Y', strtotime($u['created_at']))) ?></span>
              </div>
            </article>
          <?php endwhile; ?>
        <?php else: ?>
          <article class="mini-card">No users found.</article>
        <?php endif; ?>
      </div>
    </section>

    <section class="section-card admin-panel-card">
      <div class="section-head">
        <div>
          <h2>Newest Houses</h2>
          <p class="mini-note">Quick visibility into recent listings and property status.</p>
        </div>
        <a class="dashboard-link" href="view_all_houses.php">Open all houses</a>
      </div>
      <div class="mini-list">
        <?php if ($recentHouses && $recentHouses->num_rows > 0): ?>
          <?php while ($h = $recentHouses->fetch_assoc()): ?>
            <article class="mini-card">
              <strong><?= htmlspecialchars($h['title']) ?></strong>
              <div class="mini-meta">
                <span><?= htmlspecialchars($h['location']) ?></span>
                <span><?= htmlspecialchars($h['owner_name']) ?></span>
                <span><?= htmlspecialchars(strcasecmp((string) $h['status_name'], 'Booked') === 0 ? 'Occupied' : (string) $h['status_name']) ?></span>
              </div>
            </article>
          <?php endwhile; ?>
        <?php else: ?>
          <article class="mini-card">No houses found.</article>
        <?php endif; ?>
      </div>
    </section>
  </section>
</div>
<?php include 'footer.php'; ?>
