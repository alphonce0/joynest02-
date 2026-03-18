<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'lang_loader.php';
include 'includes/system_billing_helper.php';

$statuses = [];
systemBillingEnsureSchema($conn);

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

$page_title = $lang['browse_houses'] ?? 'Browse Houses';
$query = isset($_GET['query']) ? trim($_GET['query']) : '';
$status = isset($_GET['status']) ? strtolower(trim($_GET['status'])) : 'all';
$min_price = isset($_GET['min_price']) ? (float) $_GET['min_price'] : 0;
$max_price = isset($_GET['max_price']) ? (float) $_GET['max_price'] : 0;

$rental_type = isset($_GET['rental_type']) ? strtolower(trim($_GET['rental_type'])) : 'all';

$sql = "SELECT h.id, h.title, h.location, h.rental_type, h.featured_until, h.premium_until, hs.status_name, hd.price, hd.description,
               (SELECT COUNT(*) FROM rooms r JOIN house_statuses rhs ON rhs.id = r.status_id WHERE r.house_id = h.id) AS room_count,
               (SELECT COUNT(*) FROM rooms r JOIN house_statuses rhs ON rhs.id = r.status_id WHERE r.house_id = h.id AND LOWER(rhs.status_name) = 'available') AS available_room_count,
               (SELECT image_url FROM house_images WHERE house_id = h.id LIMIT 1) AS image_url
        FROM houses h
        JOIN house_statuses hs ON h.status_id = hs.id
        LEFT JOIN house_details hd ON h.id = hd.house_id
        WHERE 1 = 1";
$params = [];
$types = '';

if ($query !== '') {
    $sql .= " AND (h.title LIKE ? OR h.location LIKE ? OR hd.description LIKE ?)";
    $q = "%{$query}%";
    $params[] = $q;
    $params[] = $q;
    $params[] = $q;
    $types .= 'sss';
}

if ($status !== 'all') {
    $sql .= " AND LOWER(hs.status_name) = ?";
    $params[] = $status;
    $types .= 's';
}

if ($rental_type !== 'all') {
    $sql .= " AND LOWER(h.rental_type) = ?";
    $params[] = $rental_type;
    $types .= 's';
}

if ($min_price > 0) {
    $sql .= " AND hd.price >= ?";
    $params[] = $min_price;
    $types .= 'd';
}

if ($max_price > 0) {
    $sql .= " AND hd.price <= ?";
    $params[] = $max_price;
    $types .= 'd';
}

$sql .= " ORDER BY 
         CASE WHEN h.premium_until IS NOT NULL AND h.premium_until >= NOW() THEN 1 ELSE 0 END DESC,
         CASE WHEN h.featured_until IS NOT NULL AND h.featured_until >= NOW() THEN 1 ELSE 0 END DESC,
         h.id DESC";
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$total_results = $result->num_rows;

include 'header.php';
?>
<style>
  .listing-page {
    display: grid;
    gap: 22px;
  }

  .filters-card {
    padding: 22px;
  }

  .filters-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto;
    gap: 12px;
    align-items: end;
  }

  .filters-grid input,
  .filters-grid select {
    width: 100%;
    min-height: 50px;
    border: 1px solid var(--shell-line);
    border-radius: 16px;
    padding: 0 14px;
    background: var(--shell-card-strong);
    color: var(--shell-text);
  }

  .results-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 18px;
  }

  .house-browser-card {
    overflow: hidden;
    border-radius: 24px;
    background: var(--shell-card);
    border: 1px solid var(--shell-line);
    box-shadow: var(--shell-shadow);
  }

  .house-browser-card img {
    width: 100%;
    height: 220px;
    object-fit: cover;
    display: block;
  }

  .house-browser-body {
    padding: 18px;
    display: grid;
    gap: 12px;
  }

  .house-browser-title {
    margin: 0;
    font-family: 'Outfit', sans-serif;
    font-size: 1.24rem;
  }

  .house-browser-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    color: var(--shell-muted);
    font-size: 0.9rem;
    font-weight: 700;
  }

  .status-tag {
    display: inline-flex;
    padding: 7px 12px;
    border-radius: 999px;
    background: var(--shell-brand-soft);
    color: var(--shell-brand);
    font-size: 0.78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
  }

  .browser-desc {
    color: var(--shell-muted);
    line-height: 1.65;
    min-height: 78px;
  }

  @media (max-width: 1100px) {
    .filters-grid {
      grid-template-columns: 1fr 1fr;
    }
  }

  @media (max-width: 640px) {
    .filters-grid {
      grid-template-columns: 1fr;
    }
  }
</style>

