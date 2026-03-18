<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/payment_gateway_helper.php';
require_once 'includes/input_validation.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

rentalApplicationEnsureSchema($conn);

$user = $_SESSION['user'];
$userId = (int) $user['id'];
$userType = (string) $user['user_type'];
$bookingId = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : 0;
$page_title = 'Rent Payments';
$methodOptions = paymentGatewayMethods();
$gatewayModeOptions = paymentGatewayModeOptions();

$bookingFilterSql = '';
$types = '';
$params = [];

if ($userType === 'tenant') {
    $bookingFilterSql .= ' AND b.tenant_id = ?';
    $types .= 'i';
    $params[] = $userId;
} elseif ($userType === 'landlord') {
    $bookingFilterSql .= ' AND h.owner_id = ?';
    $types .= 'i';
    $params[] = $userId;
}

if ($bookingId > 0) {
    $bookingFilterSql .= ' AND b.id = ?';
    $types .= 'i';
    $params[] = $bookingId;
}

$bookingsSql = "
    SELECT b.id, b.status, b.start_date, b.end_date, h.title, h.location, h.owner_id,
           b.tenant_id, r.room_name, COALESCE(hd.price, 0) AS price
    FROM bookings b
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    LEFT JOIN house_details hd ON hd.house_id = h.id
    WHERE 1=1 {$bookingFilterSql}
    ORDER BY b.created_at DESC
