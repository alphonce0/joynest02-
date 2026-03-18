<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/payment_gateway_helper.php';
require_once 'includes/system_billing_helper.php';
require_once 'includes/account_features.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

systemBillingEnsureSchema($conn);
rentalApplicationEnsureSchema($conn);

$user = $_SESSION['user'];
$userId = (int) $user['id'];
$userType = (string) $user['user_type'];
$page_title = 'System Billing';
$trialInfo = ensureUserTrialStatus($conn, $userId);

$catalogSql = "SELECT * FROM system_billing_items WHERE is_active = 1 AND (target_role = 'all' OR target_role = ?) ORDER BY amount ASC";
$catalogStmt = $conn->prepare($catalogSql);
$catalogStmt->bind_param('s', $userType);
$catalogStmt->execute();
$catalog = $catalogStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$catalogStmt->close();

$paymentsSql = "
    SELECT sbp.*, u.name AS customer_name, recorder.name AS recorded_by_name
    FROM system_billing_payments sbp
    JOIN users u ON u.id = sbp.user_id
    LEFT JOIN users recorder ON recorder.id = sbp.recorded_by_user_id
";
$types = '';
$params = [];
if ($userType !== 'admin') {
    $paymentsSql .= ' WHERE sbp.user_id = ?';
    $types = 'i';
    $params[] = $userId;
}
$paymentsSql .= ' ORDER BY sbp.created_at DESC';
$paymentsStmt = $conn->prepare($paymentsSql);
if ($types !== '') {
    $paymentsStmt->bind_param($types, ...$params);
}
$paymentsStmt->execute();
$billingPayments = $paymentsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$paymentsStmt->close();

$houseOptions = [];
if (in_array($userType, ['admin', 'landlord'], true)) {
    if ($userType === 'admin') {
        $houseResult = $conn->query("SELECT h.id, h.title, u.name AS owner_name FROM houses h JOIN users u ON u.id = h.owner_id ORDER BY h.title ASC");
        $houseOptions = $houseResult ? $houseResult->fetch_all(MYSQLI_ASSOC) : [];
    } else {
        $houseStmt = $conn->prepare("SELECT id, title FROM houses WHERE owner_id = ? ORDER BY title ASC");
        $houseStmt->bind_param('i', $userId);
        $houseStmt->execute();
        $houseOptions = $houseStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $houseStmt->close();
    }
}

$users = [];
if ($userType === 'admin') {
    $usersResult = $conn->query("SELECT id, name, email, user_type FROM users ORDER BY name ASC");
    $users = $usersResult ? $usersResult->fetch_all(MYSQLI_ASSOC) : [];
}

$totalPaid = 0.0;
$totalOutstanding = 0.0;
foreach ($billingPayments as $payment) {
    if (($payment['payment_status'] ?? '') === 'paid') {
        $totalPaid += (float) $payment['amount'];
    } else {
        $totalOutstanding += (float) $payment['amount'];
    }
}

