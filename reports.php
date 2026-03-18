<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require 'includes/db.php';
require 'lang_loader.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['user_type'], ['admin', 'landlord'], true)) {
    header('Location: dashboard.php');
    exit;
}

rentalApplicationEnsureSchema($conn);

$userType = $_SESSION['user']['user_type'];
$userId = (int) $_SESSION['user']['id'];
$page_title = $lang['system_reports'] ?? 'System Reports';

$landlordSql = $userType === 'landlord' ? ' AND h.owner_id = ' . $userId . ' ' : '';
$paymentsLandlordSql = $userType === 'landlord' ? ' AND rp.landlord_id = ' . $userId . ' ' : '';
$maintenanceLandlordSql = $userType === 'landlord' ? ' AND tsr.landlord_id = ' . $userId . ' ' : '';

$summary = [
    'applications' => (int) ($conn->query("SELECT COUNT(*) AS total FROM bookings b JOIN houses h ON h.id = b.house_id WHERE 1=1 {$landlordSql}")->fetch_assoc()['total'] ?? 0),
    'approved' => (int) ($conn->query("SELECT COUNT(*) AS total FROM bookings b JOIN houses h ON h.id = b.house_id WHERE b.status IN ('approved','completed') {$landlordSql}")->fetch_assoc()['total'] ?? 0),
    'pending' => (int) ($conn->query("SELECT COUNT(*) AS total FROM bookings b JOIN houses h ON h.id = b.house_id WHERE b.status = 'pending' {$landlordSql}")->fetch_assoc()['total'] ?? 0),
    'closed' => (int) ($conn->query("SELECT COUNT(*) AS total FROM bookings b JOIN houses h ON h.id = b.house_id WHERE b.status IN ('rejected','cancelled') {$landlordSql}")->fetch_assoc()['total'] ?? 0),
    'maintenance_open' => (int) ($conn->query("SELECT COUNT(*) AS total FROM tenant_service_requests tsr WHERE tsr.status IN ('submitted','under_review','in_progress') {$maintenanceLandlordSql}")->fetch_assoc()['total'] ?? 0),
];

$paymentsSummary = $conn->query("SELECT COALESCE(SUM(rp.amount_paid),0) AS paid_total, COALESCE(SUM(rp.balance_amount),0) AS balance_total FROM rent_payments rp WHERE 1=1 {$paymentsLandlordSql}")->fetch_assoc();
$summary['paid_total'] = (float) ($paymentsSummary['paid_total'] ?? 0);
$summary['balance_total'] = (float) ($paymentsSummary['balance_total'] ?? 0);

