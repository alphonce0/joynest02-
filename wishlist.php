<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
include 'lang_loader.php';
include 'header.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user']['id'];

// Fetch wishlist houses for this user
$stmt = $conn->prepare("SELECT h.id, h.title, h.location, hd.price, hs.status_name, MIN(hi.image_url) AS image_url
FROM wishlist w
JOIN houses h ON w.house_id = h.id
JOIN house_details hd ON hd.house_id = h.id
JOIN house_statuses hs ON h.status_id = hs.id
LEFT JOIN house_images hi ON h.id = hi.house_id
WHERE w.user_id = ?
GROUP BY h.id, h.title, h.location, hd.price, hs.status_name
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$wishlist = $stmt->get_result();
$stmt->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title><?= $lang['your_wishlist'] ?? 'Your Wishlist' ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <style>
    .wishlist-container {
      max-width: 900px;
      margin: 40px auto;
      padding: 20px;
    }
    .wishlist-item {
      border: 1px solid #ddd;
      border-radius: 10px;
      padding: 15px;
      margin-bottom: 15px;
      display: flex;
      align-items: center;
      gap: 20px;
      background: white;
    }
    .wishlist-item img {
      width: 150px;
      height: 100px;
      object-fit: cover;
      border-radius: 8px;
    }
    .wishlist-info {
      flex-grow: 1;
    }
    @media (max-width: 600px) {
      .wishlist-item {
        flex-direction: column;
        align-items: flex-start;
      }
      .wishlist-item img {
        width: 100%;
        height: auto;
      }
    }
  </style>
</head>
<body>
<div class="wishlist-container">
  <h2><?= $lang['your_wishlist'] ?? 'Your Wishlist' ?></h2>
  <?php if ($wishlist->num_rows === 0): ?>
    <p class="text-muted"><?= $lang['wishlist_empty'] ?? 'Your wishlist is empty.' ?></p>
  <?php else: ?>
    <?php while ($item = $wishlist->fetch_assoc()): ?>
      <div class="wishlist-item">
        <a href="view_house.php?id=<?= $item['id'] ?>">
          <img src="<?= htmlspecialchars($item['image_url'] ?? 'default-house.jpg') ?>" alt="<?= htmlspecialchars($item['title']) ?>">
        </a>
        <div class="wishlist-info">
          <h5><a href="view_house.php?id=<?= $item['id'] ?>"><?= htmlspecialchars($item['title']) ?></a></h5>
          <p><strong><?= $lang['location'] ?? 'Location' ?>:</strong> <?= htmlspecialchars($item['location']) ?></p>
          <p><strong><?= $lang['price'] ?? 'Price' ?>:</strong> <?= number_format($item['price']) ?> TZS</p>
          <p><strong><?= $lang['status'] ?? 'Status' ?>:</strong> <?= ucfirst($item['status_name']) ?></p>
        </div>
        <form method="POST" action="wishlist_action.php" onsubmit="return confirm('Are you sure you want to remove this house from your wishlist?');">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
          <input type="hidden" name="house_id" value="<?= $item['id'] ?>">
          <button type="submit" name="remove" class="btn btn-danger"><?= $lang['remove'] ?? 'Remove' ?></button>
        </form>
      </div>
    <?php endwhile; ?>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