include 'header.php';
?>
<style>
.billing-stack{display:grid;gap:22px}.summary-grid,.catalog-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.billing-card,.form-card{padding:22px}.catalog-card{padding:20px;border-radius:22px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.catalog-card h3{margin:0 0 10px;font-family:'Sora',sans-serif}.catalog-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700;margin-top:10px}.form-grid{display:grid;gap:12px}.two-col{display:grid;grid-template-columns:1fr 1fr;gap:12px}.table-wrap{overflow:auto}.billing-table{width:100%;border-collapse:collapse}.billing-table th,.billing-table td{padding:14px 12px;border-bottom:1px solid var(--shell-line);text-align:left}.billing-table th{font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:var(--shell-muted)}.status-chip{display:inline-flex;padding:6px 10px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}@media (max-width:800px){.two-col{grid-template-columns:1fr}}
</style>
<div class="page-shell billing-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-credit-card"></i> System billing</span>
    <h2 class="hero-title">Separate premium features and subscription billing from rent.</h2>
    <p class="hero-text">Use this page for subscription plans, featured listings, verification, SMS bundles, and other platform services. Rent remains inside the rent payment center.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="summary-grid">
    <div class="glass-stat"><strong><?= htmlspecialchars(ucfirst((string) ($trialInfo['subscription_status'] ?? 'trial'))) ?></strong><span>Current plan status</span></div>
    <div class="glass-stat"><strong><?= count($billingPayments) ?></strong><span>System billing records</span></div>
    <div class="glass-stat"><strong><?= number_format($totalPaid, 2) ?></strong><span>Paid service value (TZS)</span></div>
    <div class="glass-stat"><strong><?= number_format($totalOutstanding, 2) ?></strong><span>Open service value (TZS)</span></div>
  </section>

  <section class="catalog-grid">
    <?php foreach ($catalog as $item): ?>
      <article class="catalog-card">
        <h3><?= htmlspecialchars($item['item_name']) ?></h3>
        <p class="mini-note"><?= htmlspecialchars((string) $item['description']) ?></p>
        <div class="catalog-meta">
          <span><?= htmlspecialchars(systemBillingTypeLabel((string) $item['billing_type'])) ?></span>
          <span><?= htmlspecialchars(systemBillingCycleLabel((string) $item['billing_cycle'])) ?></span>
          <span><?= number_format((float) $item['amount'], 2) ?> TZS</span>
        </div>
      </article>
    <?php endforeach; ?>
  </section>

  <?php if (in_array($userType, ['admin', 'landlord'], true)): ?>
    <section class="section-card form-card">
      <h3 style="margin:0 0 14px;font-family:'Sora',sans-serif;">Record system billing manually</h3>
      <p class="mini-note" style="margin:0 0 14px;">For now this module is manual. Later we can connect direct in-app payment for premium features and subscriptions without touching rent records.</p>
      <form method="POST" action="system_billing_action.php" class="form-grid">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <?php if ($userType === 'admin'): ?>
          <label for="user_id">Customer account</label>
          <select id="user_id" name="user_id" required>
            <option value="">Select user</option>
            <?php foreach ($users as $account): ?>
              <option value="<?= (int) $account['id'] ?>"><?= htmlspecialchars($account['name'] . ' (' . $account['user_type'] . ') - ' . $account['email']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <label for="billing_item_id">Billing item</label>
        <select id="billing_item_id" name="billing_item_id">
          <option value="">Custom item</option>
          <?php foreach ($catalog as $item): ?>
            <option value="<?= (int) $item['id'] ?>"><?= htmlspecialchars($item['item_name']) ?> - <?= number_format((float) $item['amount'], 2) ?> TZS</option>
          <?php endforeach; ?>
        </select>
        <div class="two-col">
          <div>
            <label for="target_house_id">Target house</label>
            <select id="target_house_id" name="target_house_id">
              <option value="">Not required for this item</option>
              <?php foreach ($houseOptions as $house): ?>
                <option value="<?= (int) $house['id'] ?>"><?= htmlspecialchars($house['title'] . (!empty($house['owner_name']) ? ' - ' . $house['owner_name'] : '')) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="item_name">Item name</label>
            <input id="item_name" type="text" name="item_name" placeholder="Featured Listing, Verification, Plan Upgrade">
          </div>
          <div>
            <label for="billing_type">Billing type</label>
            <select id="billing_type" name="billing_type" required>
              <option value="subscription">Subscription</option>
              <option value="premium_listing">Premium Listing</option>
              <option value="featured_listing">Featured Listing</option>
              <option value="verification">Verification</option>
              <option value="sms_bundle">SMS Bundle</option>
              <option value="other">Other Service</option>
            </select>
          </div>
        </div>
        <div class="two-col">
          <div>
            <label for="amount">Amount</label>
            <input id="amount" type="number" step="0.01" min="0" name="amount" required>
          </div>
          <div>
            <label for="payment_method">Payment method</label>
            <select id="payment_method" name="payment_method" required>
              <?php foreach (paymentGatewayMethods() as $methodValue => $config): ?>
                <option value="<?= htmlspecialchars($methodValue) ?>"><?= htmlspecialchars($config['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="two-col">
          <div>
            <label for="payment_status">Payment status</label>
            <select id="payment_status" name="payment_status" required>
              <option value="paid">Paid</option>
              <option value="partial">Partial</option>
              <option value="unpaid">Unpaid</option>
              <option value="overdue">Overdue</option>
            </select>
          </div>
          <div>
            <label for="transaction_reference">Reference</label>
            <input id="transaction_reference" type="text" name="transaction_reference" placeholder="Receipt number or manual ref">
          </div>
        </div>
        <div class="two-col">
          <div>
            <label for="starts_on">Starts on</label>
            <input id="starts_on" type="date" name="starts_on">
          </div>
          <div>
            <label for="ends_on">Ends on</label>
            <input id="ends_on" type="date" name="ends_on">
          </div>
        </div>
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes" rows="4" placeholder="Manual service activation notes, plan term, feature scope, or billing comments"></textarea>
        <div class="hero-actions" style="margin-top:0;">
          <button class="btn-brand" type="submit">Save System Billing</button>
        </div>
      </form>
    </section>
  <?php endif; ?>

  <section class="section-card billing-card">
    <div class="section-head">
      <div>
        <h2>Billing History</h2>
        <p class="mini-note">Platform services, premium features, and subscription records only.</p>
      </div>
    </div>
    <div class="table-wrap">
      <?php if ($billingPayments): ?>
        <table class="billing-table">
          <thead>
            <tr>
              <th>Item</th>
              <th>Type</th>
              <th>Account</th>
              <th>Amount</th>
              <th>Status</th>
              <th>Activation</th>
              <th>Method</th>
              <th>Period</th>
              <th>Reference</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($billingPayments as $payment): ?>
              <tr>
                <td>
                  <?= htmlspecialchars($payment['item_name']) ?>
                  <div class="mini-note"><?= htmlspecialchars((string) ($payment['recorded_by_name'] ? 'Recorded by ' . $payment['recorded_by_name'] : '')) ?></div>
                </td>
                <td><?= htmlspecialchars(systemBillingTypeLabel((string) $payment['billing_type'])) ?></td>
                <td><?= htmlspecialchars($payment['customer_name']) ?></td>
                <td><?= number_format((float) $payment['amount'], 2) ?> TZS</td>
                <td><span class="status-chip"><?= htmlspecialchars(paymentStatusLabel((string) $payment['payment_status'])) ?></span></td>
                <td><span class="status-chip"><?= htmlspecialchars(systemBillingActivationLabel((string) ($payment['activation_status'] ?? 'pending'))) ?></span></td>
                <td><?= htmlspecialchars(str_replace('_', ' ', (string) $payment['payment_method'])) ?></td>
                <td><?= htmlspecialchars((string) ($payment['starts_on'] ?: '-')) ?><?= !empty($payment['ends_on']) ? ' to ' . htmlspecialchars((string) $payment['ends_on']) : '' ?></td>
                <td><?= htmlspecialchars((string) ($payment['transaction_reference'] ?: '-')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="mini-note">No system billing records found yet.</p>
      <?php endif; ?>
    </div>
  </section>
</div>
<?php include 'footer.php'; ?>
