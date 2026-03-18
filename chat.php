<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$myId = (int) $_SESSION['user']['id'];
$houseId = isset($_GET['house_id']) ? (int) $_GET['house_id'] : 0;
$partnerId = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

if ($houseId <= 0 || $partnerId <= 0 || $partnerId === $myId) {
    exit('Invalid conversation.');
}

$metaStmt = $conn->prepare('SELECT u.name AS partner_name, h.title AS house_title FROM users u CROSS JOIN houses h WHERE u.id = ? AND h.id = ? LIMIT 1');
$metaStmt->bind_param('ii', $partnerId, $houseId);
$metaStmt->execute();
$meta = $metaStmt->get_result()->fetch_assoc();
$metaStmt->close();

if (!$meta) {
    exit('Invalid conversation.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
    joynestRequireCsrfOrAbort('chat.php?house_id=' . $houseId . '&user_id=' . $partnerId);
    $msg = trim((string) ($_POST['message'] ?? ''));
    if ($msg !== '') {
        $stmt = $conn->prepare('INSERT INTO messages (sender_id, receiver_id, house_id, message) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('iiis', $myId, $partnerId, $houseId, $msg);
        $stmt->execute();
        $messageId = (int) $stmt->insert_id;
        $stmt->close();

        $notif = $conn->prepare("INSERT INTO notifications (user_id, type, reference_id, message, created_at, is_read) VALUES (?, 'message', ?, ?, NOW(), 0)");
        $ref = (string) $messageId;
        $text = 'New JoyNest message from ' . ($_SESSION['user']['name'] ?? 'User');
        $notif->bind_param('iss', $partnerId, $ref, $text);
        $notif->execute();
        $notif->close();

        header('Location: chat.php?house_id=' . $houseId . '&user_id=' . $partnerId);
        exit;
    }
}

$mark = $conn->prepare('UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND house_id = ?');
$mark->bind_param('iii', $myId, $partnerId, $houseId);
$mark->execute();
$mark->close();

$stmt = $conn->prepare('SELECT m.*, u.name AS sender_name FROM messages m JOIN users u ON u.id = m.sender_id WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) AND house_id = ? ORDER BY sent_at ASC');
$stmt->bind_param('iiiii', $myId, $partnerId, $partnerId, $myId, $houseId);
$stmt->execute();
$messages = $stmt->get_result();

$page_title = 'Chat';
include 'header.php';
?>
<style>
.chat-shell{max-width:920px;margin:0 auto;display:grid;gap:18px}.chat-card{padding:0;overflow:hidden}.chat-head{padding:20px 22px;background:linear-gradient(135deg,var(--shell-brand),var(--shell-brand-2));color:#fff}.chat-body{padding:18px;background:var(--shell-card-strong);display:grid;gap:12px;max-height:520px;overflow:auto}.bubble{max-width:78%;padding:14px 16px;border-radius:18px;line-height:1.6;position:relative}.mine{justify-self:end;background:linear-gradient(135deg,var(--shell-brand),var(--shell-brand-2));color:#fff;border-bottom-right-radius:8px}.theirs{justify-self:start;background:rgba(141,91,255,.08);color:var(--shell-text);border-bottom-left-radius:8px}.stamp{display:block;font-size:.76rem;opacity:.75;margin-top:8px}.chat-form{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:18px;background:var(--shell-card)}@media (max-width:700px){.chat-form{grid-template-columns:1fr}.bubble{max-width:100%}}
</style>
<div class="page-shell chat-shell">
  <a href="view_house.php?id=<?= $houseId ?>" class="btn-brand-outline" style="width:max-content;">Back to house</a>
  <section class="section-card chat-card">
    <div class="chat-head">
      <h2 style="margin:0;font-family:'Sora',sans-serif;">Chat with <?= htmlspecialchars($meta['partner_name']) ?></h2>
      <div>About <?= htmlspecialchars($meta['house_title']) ?></div>
    </div>
    <div class="chat-body" id="chatBody">
      <?php while ($row = $messages->fetch_assoc()): ?>
        <div class="bubble <?= (int) $row['sender_id'] === $myId ? 'mine' : 'theirs' ?>">
          <?= nl2br(htmlspecialchars($row['message'])) ?>
          <span class="stamp"><?= date('M j, H:i', strtotime($row['sent_at'])) ?><?= (int) $row['sender_id'] === $myId ? ($row['is_read'] ? ' | Read' : ' | Sent') : '' ?></span>
        </div>
      <?php endwhile; ?>
    </div>
    <form method="POST" class="chat-form">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
      <input type="text" name="message" placeholder="Write a message..." required>
      <button class="btn-brand" type="submit"><i class="fas fa-paper-plane"></i>Send</button>
    </form>
  </section>
</div>
<script>
const chatBody = document.getElementById('chatBody');
if (chatBody) {
  chatBody.scrollTop = chatBody.scrollHeight;
}
</script>
<?php include 'footer.php'; ?>
