<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$page_title = 'Messages';
$user_id = (int) $_SESSION['user']['id'];

$sql = "
    SELECT m1.*, u.name AS partner_name, h.title AS house_title,
           SUM(CASE WHEN m2.is_read = 0 AND m2.receiver_id = ? THEN 1 ELSE 0 END) AS unread_count
    FROM messages m1
    JOIN (
        SELECT MAX(id) AS last_id
        FROM messages
        WHERE sender_id = ? OR receiver_id = ?
        GROUP BY house_id, LEAST(sender_id,receiver_id), GREATEST(sender_id,receiver_id)
    ) AS latest ON m1.id = latest.last_id
    JOIN users u ON u.id = (CASE WHEN m1.sender_id = ? THEN m1.receiver_id ELSE m1.sender_id END)
    JOIN houses h ON h.id = m1.house_id
    LEFT JOIN messages m2 ON m2.house_id = m1.house_id
                         AND ( (m2.sender_id = m1.sender_id AND m2.receiver_id = m1.receiver_id)
                            OR (m2.sender_id = m1.receiver_id AND m2.receiver_id = m1.sender_id) )
    WHERE m1.sender_id = ? OR m1.receiver_id = ?
    GROUP BY m1.id
    ORDER BY m1.sent_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $user_id);
$stmt->execute();
$conversations = $stmt->get_result();
include 'header.php';
?>
<style>
.inbox-wrap{max-width:920px;margin:0 auto;display:grid;gap:16px}.conv-card{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;padding:18px;border-radius:20px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.conv-card:hover{transform:translateY(-2px)}.partner{font-size:1.05rem;font-weight:800}.house-title,.last-msg{color:var(--shell-muted)}
</style>
<div class="page-shell inbox-wrap">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-comments"></i> Direct conversations</span>
    <h2 class="hero-title">Your JoyNest messages</h2>
    <p class="hero-text">See the latest conversation for each home, jump into chat quickly, and track unread replies.</p>
  </section>
  <?php if ($conversations->num_rows): ?>
    <?php while ($c = $conversations->fetch_assoc()): $partnerId = ($c['sender_id'] == $user_id) ? $c['receiver_id'] : $c['sender_id']; ?>
      <a href="chat.php?house_id=<?= (int) $c['house_id'] ?>&user_id=<?= (int) $partnerId ?>" class="conv-card text-decoration-none">
        <div>
          <div class="partner"><?= htmlspecialchars($c['partner_name']) ?></div>
          <div class="house-title">House: <?= htmlspecialchars($c['house_title']) ?></div>
          <div class="last-msg"><?= htmlspecialchars($c['message']) ?></div>
        </div>
        <?php if (!empty($c['unread_count'])): ?>
          <span class="badge bg-danger rounded-pill"><?= (int) $c['unread_count'] ?></span>
        <?php endif; ?>
      </a>
    <?php endwhile; ?>
  <?php else: ?>
    <section class="section-card" style="padding:24px;">No messages yet.</section>
  <?php endif; ?>
</div>
<?php include 'footer.php'; ?>
