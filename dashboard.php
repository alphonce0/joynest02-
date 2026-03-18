<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/lang_loader.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/tenant_management_helper.php';
require_once __DIR__ . '/includes/rental_application_helper.php';

if (!isset($_SESSION['user'])) {
    echo $lang['please_login'] ?? "Please <a href='login.php'>login</a> to access the dashboard.";
    exit;
}

$user = $_SESSION['user'];
$user_id = (int) $user['id'];
$user_type = $user['user_type'];
$user_name = htmlspecialchars($user['name']);
$page_title = ($lang['dashboard'] ?? 'Dashboard') . " - {$user_name}";

tenantManagementEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);
if ($user_type === 'tenant') {
    sendContractEndingAlerts($conn, null, $user_id);
} elseif ($user_type === 'landlord') {
    sendContractEndingAlerts($conn, $user_id, null);
}

function dashboard_counts($conn, $user_type, $user_id) {
    $counts = [];
    if ($user_type === 'tenant') {
        $counts['primary'] = (int) $conn->query("SELECT COUNT(*) FROM bookings WHERE tenant_id={$user_id}")->fetch_row()[0];
        $counts['secondary'] = (int) $conn->query("SELECT COUNT(*) FROM wishlist WHERE user_id={$user_id}")->fetch_row()[0];
        $counts['third'] = (int) $conn->query("SELECT COUNT(*) FROM notifications WHERE user_id={$user_id} AND is_read = 0")->fetch_row()[0];
    } elseif ($user_type === 'landlord') {
        $counts['primary'] = (int) $conn->query("SELECT COUNT(*) FROM houses WHERE owner_id={$user_id}")->fetch_row()[0];
        $counts['secondary'] = (int) $conn->query("SELECT COUNT(*) FROM bookings b JOIN houses h ON b.house_id = h.id WHERE h.owner_id={$user_id}")->fetch_row()[0];
        $counts['third'] = (int) $conn->query("SELECT COUNT(*) FROM bookings b JOIN houses h ON b.house_id = h.id WHERE h.owner_id={$user_id} AND b.status='pending'")->fetch_row()[0];
    } else {
        $counts['primary'] = (int) $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
        $counts['secondary'] = (int) $conn->query("SELECT COUNT(*) FROM houses")->fetch_row()[0];
        $counts['third'] = (int) $conn->query("SELECT COUNT(*) FROM bookings")->fetch_row()[0];
    }
    return $counts;
}

$counts = dashboard_counts($conn, $user_type, $user_id);
$tenantManagementEnabled = $user_type === 'landlord' ? isTenantManagementEnabled($conn, $user_id) : false;
$activeTenantContracts = 0;
if ($user_type === 'landlord') {
    $activeTenantContracts = (int) ($conn->query("SELECT COUNT(*) FROM bookings b JOIN houses h ON h.id = b.house_id WHERE h.owner_id = {$user_id} AND b.contract_signed = 1 AND b.contract_status = 'active'")->fetch_row()[0] ?? 0);
}