";
$stmt = $conn->prepare($bookingsSql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$paymentsSql = "
    SELECT rp.*, h.title, r.room_name, u.name AS tenant_name
    FROM rent_payments rp
    JOIN bookings b ON b.id = rp.booking_id
    JOIN houses h ON h.id = b.house_id
    LEFT JOIN rooms r ON r.id = b.room_id
    JOIN users u ON u.id = rp.tenant_id
    WHERE 1=1
";
$paymentsTypes = '';
$paymentsParams = [];
if ($userType === 'tenant') {
    $paymentsSql .= ' AND rp.tenant_id = ?';
    $paymentsTypes .= 'i';
    $paymentsParams[] = $userId;
} elseif ($userType === 'landlord') {
    $paymentsSql .= ' AND rp.landlord_id = ?';
    $paymentsTypes .= 'i';
    $paymentsParams[] = $userId;
}
if ($bookingId > 0) {
    $paymentsSql .= ' AND rp.booking_id = ?';
    $paymentsTypes .= 'i';
    $paymentsParams[] = $bookingId;
}
$paymentsSql .= ' ORDER BY rp.created_at DESC';
$paymentStmt = $conn->prepare($paymentsSql);
if ($paymentsTypes !== '') {
    $paymentStmt->bind_param($paymentsTypes, ...$paymentsParams);
}
$paymentStmt->execute();
$payments = $paymentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$paymentStmt->close();

$totalPaid = 0.0;
$totalBalance = 0.0;
$overdueCount = 0;
foreach ($payments as $payment) {
    $totalPaid += (float) $payment['amount_paid'];
    $totalBalance += (float) $payment['balance_amount'];
    if (($payment['payment_status'] ?? '') === 'overdue') {
        $overdueCount++;
    }
}

include 'header.php';
?>
<style>
.payments-stack{display:grid;gap:22px}.summary-grid,.payments-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.payment-card,.form-card{padding:22px}.table-wrap{overflow:auto}.payment-table{width:100%;border-collapse:collapse}.payment-table th,.payment-table td{padding:14px 12px;border-bottom:1px solid var(--shell-line);text-align:left}.payment-table th{font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:var(--shell-muted)}.status-chip{display:inline-flex;padding:6px 10px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.form-grid{display:grid;gap:12px}.two-col{display:grid;grid-template-columns:1fr 1fr;gap:12px}.payment-hint{padding:14px 16px;border-radius:18px;background:var(--shell-card-strong);border:1px solid var(--shell-line);color:var(--shell-muted)}.payment-hint strong{color:var(--shell-text)}@media (max-width:800px){.two-col{grid-template-columns:1fr}}
</style>
<div class="page-shell payments-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-wallet"></i> Rent payments</span>
    <h2 class="hero-title">Track rent paid, balance, due dates, and payment history.</h2>
    <p class="hero-text">This payment center supports manual records and sandbox payment integration now, with payment methods ready for M-Pesa, Tigo Pesa, Airtel Money, bank transfer, and cash. Real APIs can be connected later on the same flow.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="summary-grid">
    <div class="glass-stat"><strong><?= count($payments) ?></strong><span>Payment records</span></div>
    <div class="glass-stat"><strong><?= number_format($totalPaid, 2) ?></strong><span>Total paid (TZS)</span></div>
    <div class="glass-stat"><strong><?= number_format($totalBalance, 2) ?></strong><span>Total balance (TZS)</span></div>
    <div class="glass-stat"><strong><?= $overdueCount ?></strong><span>Overdue records</span></div>
  </section>

  <?php if ($userType !== 'tenant'): ?>
    <section class="section-card form-card">
      <h3 style="margin:0 0 14px;font-family:'Sora',sans-serif;">Record payment</h3>
      <p class="mini-note" style="margin:0 0 14px;">Use `Manual Record` for offline payments, or `Sandbox Integration` to simulate mobile money/bank flow before real API credentials are added.</p>
      <form method="POST" action="payment_action.php" class="form-grid">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <label for="booking_id">Application / Lease</label>
        <select id="booking_id" name="booking_id" required>
          <option value="">Select application</option>
          <?php foreach ($bookings as $booking): ?>
            <?php $targetLabel = !empty($booking['room_name']) ? $booking['room_name'] . ' / ' . $booking['title'] : $booking['title']; ?>
            <option value="<?= (int) $booking['id'] ?>" data-price="<?= htmlspecialchars((string) number_format((float) $booking['price'], 2, '.', '')) ?>" <?= $bookingId === (int) $booking['id'] ? 'selected' : '' ?>><?= htmlspecialchars($targetLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="payment-hint">
          <strong>Expected rent:</strong> <span id="expected_rent_amount">Select an application</span>
        </div>
        <div class="two-col">
          <div>
            <label for="amount_paid">Amount paid</label>
            <input id="amount_paid" type="number" step="0.01" min="0" name="amount_paid" required>
          </div>
          <div>
            <label for="balance_amount">Balance amount</label>
            <input id="balance_amount" type="number" step="0.01" min="0" name="balance_amount" required readonly>
          </div>
        </div>
        <div class="two-col">
          <div>
            <label for="gateway_mode">Integration mode</label>
            <select id="gateway_mode" name="gateway_mode" required>
              <?php foreach ($gatewayModeOptions as $modeValue => $modeLabel): ?>
                <option value="<?= htmlspecialchars($modeValue) ?>"><?= htmlspecialchars($modeLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="payment_method">Payment method</label>
            <select id="payment_method" name="payment_method" required>
              <?php foreach ($methodOptions as $methodValue => $config): ?>
                <option value="<?= htmlspecialchars($methodValue) ?>"><?= htmlspecialchars($config['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="payment_status">Status</label>
            <select id="payment_status" name="payment_status" required>
              <option value="paid">Paid</option>
              <option value="partial">Partial</option>
              <option value="unpaid">Unpaid</option>
              <option value="overdue">Overdue</option>
            </select>
          </div>
        </div>
        <div class="two-col">
          <div>
            <label for="payer_phone">Payer phone</label>
            <input id="payer_phone" type="text" name="payer_phone" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone>
          </div>
          <div style="display:flex;align-items:end;">
            <label style="display:flex;gap:10px;align-items:center;font-weight:700;">
              <input type="checkbox" name="auto_confirm_sandbox" value="1" checked>
              Auto-confirm sandbox payment
            </label>
          </div>
        </div>
        <div class="two-col">
          <div>
            <label for="due_date">Due date</label>
            <input id="due_date" type="date" name="due_date">
          </div>
          <div>
            <label for="paid_on">Paid on</label>
            <input id="paid_on" type="date" name="paid_on">
          </div>
        </div>
        <label for="transaction_reference">Transaction reference</label>
        <input id="transaction_reference" type="text" name="transaction_reference" placeholder="M-Pesa code, bank ref, receipt number">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes" rows="4" placeholder="Deposit, monthly rent, arrears settlement, etc."></textarea>
        <div class="hero-actions" style="margin-top:0;">
          <button class="btn-brand" type="submit">Save Payment</button>
        </div>
      </form>
    </section>
  <?php endif; ?>

  <section class="section-card payment-card">
    <div class="section-head">
      <div>
        <h2>Payment History</h2>
        <p class="mini-note">All recorded rent payments, balances, due dates, and payment methods.</p>
      </div>
    </div>
    <div class="table-wrap">
      <?php if ($payments): ?>
        <table class="payment-table">
          <thead>
            <tr>
              <th>Property</th>
              <th>Tenant</th>
              <th>Amount Paid</th>
              <th>Balance</th>
              <th>Status</th>
              <th>Gateway</th>
              <th>Method</th>
              <th>Due Date</th>
              <th>Paid On</th>
              <th>Reference</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($payments as $payment): ?>
              <?php $targetLabel = !empty($payment['room_name']) ? $payment['room_name'] . ' / ' . $payment['title'] : $payment['title']; ?>
              <tr>
                <td><?= htmlspecialchars($targetLabel) ?></td>
                <td><?= htmlspecialchars($payment['tenant_name']) ?></td>
                <td><?= number_format((float) $payment['amount_paid'], 2) ?> TZS</td>
                <td><?= number_format((float) $payment['balance_amount'], 2) ?> TZS</td>
                <td><span class="status-chip"><?= htmlspecialchars(paymentStatusLabel((string) $payment['payment_status'])) ?></span></td>
                <td>
                  <span class="status-chip"><?= htmlspecialchars(paymentGatewayStatusLabel((string) ($payment['gateway_status'] ?? 'manual'))) ?></span>
                  <div class="mini-note"><?= htmlspecialchars((string) ($payment['gateway_name'] ?: ucfirst((string) ($payment['gateway_mode'] ?? 'manual')))) ?></div>
                </td>
                <td><?= htmlspecialchars(str_replace('_', ' ', (string) $payment['payment_method'])) ?></td>
                <td><?= htmlspecialchars((string) ($payment['due_date'] ?: '-')) ?></td>
                <td><?= htmlspecialchars((string) ($payment['paid_on'] ?: '-')) ?></td>
                <td><?= htmlspecialchars((string) ($payment['transaction_reference'] ?: '-')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="mini-note">No payment records found yet.</p>
      <?php endif; ?>
    </div>
  </section>
</div>
<script>
const bookingSelect = document.getElementById('booking_id');
const amountPaidInput = document.getElementById('amount_paid');
const balanceAmountInput = document.getElementById('balance_amount');
const expectedRentAmount = document.getElementById('expected_rent_amount');

function selectedBookingPrice() {
  const selectedOption = bookingSelect.options[bookingSelect.selectedIndex];
  if (!selectedOption) {
    return 0;
  }

  return parseFloat(selectedOption.dataset.price || '0') || 0;
}

function updatePaymentBalance() {
  const expectedRent = selectedBookingPrice();
  const amountPaid = parseFloat(amountPaidInput.value || '0') || 0;
  const balance = Math.max(0, expectedRent - amountPaid);

  expectedRentAmount.textContent = expectedRent > 0
    ? `${expectedRent.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} TZS`
    : 'Select an application';
  balanceAmountInput.value = expectedRent > 0 || amountPaid > 0
    ? balance.toFixed(2)
    : '';
}

bookingSelect.addEventListener('change', updatePaymentBalance);
amountPaidInput.addEventListener('input', updatePaymentBalance);
updatePaymentBalance();

document.querySelectorAll('[data-tz-phone]').forEach((input) => {
  input.addEventListener('blur', (event) => {
    const digits = event.target.value.replace(/\D+/g, '');
    if (digits === '') {
      event.target.value = '';
      return;
    }
    event.target.value = digits.startsWith('255') ? digits : '255' + digits.replace(/^0+/, '');
  });
});
</script>
<?php include 'footer.php'; ?>
