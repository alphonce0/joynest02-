<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/lang_loader.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/system_billing_helper.php';

systemBillingEnsureSchema($conn);

$page_title = __('site_title', 'JoyNest');

$total_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT h.id) AS total
    FROM houses h
    LEFT JOIN house_statuses s ON h.status_id = s.id
    LEFT JOIN bookings b ON h.id = b.house_id AND b.status = 'approved'
    WHERE LOWER(s.status_name) = 'available' AND b.id IS NULL
");
$total_stmt->execute();
$total_houses = (int) (($total_stmt->get_result()->fetch_assoc()['total'] ?? 0));

$search = isset($_GET['q']) ? trim($_GET['q']) : '';

$sql = "
    SELECT h.*, hd.price, hd.description, hd.duration_type,
           (SELECT image_url FROM house_images WHERE house_id = h.id LIMIT 1) AS image_url
    FROM houses h
    LEFT JOIN house_details hd ON h.id = hd.house_id
    JOIN house_statuses s ON h.status_id = s.id
    LEFT JOIN bookings b ON h.id = b.house_id AND b.status = 'approved'
    WHERE LOWER(s.status_name) = 'available' AND b.id IS NULL
";
if ($search !== '') {
    $sql .= " AND (h.title LIKE ? OR h.location LIKE ? OR CAST(hd.price AS CHAR) LIKE ?)";
}
$sql .= " GROUP BY h.id ORDER BY 
          CASE WHEN h.premium_until IS NOT NULL AND h.premium_until >= NOW() THEN 1 ELSE 0 END DESC,
          CASE WHEN h.featured_until IS NOT NULL AND h.featured_until >= NOW() THEN 1 ELSE 0 END DESC,
          h.id DESC LIMIT 8";

$stmt = $conn->prepare($sql);
if ($search !== '') {
    $param = "%{$search}%";
    $stmt->bind_param('sss', $param, $param, $param);
}
$stmt->execute();
$result = $stmt->get_result();

$stats = [
    'total_houses' => $total_houses,
    'landlords' => (int) $conn->query("SELECT COUNT(*) FROM users WHERE user_type='landlord'")->fetch_row()[0],
    'bookings' => (int) $conn->query("SELECT COUNT(*) FROM bookings")->fetch_row()[0],
    'cities' => (int) $conn->query("SELECT COUNT(DISTINCT location) FROM houses")->fetch_row()[0],
];

include 'header.php';
?>
<style>
  .home-grid { display:grid; gap:24px; }
  .hero-layout { display:grid; grid-template-columns:minmax(0,1.2fr) minmax(330px,.9fr); gap:22px; align-items:stretch; }
  .hero-side { display:grid; gap:16px; }
  .spotlight-card { padding:22px; border-radius:24px; background:linear-gradient(145deg, rgba(255,255,255,.92), rgba(255,247,252,.96)); border:1px solid var(--shell-line); }
  body.dark-mode .spotlight-card { background:linear-gradient(145deg, rgba(34,24,51,.96), rgba(25,18,38,.96)); }
  .hero-memory { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:14px; margin-top:22px; }
  .memory-box { padding:18px; border-radius:22px; background:var(--shell-card-strong); border:1px solid var(--shell-line); box-shadow:0 10px 24px rgba(18,46,39,.05); }
  .memory-box strong { display:block; font-family:'Sora',sans-serif; font-size:1.08rem; margin-bottom:6px; }
  .search-panel { padding:24px; }
  .search-grid { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:12px; }
  .search-grid input { min-height:56px; border-radius:18px; border:1px solid var(--shell-line); padding:0 16px; background:var(--shell-card-strong); color:var(--shell-text); }
  .listing-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(250px,1fr)); gap:18px; }
  .listing-card { overflow:hidden; border-radius:24px; background:var(--shell-card); border:1px solid var(--shell-line); box-shadow:var(--shell-shadow); transition:transform .22s ease, box-shadow .22s ease; }
  .listing-card:hover { transform:translateY(-6px); }
  .listing-card img { width:100%; height:220px; object-fit:cover; display:block; }
  .listing-body { padding:18px; }
  .listing-meta { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:12px; color:var(--shell-muted); font-size:.9rem; font-weight:700; }
  .listing-title { margin:0 0 10px; font-family:'Sora',sans-serif; font-size:1.28rem; }
  .listing-desc { color:var(--shell-muted); line-height:1.65; min-height:72px; }
  .section-head { display:flex; justify-content:space-between; gap:16px; align-items:end; margin-bottom:12px; }
  .section-head h2 { margin:0; font-family:'Sora',sans-serif; font-size:1.7rem; }
  .mini-note { color:var(--shell-muted); margin:6px 0 0; }
  .dual-audience { display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:18px; }
  .audience-card { padding:24px; border-radius:24px; background:var(--shell-card); border:1px solid var(--shell-line); box-shadow:var(--shell-shadow); }
  .audience-card h3 { margin:0 0 10px; font-family:'Sora',sans-serif; font-size:1.2rem; }
  .audience-card ul { margin:14px 0 0; padding:0; list-style:none; display:grid; gap:10px; }
  .audience-card li { color:var(--shell-muted); display:flex; gap:10px; align-items:flex-start; }
  .audience-card i { color:var(--shell-brand); margin-top:4px; }
  @media (max-width:900px) { .hero-layout,.search-grid { grid-template-columns:1fr; } }
