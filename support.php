<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
include 'lang_loader.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int) $_SESSION['user']['id'];
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    joynestRequireCsrfOrAbort('support.php');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($subject !== '' && $message !== '') {
        $stmt = $conn->prepare('INSERT INTO support_messages (user_id, subject, message) VALUES (?, ?, ?)');
        $stmt->bind_param('iss', $user_id, $subject, $message);
        $stmt->execute();
        $stmt->close();
        $success = $lang['success_message_sent'] ?? 'Your message has been sent to the admin.';
    } else {
        $error = $lang['error_fill_all_fields'] ?? 'Please fill in all fields.';
    }
}

$page_title = $lang['page_title_support'] ?? 'Customer Support';
include 'header.php';
?>
<style>
.support-layout{display:grid;gap:22px}.support-card{padding:26px}.support-card h3{margin:0 0 10px;font-family:'Sora',sans-serif}.support-card p{margin:0;color:var(--shell-muted);line-height:1.7}.support-form{display:grid;gap:14px;margin-top:18px}.status-note{padding:14px 16px;border-radius:16px;font-weight:800}.status-note.success{background:rgba(41,132,90,.12);color:#25684b}.status-note.error{background:rgba(195,62,62,.12);color:#9f2f2f}.support-grid{display:grid;grid-template-columns:1.1fr .9fr;gap:18px}.support-tips{padding:24px}.support-tips ul{margin:12px 0 0;padding-left:18px;color:var(--shell-muted);line-height:1.8}@media (max-width:900px){.support-grid{grid-template-columns:1fr}}
</style>
<div class="page-shell support-layout">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-life-ring"></i> Customer support</span>
    <h2 class="hero-title">Get help from <span class="brand-joynest">JoyNest</span> support.</h2>
    <p class="hero-text">Send questions, report issues, or ask for help with bookings, houses, messaging, or your account. This page now matches the main system design and keeps support simple to use.</p>
  </section>

  <?php if ($success): ?>
    <div class="status-note success"><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="status-note error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <section class="support-grid">
    <article class="section-card support-card">
      <h3><?= htmlspecialchars($lang['customer_support'] ?? 'Customer Support') ?></h3>
      <p>Tell us what you need and the admin team can respond through the system.</p>
      <form method="POST" class="support-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <label class="form-label" for="subject"><?= htmlspecialchars($lang['subject'] ?? 'Subject') ?></label>
        <input type="text" name="subject" id="subject" placeholder="<?= htmlspecialchars($lang['enter_subject'] ?? 'Enter subject') ?>" required>
        <label class="form-label" for="message"><?= htmlspecialchars($lang['message'] ?? 'Message') ?></label>
        <textarea name="message" id="message" rows="6" placeholder="<?= htmlspecialchars($lang['describe_issue'] ?? 'Describe your issue...') ?>" required></textarea>
        <div class="hero-actions" style="margin-top:6px;">
          <button type="submit" class="btn-brand"><?= htmlspecialchars($lang['send_to_admin'] ?? 'Send to Admin') ?></button>
          <a href="dashboard.php" class="btn-brand-outline"><?= htmlspecialchars($lang['go_back_dashboard'] ?? 'Go Back to Dashboard') ?></a>
        </div>
      </form>
    </article>

    <article class="section-card support-tips">
      <h3>Before You Send</h3>
      <p>Including a few clear details helps the support team answer faster.</p>
      <ul>
        <li>Write the page name where the problem happened.</li>
        <li>Mention whether you are a tenant, landlord, or admin.</li>
        <li>Describe what you expected and what actually happened.</li>
        <li>Add booking or house details if the issue is related to a listing.</li>
      </ul>
    </article>
  </section>
</div>
<?php include 'footer.php'; ?>