if ($user_type === 'tenant') {
    $cardsStmt = $conn->prepare("SELECT b.id booking_id, h.id house_id, h.title, h.location, hd.price, b.status, b.created_at
      FROM bookings b
      JOIN houses h ON b.house_id = h.id
      LEFT JOIN house_details hd ON hd.house_id = h.id
      WHERE b.tenant_id = ?
      ORDER BY b.created_at DESC LIMIT 6");
    $cardsStmt->bind_param('i', $user_id);
} elseif ($user_type === 'landlord') {
    $cardsStmt = $conn->prepare("SELECT h.id, h.title, h.location, hd.price,
      (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id) AS bookings_count
      FROM houses h
      LEFT JOIN house_details hd ON hd.house_id = h.id
      WHERE h.owner_id = ?
      ORDER BY h.id DESC LIMIT 6");
    $cardsStmt->bind_param('i', $user_id);
} else {
    $cardsStmt = $conn->prepare("SELECT b.id, b.status, h.title, u.name AS tenant_name, b.created_at
      FROM bookings b
      JOIN houses h ON h.id = b.house_id
      LEFT JOIN users u ON u.id = b.tenant_id
      ORDER BY b.created_at DESC LIMIT 6");
}
$cardsStmt->execute();
$cards = $cardsStmt->get_result();

include 'header.php';
?>
<style>
  .dashboard-stack {
    display: grid;
    gap: 24px;
  }

  .dashboard-hero {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(290px, 0.8fr);
    gap: 18px;
    align-items: stretch;
  }

  .action-grid,
  .panel-grid,
  .summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
  }

  .dashboard-panel {
    padding: 22px;
  }

  .metric-card {
    padding: 20px;
    border-radius: 22px;
    background: var(--shell-card-strong);
    border: 1px solid var(--shell-line);
  }

  .metric-card small {
    display: block;
    color: var(--shell-muted);
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    margin-bottom: 12px;
  }

  .metric-card strong {
    display: block;
    font-family: 'Outfit', sans-serif;
    font-size: 2.2rem;
    margin-bottom: 6px;
  }

  .metric-card span {
    color: var(--shell-muted);
  }

  .quick-card {
    padding: 18px;
    border-radius: 20px;
    background: linear-gradient(135deg, var(--shell-brand-soft), transparent);
    border: 1px solid var(--shell-line);
  }

  .quick-card h3,
  .feed-card h3 {
    margin: 0 0 10px;
    font-family: 'Outfit', sans-serif;
    font-size: 1.2rem;
  }

  .quick-card p,
  .feed-card p {
    margin: 0;
    color: var(--shell-muted);
    line-height: 1.6;
  }

  .feed-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
  }

  .feed-card {
    padding: 20px;
    border-radius: 22px;
    background: var(--shell-card);
    border: 1px solid var(--shell-line);
    box-shadow: var(--shell-shadow);
  }

  .status-pill {
    display: inline-flex;
    align-items: center;
    padding: 7px 12px;
    border-radius: 999px;
    background: var(--shell-brand-soft);
    color: var(--shell-brand);
    font-weight: 800;
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
  }

  @media (max-width: 980px) {
    .dashboard-hero {
      grid-template-columns: 1fr;
    }
  }
</style>

<div class="page-shell dashboard-stack">
  <section class="section-card page-hero">
    <div class="dashboard-hero">
      <div>
        <span class="info-pill"><i class="fas fa-wave-square"></i> Personalized workspace</span>
        <h2 class="hero-title">Welcome back, <?= $user_name ?>.</h2>
        <p class="hero-text">
          <?php if ($user_type === 'tenant'): ?>
            Track active rental applications, revisit saved homes, and move from browsing to tenancy with less friction.
          <?php elseif ($user_type === 'landlord'): ?>
            Keep listings, rental applications, and approvals organized in one clear control center.
          <?php else: ?>
            Watch system activity, manage users, and keep the rental platform healthy from one admin view.
          <?php endif; ?>
        </p>
      </div>
      <div class="summary-grid">
        <div class="metric-card"><small><?= $user_type === 'admin' ? 'Users' : ($user_type === 'landlord' ? 'Listings' : 'Applications') ?></small><strong><?= $counts['primary'] ?></strong><span>Main account total</span></div>
        <div class="metric-card"><small><?= $user_type === 'admin' ? 'Houses' : ($user_type === 'landlord' ? 'All applications' : 'Wishlist') ?></small><strong><?= $counts['secondary'] ?></strong><span>Current platform count</span></div>
        <div class="metric-card"><small><?= $user_type === 'admin' ? 'Applications' : ($user_type === 'landlord' ? 'Pending requests' : 'Unread alerts') ?></small><strong><?= $counts['third'] ?></strong><span>Needs attention</span></div>
      </div>
    </div>
  </section>

  <section class="panel-grid">
    <?php if ($user_type === 'tenant'): ?>
      <a class="section-card dashboard-panel quick-card" href="houses.php"><h3><i class="fas fa-building"></i> Browse Houses</h3><p>Explore the latest listings with cleaner filters and better previews.</p></a>
      <a class="section-card dashboard-panel quick-card" href="wishlist.php"><h3><i class="fas fa-heart"></i> Wishlist</h3><p>Keep favorite listings together and return to them quickly.</p></a>
      <a class="section-card dashboard-panel quick-card" href="fetch_tenant_bookings.php"><h3><i class="fas fa-file-signature"></i> Rental Applications</h3><p>Review pending and approved rental applications in one place.</p></a>
      <a class="section-card dashboard-panel quick-card" href="rent_payments.php"><h3><i class="fas fa-wallet"></i> Rent Payments</h3><p>View balances, rent history, and due-date records.</p></a>
      <a class="section-card dashboard-panel quick-card" href="system_billing.php"><h3><i class="fas fa-credit-card"></i> System Billing</h3><p>Track subscription and premium-service charges separately from rent.</p></a>
      <a class="section-card dashboard-panel quick-card" href="maintenance_requests.php"><h3><i class="fas fa-screwdriver-wrench"></i> Maintenance</h3><p>Track repair requests and follow landlord updates.</p></a>
    <?php elseif ($user_type === 'landlord'): ?>
      <a class="section-card dashboard-panel quick-card" href="add_house.php"><h3><i class="fas fa-circle-plus"></i> Add New House</h3><p>Create a listing with richer presentation and clearer structure.</p></a>
      <a class="section-card dashboard-panel quick-card" href="my_houses.php"><h3><i class="fas fa-city"></i> Manage Houses</h3><p>Update your inventory and keep each listing current.</p></a>
      <a class="section-card dashboard-panel quick-card" href="landlord_bookings.php"><h3><i class="fas fa-list-check"></i> Rental Applications</h3><p>Approve, review, and respond to incoming tenant requests.</p></a>
      <a class="section-card dashboard-panel quick-card" href="rent_payments.php"><h3><i class="fas fa-wallet"></i> Rent Payments</h3><p>Record payments, track balances, and monitor overdue rent.</p></a>
      <a class="section-card dashboard-panel quick-card" href="system_billing.php"><h3><i class="fas fa-credit-card"></i> System Billing</h3><p>Manage premium features, plans, and other platform service billing.</p></a>
      <a class="section-card dashboard-panel quick-card" href="maintenance_requests.php"><h3><i class="fas fa-screwdriver-wrench"></i> Maintenance</h3><p>See all maintenance issues and move them toward resolution.</p></a>
      <?php if ($tenantManagementEnabled && $activeTenantContracts > 0): ?>
        <a class="section-card dashboard-panel quick-card" href="landlord_bookings.php"><h3><i class="fas fa-users-gear"></i> Active Tenants</h3><p><?= $activeTenantContracts ?> active contract(s) are ready for management.</p></a>
      <?php endif; ?>
    <?php else: ?>
      <a class="section-card dashboard-panel quick-card" href="admin_panel.php"><h3><i class="fas fa-screwdriver-wrench"></i> Admin Panel</h3><p>See approvals, pending actions, and core system controls.</p></a>
      <a class="section-card dashboard-panel quick-card" href="manage_users.php"><h3><i class="fas fa-users"></i> Manage Users</h3><p>Monitor accounts and keep roles organized.</p></a>
      <a class="section-card dashboard-panel quick-card" href="manage_bookings.php"><h3><i class="fas fa-calendar-days"></i> System Applications</h3><p>Review rental application flow across the whole platform.</p></a>
      <a class="section-card dashboard-panel quick-card" href="rent_payments.php"><h3><i class="fas fa-wallet"></i> System Payments</h3><p>Inspect rent collection, balances, and payment history.</p></a>
      <a class="section-card dashboard-panel quick-card" href="system_billing.php"><h3><i class="fas fa-credit-card"></i> Platform Billing</h3><p>Track subscriptions, premium features, and manual service billing.</p></a>
      <a class="section-card dashboard-panel quick-card" href="maintenance_requests.php"><h3><i class="fas fa-screwdriver-wrench"></i> Maintenance</h3><p>Review repairs and operational issues across the platform.</p></a>
    <?php endif; ?>
  </section>

  <section class="section-card dashboard-panel">
    <div class="section-head">
      <div>
        <h2>Recent Activity</h2>
        <p class="mini-note">A more digestible snapshot of the items you are most likely to act on next.</p>
      </div>
    </div>

    <div class="feed-grid">
      <?php if ($cards->num_rows > 0): ?>
        <?php while ($row = $cards->fetch_assoc()): ?>
          <article class="feed-card">
            <?php if ($user_type === 'tenant'): ?>
              <span class="status-pill"><?= htmlspecialchars(rentalApplicationStatusLabel((string) $row['status'])) ?></span>
              <h3><?= htmlspecialchars($row['title']) ?></h3>
              <p><?= htmlspecialchars($row['location']) ?></p>
              <p style="margin-top:10px;">Price: <?= number_format((float) ($row['price'] ?? 0)) ?> TZS</p>
              <div class="hero-actions" style="margin-top:14px;">
                <a class="btn-brand-outline" href="view_house.php?id=<?= (int) $row['house_id'] ?>">View House</a>
                <?php if ($row['status'] !== 'cancelled'): ?>
                  <a class="btn-brand" href="cancel_booking.php?id=<?= (int) $row['booking_id'] ?>">Withdraw</a>
                <?php endif; ?>
              </div>
            <?php elseif ($user_type === 'landlord'): ?>
              <span class="status-pill">Listing</span>
              <h3><?= htmlspecialchars($row['title']) ?></h3>
              <p><?= htmlspecialchars($row['location']) ?></p>
              <p style="margin-top:10px;">Applications: <?= (int) $row['bookings_count'] ?> | Price: <?= number_format((float) ($row['price'] ?? 0)) ?> TZS</p>
              <div class="hero-actions" style="margin-top:14px;">
                <a class="btn-brand-outline" href="edit_house.php?id=<?= (int) $row['id'] ?>">Edit</a>
                <a class="btn-brand" href="view_house.php?id=<?= (int) $row['id'] ?>">Open</a>
              </div>
            <?php else: ?>
              <span class="status-pill"><?= htmlspecialchars($row['status']) ?></span>
              <h3><?= htmlspecialchars($row['title']) ?></h3>
              <p>Tenant: <?= htmlspecialchars($row['tenant_name'] ?? 'Unknown') ?></p>
              <p style="margin-top:10px;">Created: <?= htmlspecialchars($row['created_at']) ?></p>
              <div class="hero-actions" style="margin-top:14px;">
                <a class="btn-brand-outline" href="manage_bookings.php">Review applications</a>
              </div>
            <?php endif; ?>
          </article>
        <?php endwhile; ?>
      <?php else: ?>
        <article class="feed-card">
          <h3>No activity yet</h3>
          <p>Once people start requesting to rent, listing, or interacting, your dashboard feed will populate here.</p>
        </article>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php include 'footer.php'; ?>