$recentApplications = $conn->query("
    SELECT b.application_code, b.status, b.created_at, h.title, u.name AS tenant_name
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    JOIN users u ON u.id = b.tenant_id
    WHERE 1=1 {$landlordSql}
    ORDER BY b.created_at DESC
    LIMIT 10
");

$recentPayments = $conn->query("
    SELECT rp.amount_paid, rp.balance_amount, rp.payment_status, rp.payment_method, rp.paid_on, h.title, u.name AS tenant_name
    FROM rent_payments rp
    JOIN bookings b ON b.id = rp.booking_id
    JOIN houses h ON h.id = b.house_id
    JOIN users u ON u.id = rp.tenant_id
    WHERE 1=1 {$paymentsLandlordSql}
    ORDER BY rp.created_at DESC
    LIMIT 10
");

$recentMaintenance = $conn->query("
    SELECT tsr.subject, tsr.priority, tsr.status, tsr.created_at, h.title, u.name AS tenant_name
    FROM tenant_service_requests tsr
    JOIN bookings b ON b.id = tsr.booking_id
    JOIN houses h ON h.id = b.house_id
    JOIN users u ON u.id = tsr.tenant_id
    WHERE 1=1 {$maintenanceLandlordSql}
    ORDER BY tsr.created_at DESC
    LIMIT 10
");

include 'header.php';
?>
<style>
.report-layout{display:grid;gap:22px}.summary-grid,.panel-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.panel-card{padding:24px}.report-table{width:100%;border-collapse:collapse}.report-table th,.report-table td{padding:14px 12px;border-bottom:1px solid var(--shell-line);text-align:left}.report-table th{font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:var(--shell-muted)}.table-wrap{overflow:auto}.status-chip{display:inline-flex;padding:6px 10px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}
</style>
<div class="page-shell report-layout">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-chart-pie"></i> Reporting workspace</span>
    <h2 class="hero-title">See applications, payments, maintenance, and revenue from one report page.</h2>
    <p class="hero-text">This upgraded report view focuses on the real rental workflow: applications, occupancy progress, payment tracking, and maintenance operations.</p>
  </section>

  <section class="summary-grid">
    <div class="glass-stat"><strong><?= $summary['applications'] ?></strong><span>Applications</span></div>
    <div class="glass-stat"><strong><?= $summary['approved'] ?></strong><span>Approved / Active</span></div>
    <div class="glass-stat"><strong><?= number_format($summary['paid_total'], 2) ?></strong><span>Rent collected (TZS)</span></div>
    <div class="glass-stat"><strong><?= number_format($summary['balance_total'], 2) ?></strong><span>Outstanding balance (TZS)</span></div>
    <div class="glass-stat"><strong><?= $summary['maintenance_open'] ?></strong><span>Open maintenance</span></div>
    <div class="glass-stat"><strong><?= $summary['closed'] ?></strong><span>Closed applications</span></div>
  </section>

  <section class="panel-grid">
    <section class="section-card panel-card">
      <h3 style="margin:0 0 14px;font-family:'Sora',sans-serif;">Recent Rental Applications</h3>
      <div class="table-wrap">
        <table class="report-table">
          <thead><tr><th>Code</th><th>Property</th><th>Tenant</th><th>Status</th><th>Date</th></tr></thead>
          <tbody>
            <?php if ($recentApplications && $recentApplications->num_rows > 0): ?>
              <?php while ($row = $recentApplications->fetch_assoc()): ?>
                <tr>
                  <td><?= htmlspecialchars((string) ($row['application_code'] ?: '-')) ?></td>
                  <td><?= htmlspecialchars($row['title']) ?></td>
                  <td><?= htmlspecialchars($row['tenant_name']) ?></td>
                  <td><span class="status-chip"><?= htmlspecialchars(rentalApplicationStatusLabel((string) $row['status'])) ?></span></td>
                  <td><?= htmlspecialchars(date('Y-m-d', strtotime($row['created_at']))) ?></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5">No application data found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="section-card panel-card">
      <h3 style="margin:0 0 14px;font-family:'Sora',sans-serif;">Recent Payments</h3>
      <div class="table-wrap">
        <table class="report-table">
          <thead><tr><th>Property</th><th>Tenant</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead>
          <tbody>
            <?php if ($recentPayments && $recentPayments->num_rows > 0): ?>
              <?php while ($row = $recentPayments->fetch_assoc()): ?>
                <tr>
                  <td><?= htmlspecialchars($row['title']) ?></td>
                  <td><?= htmlspecialchars($row['tenant_name']) ?></td>
                  <td><?= number_format((float) $row['amount_paid'], 2) ?> TZS</td>
                  <td><?= number_format((float) $row['balance_amount'], 2) ?> TZS</td>
                  <td><span class="status-chip"><?= htmlspecialchars(paymentStatusLabel((string) $row['payment_status'])) ?></span></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5">No payment data found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="section-card panel-card">
      <h3 style="margin:0 0 14px;font-family:'Sora',sans-serif;">Recent Maintenance Requests</h3>
      <div class="table-wrap">
        <table class="report-table">
          <thead><tr><th>Subject</th><th>Property</th><th>Tenant</th><th>Priority</th><th>Status</th></tr></thead>
          <tbody>
            <?php if ($recentMaintenance && $recentMaintenance->num_rows > 0): ?>
              <?php while ($row = $recentMaintenance->fetch_assoc()): ?>
                <tr>
                  <td><?= htmlspecialchars($row['subject']) ?></td>
                  <td><?= htmlspecialchars($row['title']) ?></td>
                  <td><?= htmlspecialchars($row['tenant_name']) ?></td>
                  <td><?= htmlspecialchars(ucfirst((string) $row['priority'])) ?></td>
                  <td><span class="status-chip"><?= htmlspecialchars(maintenanceStatusLabel((string) $row['status'])) ?></span></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5">No maintenance data found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </section>
</div>
<?php include 'footer.php'; ?>
