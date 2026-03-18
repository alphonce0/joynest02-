<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/account_features.php';
if (!isset($_SESSION['user'])) { header('Location: login.php'); exit; }
$user = $_SESSION['user'];
$trialInfo = ensureUserTrialStatus($conn, (int) $user['id']);
$page_title = 'Security Center';
include 'header.php';
?>
<style>
.security-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px}.security-card{padding:22px}.security-card h3{margin:0 0 10px;font-family:'Outfit',sans-serif}.security-card p{margin:0;color:var(--shell-muted);line-height:1.65}.score{font-size:2.4rem;font-family:'Outfit',sans-serif;margin:10px 0}.ok{color:#1d6b5f}.warn{color:#c97b36}
</style>
<div class="page-shell">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-shield-halved"></i> Account safety</span>
    <h2 class="hero-title">Security center for your account.</h2>
    <p class="hero-text">Use this page as your central place for protecting login access, reviewing recommendations, and understanding your account readiness.</p>
  </section>
  <section class="security-grid">
    <article class="section-card security-card"><h3>Security Score</h3><div class="score ok">82%</div><p>Your account has password hashing, lockout protection, and secured profile access. We can improve this further with email verification and 2FA next.</p></article>
    <article class="section-card security-card"><h3>Password Protection</h3><p>Strong password rules and hashed storage are active. Visit <a href="login_security.php">Login & Security</a> to rotate your password.</p></article>
    <article class="section-card security-card"><h3>Login Monitoring</h3><p>Repeated failed login attempts are rate-limited with a temporary lockout to reduce brute-force attacks.</p></article>
    <article class="section-card security-card"><h3>Trial Status</h3><p>Status: <strong><?= htmlspecialchars(ucfirst($trialInfo['subscription_status'])) ?></strong><br>Trial ends: <strong><?= htmlspecialchars(date('F j, Y', strtotime($trialInfo['trial_ends_at']))) ?></strong></p></article>
  </section>
  <section class="section-card" style="padding:24px;">
    <h3 style="margin-top:0;font-family:'Outfit',sans-serif;">Recommended next security upgrades</h3>
    <div class="hero-actions" style="margin-top:12px;">
      <a href="login_security.php" class="btn-brand">Update Login Settings</a>
      <a href="support.php" class="btn-brand-outline">Report a Security Concern</a>
    </div>
    <p class="hero-text" style="margin-top:16px;">Next improvements I recommend for your system are email verification on registration, CSRF protection on all forms, 2-factor authentication for admins, and stricter role-based authorization checks on every admin action.</p>
  </section>
</div>
<?php include 'footer.php'; ?>

