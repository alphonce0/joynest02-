<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/account_features.php';
include 'includes/system_billing_helper.php';
if (!isset($_SESSION['user'])) { header('Location: login.php'); exit; }
$trialInfo = ensureUserTrialStatus($conn, (int) $_SESSION['user']['id']);
$userId = (int) $_SESSION['user']['id'];
$userType = (string) $_SESSION['user']['user_type'];
systemBillingEnsureSchema($conn);
$billingSummaryStmt = $conn->prepare("SELECT COUNT(*) AS total_records, COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN amount ELSE 0 END),0) AS total_paid FROM system_billing_payments WHERE user_id = ?");
$billingSummaryStmt->bind_param('i', $userId);
$billingSummaryStmt->execute();
$billingSummary = $billingSummaryStmt->get_result()->fetch_assoc();
$billingSummaryStmt->close();
$planStmt = $conn->prepare("SELECT item_name, amount, billing_cycle, description FROM system_billing_items WHERE is_active = 1 AND billing_type = 'subscription' AND (target_role = 'all' OR target_role = ?) ORDER BY amount ASC LIMIT 3");
$planStmt->bind_param('s', $userType);
$planStmt->execute();
$planOptions = $planStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$planStmt->close();
$page_title = 'Plans & Trial';
include 'header.php';
?>
<style>
.plan-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px}.plan-card{padding:24px}.plan-card h3{margin:0 0 10px;font-family:'Outfit',sans-serif}.price{font-size:2.3rem;font-family:'Outfit',sans-serif;margin:12px 0}.plan-card p{color:var(--shell-muted);line-height:1.65;margin:0}.offer-banner{padding:20px;border-radius:20px;background:linear-gradient(135deg,rgba(201,123,54,.18),rgba(29,107,95,.12));border:1px solid var(--shell-line)}
</style>
<div class="page-shell">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-gift"></i> First-use offer</span>
    <h2 class="hero-title">Three months with no subscription fee.</h2>
    <p class="hero-text">Every new account starts with a free 3-month period. That means no subscription payment is required during your first use window.</p>
  </section>
  <section class="offer-banner">
    <strong style="font-size:1.1rem;">Your current status: <?= htmlspecialchars(ucfirst($trialInfo['subscription_status'])) ?></strong>
    <p class="hero-text" style="margin-top:8px;">Trial started on <?= htmlspecialchars(date('F j, Y', strtotime($trialInfo['trial_started_at']))) ?> and ends on <?= htmlspecialchars(date('F j, Y', strtotime($trialInfo['trial_ends_at']))) ?>. Days left: <?= (int) $trialInfo['days_left'] ?>.</p>
  </section>
  <section class="plan-grid">
    <article class="section-card plan-card"><h3>Billing Records</h3><div class="price"><?= (int) ($billingSummary['total_records'] ?? 0) ?></div><p>Manual premium-feature or subscription records currently linked to your account.</p></article>
    <article class="section-card plan-card"><h3>Paid Service Value</h3><div class="price"><?= number_format((float) ($billingSummary['total_paid'] ?? 0), 0) ?></div><p>Total paid platform-service value recorded so far in TZS.</p></article>
    <article class="section-card plan-card"><h3>Billing Workspace</h3><div class="price">Ready</div><p>System billing is now separated from rent payments so premium features can grow safely later.</p></article>
  </section>
  <section class="plan-grid">
    <article class="section-card plan-card"><h3>Starter Trial</h3><div class="price">Free</div><p>Includes listing, browsing, messaging, rental applications, and account access during your first 3 months.</p></article>
    <?php foreach ($planOptions as $plan): ?>
      <article class="section-card plan-card">
        <h3><?= htmlspecialchars($plan['item_name']) ?></h3>
        <div class="price"><?= number_format((float) $plan['amount'], 0) ?> TZS</div>
        <p><?= htmlspecialchars($plan['description']) ?> Billing cycle: <?= htmlspecialchars(ucfirst((string) $plan['billing_cycle'])) ?>.</p>
      </article>
    <?php endforeach; ?>
  </section>
  <div class="hero-actions">
    <a href="system_billing.php" class="btn-brand">Open System Billing</a>
  </div>
</div>
<?php include 'footer.php'; ?>

