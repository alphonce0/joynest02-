<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user']['id'])) {
    header('Location: login.php');
    exit;
}

$page_title = 'Privacy Settings';
include 'header.php';
?>
<style>
.privacy-shell{max-width:760px;margin:0 auto;display:grid;gap:18px}.privacy-card{padding:28px}.privacy-section{display:grid;gap:8px;padding:18px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.privacy-section h3{margin:0;font-family:'Sora',sans-serif;font-size:1.08rem}.privacy-section p{margin:0;color:var(--shell-muted);line-height:1.7}
</style>
<div class="page-shell privacy-shell">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-shield-halved"></i> Privacy</span>
    <h2 class="hero-title">Understand how your JoyNest data is handled.</h2>
    <p class="hero-text">This page explains what profile details are shared inside the platform and how booking and location information is used.</p>
  </section>

  <section class="section-card privacy-card">
    <div class="privacy-section">
      <h3>Profile Visibility</h3>
      <p>Your profile details are only shown inside relevant rental and account workflows. Tenants and landlords do not get broad public profile exposure.</p>
    </div>
    <div class="privacy-section">
      <h3>Data Usage</h3>
      <p>JoyNest uses account and booking data to support authentication, rental operations, notifications, and system administration. The platform should not expose or sell that data to third parties.</p>
    </div>
    <div class="privacy-section">
      <h3>Location Privacy</h3>
      <p>Map pages display property coordinates added to listings. Your personal browsing location should not be stored unless you explicitly add location details to a listing or profile.</p>
    </div>
    <div class="privacy-section">
      <h3>Account Deletion</h3>
      <p>If you need account deletion, use the supported admin or support workflow so related rental records can be handled safely.</p>
    </div>
    <div class="hero-actions">
      <a href="profile.php" class="btn-brand-outline">Back to Profile</a>
    </div>
  </section>
</div>
<?php include 'footer.php'; ?>
