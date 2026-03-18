<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    echo "<div class='alert error' style='max-width:400px;margin:50px auto;text-align:center;'>Access denied. Admins only.</div>";
    exit;
}

$page_title = 'All Houses';

$sql = "SELECT h.id, h.title, h.location, h.created_at, h.rental_type, hs.status_name, hd.price, hd.description, u.name AS owner_name,
               (SELECT image_url FROM house_images hi WHERE hi.house_id = h.id LIMIT 1) AS image_url,
               (SELECT COUNT(*) FROM bookings b WHERE b.house_id = h.id) AS total_bookings,
               (SELECT COUNT(*) FROM rooms r WHERE r.house_id = h.id) AS room_count,
               (SELECT COUNT(*) FROM rooms r JOIN house_statuses rhs ON rhs.id = r.status_id WHERE r.house_id = h.id AND LOWER(rhs.status_name) = 'available') AS available_room_count
        FROM houses h
        JOIN house_details hd ON h.id = hd.house_id
        JOIN users u ON h.owner_id = u.id
        LEFT JOIN house_statuses hs ON hs.id = h.status_id
        ORDER BY h.created_at DESC";

$result = $conn->query($sql);
$houses = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$summary = [
    'houses' => count($houses),
    'bookings' => 0,
    'owners' => 0,
    'available' => 0,
];
$owners = [];
foreach ($houses as $house) {
    $summary['bookings'] += (int) ($house['total_bookings'] ?? 0);
    $owners[$house['owner_name']] = true;
    if (strtolower((string) ($house['status_name'] ?? '')) === 'available') {
        $summary['available']++;
    }
}
$summary['owners'] = count($owners);

include 'header.php';
?>
<style>
.admin-house-shell{display:grid;gap:22px}.admin-summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.admin-house-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px}.admin-house-card{overflow:hidden;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.admin-house-card img{width:100%;height:220px;object-fit:cover;display:block}.admin-house-body{padding:20px;display:grid;gap:12px}.admin-house-title{margin:0;font-family:'Sora',sans-serif;font-size:1.24rem}.admin-house-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700}.admin-status{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand);font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em}.admin-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.admin-detail-card{padding:12px 14px;border-radius:16px;background:linear-gradient(135deg,var(--shell-brand-soft),transparent);border:1px solid var(--shell-line)}.admin-detail-card span{display:block;color:var(--shell-muted);font-size:.8rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em}.admin-detail-card strong{display:block;margin-top:4px}.admin-actions{display:flex;flex-wrap:wrap;gap:10px}.admin-empty{padding:24px}@media (max-width:720px){.admin-detail-grid{grid-template-columns:1fr}}
</style>

<div class="page-shell admin-house-shell">
    <section class="section-card page-hero">
        <span class="info-pill"><i class="fas fa-list-check"></i> Admin housing overview</span>
        <h2 class="hero-title">Review every house listing with the same polished view used across JoyNest.</h2>
        <p class="hero-text">Scan listings, compare ownership and rental application activity, and jump into preview, editing, or cleanup without leaving the admin house area.</p>
        <div class="hero-actions">
            <a class="btn-brand-outline" href="dashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>
    </section>

    <section class="admin-summary-grid">
        <div class="glass-stat"><strong><?= $summary['houses'] ?></strong><span>Total houses</span></div>
        <div class="glass-stat"><strong><?= $summary['available'] ?></strong><span>Available now</span></div>
        <div class="glass-stat"><strong><?= $summary['owners'] ?></strong><span>Active owners</span></div>
        <div class="glass-stat"><strong><?= $summary['bookings'] ?></strong><span>Total applications</span></div>
    </section>

    <section class="admin-house-grid">
        <?php if ($houses): ?>
            <?php foreach ($houses as $house): ?>
                <?php
                    $description = trim((string) ($house['description'] ?? 'No description provided.'));
                    if (mb_strlen($description) > 130) {
                        $description = mb_substr($description, 0, 127) . '...';
                    }
                    $isRoomRental = strtolower((string) ($house['rental_type'] ?? 'full')) === 'room';
                    $roomCount = (int) ($house['room_count'] ?? 0);
                    $availableRoomCount = (int) ($house['available_room_count'] ?? 0);
                    $statusLabel = $isRoomRental ? ($availableRoomCount > 0 ? $availableRoomCount . ' room(s) remaining' : 'Fully occupied') : (strcasecmp((string) ($house['status_name'] ?? ''), 'Booked') === 0 ? 'Occupied' : (string) ($house['status_name'] ?? 'Unknown'));
                ?>
                <article class="admin-house-card">
                    <img src="<?= htmlspecialchars($house['image_url'] ?: 'uploads/sample6.jpg') ?>" alt="<?= htmlspecialchars($house['title']) ?>">
                    <div class="admin-house-body">
                        <span class="admin-status"><?= htmlspecialchars($statusLabel) ?></span>
                        <h3 class="admin-house-title"><?= htmlspecialchars($house['title']) ?></h3>
                        <div class="admin-house-meta">
                            <span><i class="fas fa-location-dot"></i> <?= htmlspecialchars($house['location']) ?></span>
                            <span><i class="fas fa-user"></i> <?= htmlspecialchars($house['owner_name']) ?></span>
                        </div>
                        <p class="mini-note"><?= htmlspecialchars($description) ?></p>
                        <div class="admin-detail-grid">
                            <div class="admin-detail-card"><span>Price</span><strong><?= number_format((float) ($house['price'] ?? 0)) ?> TZS</strong></div>
                            <div class="admin-detail-card"><span>Rental Type</span><strong><?= htmlspecialchars(ucfirst((string) ($house['rental_type'] ?? 'full'))) ?></strong></div>
                            <div class="admin-detail-card"><span>Applications</span><strong><?= (int) ($house['total_bookings'] ?? 0) ?></strong></div>
                            <div class="admin-detail-card"><span><?= $isRoomRental ? 'Rooms Left' : 'Created' ?></span><strong><?= $isRoomRental ? $availableRoomCount . ' / ' . $roomCount : htmlspecialchars(date('M j, Y', strtotime((string) $house['created_at']))) ?></strong></div>
                        </div>
                        <div class="admin-actions">
                            <a class="btn-brand-outline" href="view_house.php?id=<?= (int) $house['id'] ?>"><i class="fas fa-eye"></i> Preview</a>
                            <a class="btn-brand-outline" href="edit_house.php?id=<?= (int) $house['id'] ?>"><i class="fas fa-pen"></i> Edit</a>
                            <a class="btn-brand" href="delete_house.php?id=<?= (int) $house['id'] ?>" onclick="return confirm('Are you sure you want to delete this house?');"><i class="fas fa-trash"></i> Delete</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <section class="section-card admin-empty">
                <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No houses found in the system</h3>
                <p class="mini-note">When landlords add houses, they will appear here with the same modern listing layout as the rest of the platform.</p>
            </section>
        <?php endif; ?>
    </section>
</div>

<?php include 'footer.php'; ?>