</style>
<div class="page-shell home-grid">
  <section class="section-card page-hero">
    <div class="hero-layout">
      <div>
        <span class="info-pill"><i class="fas fa-house-chimney-heart"></i> <?= htmlspecialchars(__('home_info_pill', 'JoyNest for local houses and modern homes')) ?></span>
        <h2 class="hero-title"><span class="hero-brand">JoyNest</span> <?= htmlspecialchars(__('home_hero_title', 'JoyNest helps you find your happy home faster, directly, and without barriers or intermediaries.')) ?></h2>
        <p class="hero-text"><?= htmlspecialchars(__('home_hero_text', 'JoyNest helps customers discover local houses and modern living spaces in a simple, memorable way. House search becomes easier, preview becomes clearer, and contact with landlords becomes more direct so people can get a home faster and with less stress.')) ?></p>
        <div class="hero-actions">
          <?php if (!isset($_SESSION['user'])): ?>
            <a href="register.php" class="btn-brand"><i class="fas fa-user-plus"></i><?= htmlspecialchars(__('get_started_free', 'Get Started Free')) ?></a>
            <a href="houses.php" class="btn-brand-outline"><i class="fas fa-building"></i><?= htmlspecialchars(__('see_available_houses', 'See Available Houses')) ?></a>
          <?php else: ?>
            <a href="houses.php" class="btn-brand"><i class="fas fa-magnifying-glass"></i><?= htmlspecialchars(__('find_a_house', 'Find a House')) ?></a>
            <a href="dashboard.php" class="btn-brand-outline"><i class="fas fa-chart-line"></i><?= htmlspecialchars(__('open_dashboard', 'Open Dashboard')) ?></a>
          <?php endif; ?>
        </div>
        <div class="hero-memory">
          <div class="memory-box"><strong><?= htmlspecialchars(__('local', 'Local')) ?></strong><span class="mini-note"><?= htmlspecialchars(__('local_text', 'Real housing options that match community needs.')) ?></span></div>
          <div class="memory-box"><strong><?= htmlspecialchars(__('modern', 'Modern')) ?></strong><span class="mini-note"><?= htmlspecialchars(__('modern_text', 'Clear previews and a better digital renting experience.')) ?></span></div>
          <div class="memory-box"><strong><?= htmlspecialchars(__('direct', 'Direct')) ?></strong><span class="mini-note"><?= htmlspecialchars(__('direct_text', 'Fewer delays between customer and landlord.')) ?></span></div>
          <div class="memory-box"><strong><?= htmlspecialchars(__('fast', 'Fast')) ?></strong><span class="mini-note"><?= htmlspecialchars(__('fast_text', 'Search, view, choose, and move forward quickly.')) ?></span></div>
        </div>
      </div>
      <div class="hero-side">
        <div class="spotlight-card">
          <span class="info-pill"><i class="fas fa-bolt"></i> <?= htmlspecialchars(__('joynest_at_a_glance', 'JoyNest at a glance')) ?></span>
          <div class="stat-grid" style="margin-top:16px;">
            <div class="glass-stat"><strong><?= $stats['total_houses'] ?></strong><span><?= htmlspecialchars(__('available_homes', 'Available homes')) ?></span></div>
            <div class="glass-stat"><strong><?= $stats['landlords'] ?></strong><span><?= htmlspecialchars(__('landlords', 'Landlords')) ?></span></div>
            <div class="glass-stat"><strong><?= $stats['bookings'] ?></strong><span><?= htmlspecialchars(__('bookings', 'Bookings')) ?></span></div>
            <div class="glass-stat"><strong><?= $stats['cities'] ?></strong><span><?= htmlspecialchars(__('locations', 'Locations')) ?></span></div>
          </div>
        </div>

      </div>
    </div>
  </section>


  <section class="dual-audience">
    <article class="audience-card">
      <span class="info-pill"><i class="fas fa-user"></i> <?= htmlspecialchars(__('for_house_seekers', 'For house seekers')) ?></span>
      <h3><?= htmlspecialchars(__('search_with_confidence', 'Search with confidence')) ?></h3>
      <p class="mini-note"><?= htmlspecialchars(__('search_with_confidence_text', 'Browse local and modern homes with clear details, better previews, and fewer barriers.')) ?></p>
      <ul>
        <li><i class="fas fa-check-circle"></i><span><?= htmlspecialchars(__('seekers_point_1', 'See homes faster through attractive previews and clear details.')) ?></span></li>
        <li><i class="fas fa-check-circle"></i><span><?= htmlspecialchars(__('seekers_point_2', 'Find locations quickly with search and map support.')) ?></span></li>
        <li><i class="fas fa-check-circle"></i><span><?= htmlspecialchars(__('seekers_point_3', 'Contact landlords directly without unnecessary middlemen.')) ?></span></li>
      </ul>
    </article>
    <article class="audience-card">
      <span class="info-pill"><i class="fas fa-key"></i> <?= htmlspecialchars(__('for_landlords', 'For landlords')) ?></span>
      <h3><?= htmlspecialchars(__('present_houses_beautifully', 'Present houses beautifully')) ?></h3>
      <p class="mini-note"><?= htmlspecialchars(__('present_houses_beautifully_text', 'List local houses and modern homes in a way that attracts serious tenants quickly.')) ?></p>
      <ul>
        <li><i class="fas fa-check-circle"></i><span><?= htmlspecialchars(__('landlords_point_1', 'Show better images and details that build trust.')) ?></span></li>
        <li><i class="fas fa-check-circle"></i><span><?= htmlspecialchars(__('landlords_point_2', 'Manage houses, tenants, and bookings in one place.')) ?></span></li>
        <li><i class="fas fa-check-circle"></i><span><?= htmlspecialchars(__('landlords_point_3', 'Reduce delays and get direct customer interest faster.')) ?></span></li>
      </ul>
    </article>
  </section>

  <section class="section-card search-panel">
    <div class="section-head">
      <div>
        <h2><?= htmlspecialchars(__('search_homes_quickly', 'Search Homes Quickly')) ?></h2>
        <p class="mini-note"><?= htmlspecialchars(__('search_homes_quickly_text', 'Search by location, title, or price and move directly to a house preview page.')) ?></p>
      </div>
      <span class="info-pill"><?= htmlspecialchars(sprintf(__('listings_count', '%d listings'), $total_houses)) ?></span>
    </div>
    <form method="GET" class="search-grid">
      <input type="text" name="q" placeholder="<?= htmlspecialchars(__('search_placeholder_home', 'Search local houses, modern homes, location or price...')) ?>" value="<?= htmlspecialchars($search) ?>">
      <button class="btn-brand" type="submit"><i class="fas fa-magnifying-glass"></i><?= htmlspecialchars(__('search', 'Search')) ?></button>
    </form>
  </section>

  <section>
    <div class="section-head">
      <div>
        <h2><?= htmlspecialchars(__('featured_houses', 'Featured Houses')) ?></h2>
        <p class="mini-note"><?= htmlspecialchars(__('featured_houses_text', 'Memorable listings that help customers see the JoyNest value immediately.')) ?></p>
      </div>
    </div>
    <div class="listing-grid">
      <?php if ($result->num_rows > 0): ?>
        <?php while ($house = $result->fetch_assoc()): ?>
          <?php $image = !empty($house['image_url']) ? $house['image_url'] : 'uploads/sample6.jpg'; $description = trim((string) ($house['description'] ?? __('beautiful_rental_opportunity', 'Beautiful rental opportunity.'))); if (mb_strlen($description) > 110) { $description = mb_substr($description, 0, 107) . '...'; } $isFeatured = !empty($house['featured_until']) && strtotime((string) $house['featured_until']) >= time(); $isPremium = !empty($house['premium_until']) && strtotime((string) $house['premium_until']) >= time(); ?>
          <article class="listing-card">
            <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($house['title']) ?>">
            <div class="listing-body">
              <div class="listing-meta">
                <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($house['location']) ?></span>
                <span><i class="fas fa-wallet"></i> <?= number_format((float) ($house['price'] ?? 0)) ?> TZS</span>
                <?php if ($isFeatured): ?><span><i class="fas fa-star"></i> Featured</span><?php endif; ?>
                <?php if ($isPremium): ?><span><i class="fas fa-crown"></i> Premium</span><?php endif; ?>
              </div>
              <h3 class="listing-title"><?= htmlspecialchars($house['title']) ?></h3>
              <p class="listing-desc"><?= htmlspecialchars($description) ?></p>
              <div class="hero-actions" style="margin-top:14px;">
                <a href="view_house.php?id=<?= (int) $house['id'] ?>" class="btn-brand-outline"><i class="fas fa-eye"></i><?= htmlspecialchars(__('view_house_preview', 'View House Preview')) ?></a>
              </div>
            </div>
          </article>
        <?php endwhile; ?>
      <?php else: ?>
        <div class="section-card" style="padding:26px;">
          <h3 class="listing-title"><?= htmlspecialchars(__('no_homes_found', 'No homes found')) ?></h3>
          <p class="listing-desc"><?= htmlspecialchars(__('no_homes_found_text', 'Try a broader search term or come back after new JoyNest listings are added.')) ?></p>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>
<?php include 'footer.php'; ?>