<div class="page-shell listing-page">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-building"></i> Curated listings</span>
    <h2 class="hero-title">Browse homes with a cleaner arrangement.</h2>
    <p class="hero-text">Filter by title, place, status, and budget from one panel, then scan richer cards that make comparisons easier.</p>
  </section>

  <section class="section-card filters-card">
    <div class="section-head">
      <div>
        <h2><?= htmlspecialchars($page_title) ?></h2>
        <p class="mini-note"><?= $total_results ?> result<?= $total_results === 1 ? '' : 's' ?> matched your current filters.</p>
      </div>
    </div>

    <form method="GET" action="houses.php" class="filters-grid">
      <input type="text" name="query" placeholder="<?= htmlspecialchars($lang['search_placeholder'] ?? 'Search by title or location') ?>" value="<?= htmlspecialchars($query) ?>">
      <select name="status">
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="available" <?= $status === 'available' ? 'selected' : '' ?>>Available</option>
        <option value="booked" <?= $status === 'booked' ? 'selected' : '' ?>>Occupied</option>
        <option value="unavailable" <?= $status === 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
      </select>
      <select name="rental_type">
        <option value="all" <?= $rental_type === 'all' ? 'selected' : '' ?>>All Rental Types</option>
        <option value="full" <?= $rental_type === 'full' ? 'selected' : '' ?>>Whole House</option>
        <option value="room" <?= $rental_type === 'room' ? 'selected' : '' ?>>Single Rooms</option>
      </select>
      <input type="number" name="min_price" min="0" step="0.01" placeholder="Min Price" value="<?= $min_price > 0 ? htmlspecialchars((string) $min_price) : '' ?>">
      <input type="number" name="max_price" min="0" step="0.01" placeholder="Max Price" value="<?= $max_price > 0 ? htmlspecialchars((string) $max_price) : '' ?>">
      <button type="submit" class="btn-brand"><i class="fas fa-filter"></i>Filter</button>
    </form>
  </section>

  <section class="results-grid">
    <?php if ($total_results > 0): ?>
      <?php while ($house = $result->fetch_assoc()): ?>
        <?php
          $img = !empty($house['image_url']) ? $house['image_url'] : 'uploads/sample6.jpg';
          $desc = trim((string) ($house['description'] ?? 'No description available.'));
          if (mb_strlen($desc) > 120) {
              $desc = mb_substr($desc, 0, 117) . '...';
          }
          $isRoomRental = strtolower((string) $house['rental_type']) === 'room';
          $availableRoomCount = (int) $house['available_room_count'];
          $roomCount = (int) $house['room_count'];
          $isFeatured = !empty($house['featured_until']) && strtotime((string) $house['featured_until']) >= time();
          $isPremium = !empty($house['premium_until']) && strtotime((string) $house['premium_until']) >= time();
          if ($isRoomRental) {
              $displayStatus = $availableRoomCount > 0 ? 'Rooms Available' : 'Fully Occupied';
          } else {
              $displayStatus = strcasecmp((string) $house['status_name'], 'Booked') === 0 ? 'Occupied' : (string) $house['status_name'];
          }
        ?>
        <article class="house-browser-card">
          <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($house['title']) ?>">
          <div class="house-browser-body">
            <span class="status-tag"><?= htmlspecialchars($displayStatus) ?></span>
            <h3 class="house-browser-title"><?= htmlspecialchars($house['title']) ?></h3>
            <div class="house-browser-meta">
              <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($house['location']) ?></span>
              <span><i class="fas fa-coins"></i> <?= is_numeric($house['price']) ? number_format((float) $house['price']) . ' TZS' : 'N/A' ?></span>
              <span><i class="fas fa-building"></i> <?= $isRoomRental ? 'Per Room' : 'Whole House' ?></span>
              <?php if ($isFeatured): ?><span><i class="fas fa-star"></i> Featured</span><?php endif; ?>
              <?php if ($isPremium): ?><span><i class="fas fa-crown"></i> Premium</span><?php endif; ?>
              <?php if ($isRoomRental): ?>
                <span><i class="fas fa-door-open"></i> <?= $availableRoomCount ?> of <?= $roomCount ?> rooms remaining</span>
              <?php endif; ?>
            </div>
            <p class="browser-desc"><?= htmlspecialchars($desc) ?></p>
            <div class="hero-actions" style="margin-top:0;">
              <a href="view_house.php?id=<?= (int) $house['id'] ?>" class="btn-brand-outline"><i class="fas fa-eye"></i><?= htmlspecialchars($lang['view_details'] ?? 'View Details') ?></a>
            </div>
          </div>
        </article>
      <?php endwhile; ?>
    <?php else: ?>
      <div class="section-card" style="padding:26px;">
        <h3 class="house-browser-title">No houses found</h3>
        <p class="browser-desc">Try widening your budget range or removing one of the filters.</p>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php include 'footer.php'; ?>


