<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'lang_loader.php';
include 'includes/db.php';
$page_title = __('page_title_features', 'Platform Features');
include 'header.php';
?>
<style>
.feature-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:18px}.feature-card{padding:22px}.feature-card h3{margin:0 0 10px;font-family:'Outfit',sans-serif}.feature-card p{margin:0;color:var(--shell-muted);line-height:1.65}.feature-icon{width:52px;height:52px;border-radius:16px;display:inline-flex;align-items:center;justify-content:center;background:var(--shell-brand-soft);color:var(--shell-brand);font-size:1.3rem;margin-bottom:14px}
</style>
<div class="page-shell">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-bolt"></i> <?= htmlspecialchars(__('new_feature_pages', 'New feature pages')) ?></span>
    <h2 class="hero-title"><?= htmlspecialchars(__('features_hero_title', 'A stronger platform for tenants, landlords, and admins.')) ?></h2>
    <p class="hero-text"><?= htmlspecialchars(__('features_hero_text', 'This page introduces the core features already in the system and the new experience improvements we can continue expanding from here.')) ?></p>
    <div class="hero-actions">
      <?php if (!empty($_SESSION['user'])): ?>
        <a href="dashboard.php" class="btn-brand"><?= htmlspecialchars(__('dashboard', 'Dashboard')) ?></a>
        <a href="houses.php" class="btn-brand-outline"><?= htmlspecialchars(__('browse_houses', 'Browse Houses')) ?></a>
      <?php else: ?>
        <a href="register.php" class="btn-brand"><?= htmlspecialchars(__('get_started', 'Get Started')) ?></a>
        <a href="subscription.php" class="btn-brand-outline"><?= htmlspecialchars(__('see_trial_offer', 'See Trial Offer')) ?></a>
      <?php endif; ?>
    </div>
  </section>
  <section class="feature-grid">
    <article class="section-card feature-card"><div class="feature-icon"><i class="fas fa-house"></i></div><h3><?= htmlspecialchars(__('feature_smart_listing_title', 'Smarter Listing Layout')) ?></h3><p><?= htmlspecialchars(__('feature_smart_listing_text', 'Cleaner homepage and property browsing cards make it faster to compare homes and find the right match.')) ?></p></article>
    <article class="section-card feature-card"><div class="feature-icon"><i class="fas fa-comments"></i></div><h3><?= htmlspecialchars(__('feature_direct_messaging_title', 'Direct Messaging')) ?></h3><p><?= htmlspecialchars(__('feature_direct_messaging_text', 'Tenants and landlords can communicate around each property without leaving the system.')) ?></p></article>
    <article class="section-card feature-card"><div class="feature-icon"><i class="fas fa-shield-halved"></i></div><h3><?= htmlspecialchars(__('feature_security_title', 'Security Center')) ?></h3><p><?= htmlspecialchars(__('feature_security_text', 'Dedicated security page highlights password health, login settings, and trial-aware account guidance.')) ?></p></article>
    <article class="section-card feature-card"><div class="feature-icon"><i class="fas fa-gift"></i></div><h3><?= htmlspecialchars(__('feature_trial_title', '3-Month Free Trial')) ?></h3><p><?= htmlspecialchars(__('feature_trial_text', 'New users get three months with no subscription charges from first use, making onboarding easier.')) ?></p></article>
    <article class="section-card feature-card"><div class="feature-icon"><i class="fas fa-map-location-dot"></i></div><h3><?= htmlspecialchars(__('feature_map_title', 'Live Map Discovery')) ?></h3><p><?= htmlspecialchars(__('feature_map_text', 'Map-based discovery helps users understand where homes are before they even open a listing.')) ?></p></article>
    <article class="section-card feature-card"><div class="feature-icon"><i class="fas fa-chart-line"></i></div><h3><?= htmlspecialchars(__('feature_dashboard_title', 'Role-Based Dashboards')) ?></h3><p><?= htmlspecialchars(__('feature_dashboard_text', 'Tenants, landlords, and admins each get a more focused control center with the actions they need most.')) ?></p></article>
  </section>
</div>
<?php include 'footer.php'; ?>


