<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'lang_loader.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/account_features.php';
require_once 'includes/system_billing_helper.php';
require_once 'includes/input_validation.php';
if (!isset($_SESSION['user']['id'])) { header('Location: login.php'); exit; }
rentalApplicationEnsureSchema($conn);
systemBillingEnsureSchema($conn);
$userId = (int) $_SESSION['user']['id'];
$trialInfo = ensureUserTrialStatus($conn, $userId);
$stmt = $conn->prepare('SELECT u.id AS user_id, u.name AS user_name, u.email, u.phone AS user_phone, u.subscription_status, u.subscription_plan_name, u.subscription_ends_at, u.verification_badge_status, u.sms_credit_balance, u.user_type, up.name AS profile_name, up.phone AS profile_phone, up.bio, up.profile_pic, up.occupation, up.identity_number, up.document_type, up.emergency_contact_name, up.emergency_contact_phone, up.payment_account_name, up.mpesa_number, up.tigo_pesa_number, up.airtel_money_number, up.bank_name, up.bank_account_name, up.bank_account_number FROM users u LEFT JOIN user_profiles up ON u.id = up.user_id WHERE u.id = ?');
if (!$stmt) {
    error_log('Profile billing-aware query failed, using fallback profile query: ' . $conn->error);
    $stmt = $conn->prepare('SELECT u.id AS user_id, u.name AS user_name, u.email, u.phone AS user_phone, u.user_type, up.name AS profile_name, up.phone AS profile_phone, up.bio, up.profile_pic, up.occupation, up.identity_number, up.document_type, up.emergency_contact_name, up.emergency_contact_phone, up.payment_account_name, up.mpesa_number, up.tigo_pesa_number, up.airtel_money_number, up.bank_name, up.bank_account_name, up.bank_account_number FROM users u LEFT JOIN user_profiles up ON u.id = up.user_id WHERE u.id = ?');
}
if (!$stmt) {
    http_response_code(500);
    exit('Unable to load your profile right now. Please try again shortly.');
}
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$user) exit('User not found.');
$user = array_merge([
    'profile_name' => '',
    'profile_phone' => '',
    'bio' => '',
    'occupation' => '',
    'identity_number' => '',
    'document_type' => '',
    'emergency_contact_name' => '',
    'emergency_contact_phone' => '',
    'payment_account_name' => '',
    'mpesa_number' => '',
    'tigo_pesa_number' => '',
    'airtel_money_number' => '',
    'bank_name' => '',
    'bank_account_name' => '',
    'bank_account_number' => '',
    'profile_pic' => '',
    'subscription_status' => '',
    'subscription_plan_name' => '',
    'subscription_ends_at' => '',
    'verification_badge_status' => 'not_verified',
    'sms_credit_balance' => 0,
    'user_type' => 'tenant',
], $user);
$page_title = 'Your JoyNest Profile';
$nameToDisplay = $user['profile_name'] ?: $user['user_name'];
$phoneToDisplay = $user['profile_phone'] ?: $user['user_phone'];
$profilePic = !empty($user['profile_pic']) ? 'uploads/' . $user['profile_pic'] : 'uploads/sample1.jpeg';
include 'header.php';
?>
<style>
.profile-wrap{max-width:980px;margin:0 auto;display:grid;gap:22px}.profile-grid{display:grid;grid-template-columns:320px minmax(0,1fr);gap:22px}.profile-card{padding:24px}.avatar{width:160px;height:160px;border-radius:36px;object-fit:cover;display:block;margin:0 auto 18px;box-shadow:var(--shell-shadow)}.profile-name{text-align:center;font-family:'Sora',sans-serif;font-size:1.6rem}.muted{text-align:center;color:var(--shell-muted)}.info-list{display:grid;gap:14px}.info-item{padding:16px 18px;border-radius:18px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.settings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.settings-card{padding:18px;border-radius:20px;background:linear-gradient(135deg,var(--shell-brand-soft),transparent);border:1px solid var(--shell-line)}.settings-card h3{margin:0 0 8px;font-family:'Sora',sans-serif;font-size:1.05rem}.settings-card p{margin:0;color:var(--shell-muted)}@media (max-width:900px){.profile-grid{grid-template-columns:1fr}}
</style>
<div class="page-shell profile-wrap">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-user"></i> Personal space</span>
    <h2 class="hero-title">Your JoyNest profile</h2>
    <p class="hero-text">A cleaner profile layout with bigger visuals, easier settings access, and better readability on both desktop and mobile.</p>
  </section>
  <div class="profile-grid">
    <section class="section-card profile-card">
      <img src="<?= htmlspecialchars($profilePic) ?>" alt="Profile photo" class="avatar">
      <div class="profile-name"><?= htmlspecialchars($nameToDisplay) ?></div>
      <div class="muted"><?= htmlspecialchars($user['email']) ?></div>
      <div class="hero-actions" style="justify-content:center;"><a href="edit_profile.php" class="btn-brand">Edit profile</a></div>
    </section>
    <section class="section-card profile-card">
      <div class="info-list">
        <div class="info-item"><strong>Name</strong><div><?= htmlspecialchars($nameToDisplay) ?></div></div>
        <div class="info-item"><strong>Email</strong><div><?= htmlspecialchars($user['email']) ?></div></div>
        <div class="info-item"><strong>Phone</strong><div><?= htmlspecialchars($phoneToDisplay ?: 'Not provided') ?></div></div>
        <div class="info-item"><strong>Verification</strong><div><?= htmlspecialchars(($user['verification_badge_status'] ?? 'not_verified') === 'verified' ? 'Verified Account' : 'Not Verified') ?></div></div>
        <div class="info-item"><strong>Plan Status</strong><div><?= htmlspecialchars(ucfirst((string) ($user['subscription_status'] ?: ($trialInfo['subscription_status'] ?? 'trial')))) ?><?= !empty($user['subscription_plan_name']) ? ' - ' . htmlspecialchars($user['subscription_plan_name']) : '' ?></div></div>
        <div class="info-item"><strong>Plan Ends</strong><div><?= htmlspecialchars(!empty($user['subscription_ends_at']) ? (string) $user['subscription_ends_at'] : 'Trial / not set') ?></div></div>
        <div class="info-item"><strong>SMS Credits</strong><div><?= (int) ($user['sms_credit_balance'] ?? 0) ?></div></div>
        <div class="info-item"><strong>Occupation</strong><div><?= htmlspecialchars(($user['occupation'] ?? '') ?: 'Not provided') ?></div></div>
        <div class="info-item"><strong>Document</strong><div><?= htmlspecialchars(($user['identity_number'] ?? '') !== '' ? joynestDocumentTypeLabel((string) ($user['document_type'] ?? '')) . ' - ' . $user['identity_number'] : 'Not provided') ?></div></div>
        <div class="info-item"><strong>Emergency Contact</strong><div><?= htmlspecialchars((($user['emergency_contact_name'] ?? '') ?: 'Not provided') . (!empty($user['emergency_contact_phone'] ?? '') ? ' - ' . ($user['emergency_contact_phone'] ?? '') : '')) ?></div></div>
        <?php if (($user['user_type'] ?? '') === 'landlord'): ?>
        <div class="info-item"><strong>Payment Receiver Name</strong><div><?= htmlspecialchars(($user['payment_account_name'] ?? '') ?: 'Not provided') ?></div></div>
        <div class="info-item"><strong>M-Pesa</strong><div><?= htmlspecialchars(($user['mpesa_number'] ?? '') ?: 'Not provided') ?></div></div>
        <div class="info-item"><strong>Tigo Pesa</strong><div><?= htmlspecialchars(($user['tigo_pesa_number'] ?? '') ?: 'Not provided') ?></div></div>
        <div class="info-item"><strong>Airtel Money</strong><div><?= htmlspecialchars(($user['airtel_money_number'] ?? '') ?: 'Not provided') ?></div></div>
        <div class="info-item"><strong>Bank Details</strong><div><?= htmlspecialchars(trim((($user['bank_name'] ?? '') ?: '')) . (!empty($user['bank_account_name'] ?? '') ? ' - ' . ($user['bank_account_name'] ?? '') : '') . (!empty($user['bank_account_number'] ?? '') ? ' - ' . ($user['bank_account_number'] ?? '') : '') ?: 'Not provided') ?></div></div>
        <?php endif; ?>
        <div class="info-item"><strong>Bio</strong><div><?= nl2br(htmlspecialchars(($user['bio'] ?? '') ?: 'No bio added yet.')) ?></div></div>
      </div>
      <div class="settings-grid" style="margin-top:18px;">
        <a class="settings-card" href="login_security.php"><h3>Login & Security</h3><p>Manage password and access settings.</p></a>
        <a class="settings-card" href="notifications.php"><h3>Notifications</h3><p>View alerts, messages, and system updates.</p></a>
        <a class="settings-card" href="support.php"><h3>Support</h3><p>Contact JoyNest support when you need help.</p></a>
        <a class="settings-card" href="subscription.php"><h3>Trial & Plan</h3><p>See your 3-month free access status.</p></a>
        <a class="settings-card" href="system_billing.php"><h3>System Billing</h3><p>Review premium-feature and subscription billing records.</p></a>
      </div>
    </section>
  </div>
</div>
<?php include 'footer.php'; ?>
