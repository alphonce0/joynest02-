<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
include 'lang_loader.php';

const USER_TYPE_ADMIN = 'admin';
const SUPPORT_STATUS_RESOLVED = 'resolved';
const SESSION_MSG_KEY = 'msg';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== USER_TYPE_ADMIN) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    joynestRequireCsrfOrAbort('support_admin.php');

    if (($_POST['action'] ?? '') === 'delete' && !empty($_POST['delete_id'])) {
        $deleteId = (int) $_POST['delete_id'];
        $stmt = $conn->prepare('DELETE FROM support_messages WHERE id = ?');
        $stmt->bind_param('i', $deleteId);
        $stmt->execute();
        $stmt->close();

        $_SESSION[SESSION_MSG_KEY] = 'Support message deleted successfully.';
        header('Location: support_admin.php');
        exit;
    }

    if (isset($_POST['reply_message'], $_POST['user_id'], $_POST['support_id'])) {
        $replyMessage = trim((string) $_POST['reply_message']);
        $userId = (int) $_POST['user_id'];
        $supportId = (int) $_POST['support_id'];

        if ($replyMessage !== '') {
            $stmt = $conn->prepare('UPDATE support_messages SET response = ?, status = ?, updated_at = NOW() WHERE id = ?');
            $resolvedStatus = SUPPORT_STATUS_RESOLVED;
            $stmt->bind_param('ssi', $replyMessage, $resolvedStatus, $supportId);
            $stmt->execute();
            $stmt->close();

            $notifText = "Your support request has been answered:\n\n" . $replyMessage;
            $referenceId = 'support_' . $supportId;
            $stmt2 = $conn->prepare('INSERT INTO notifications (user_id, reference_id, message, is_read, created_at) VALUES (?, ?, ?, 0, NOW())');
            $stmt2->bind_param('iss', $userId, $referenceId, $notifText);
            $stmt2->execute();
            $stmt2->close();

            $_SESSION[SESSION_MSG_KEY] = 'Reply sent and notification created.';
            header('Location: support_admin.php');
            exit;
        }
    }
}

$query = "
    SELECT sm.*, u.name
    FROM support_messages sm
    JOIN users u ON sm.user_id = u.id
    ORDER BY sm.created_at DESC
";
$result = $conn->query($query);

include 'header.php';
?>
<style>
.support-admin-shell{max-width:980px;margin:0 auto;display:grid;gap:20px}.support-card{padding:24px}.support-item{padding:20px;border-radius:20px;background:var(--shell-card-strong);border:1px solid var(--shell-line);display:grid;gap:12px}.support-meta{display:flex;flex-wrap:wrap;gap:10px;color:var(--shell-muted);font-weight:700}.support-item form{margin:0}.support-actions{display:flex;gap:10px;flex-wrap:wrap}
</style>
<div class="page-shell support-admin-shell">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-life-ring"></i> Support inbox</span>
    <h2 class="hero-title">Review and respond to support messages.</h2>
    <p class="hero-text">Handle support replies from one secured admin workspace and notify users when their issue has been answered.</p>
  </section>

  <?php if (!empty($_SESSION[SESSION_MSG_KEY])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;">
      <?= htmlspecialchars($_SESSION[SESSION_MSG_KEY]) ?>
      <?php unset($_SESSION[SESSION_MSG_KEY]); ?>
    </div>
  <?php endif; ?>

  <section class="section-card support-card">
    <?php if ($result && $result->num_rows > 0): ?>
      <div class="support-admin-shell" style="max-width:none;">
        <?php while ($row = $result->fetch_assoc()): ?>
          <article class="support-item">
            <div>
              <h3 style="margin:0;font-family:'Sora',sans-serif;"><?= htmlspecialchars($row['subject'] ?: 'Support Message') ?></h3>
              <div class="support-meta">
                <span>From <?= htmlspecialchars($row['name']) ?> (#<?= (int) $row['user_id'] ?>)</span>
                <span><?= date('M d, Y h:i A', strtotime($row['created_at'])) ?></span>
                <span>Status: <?= htmlspecialchars(ucfirst((string) $row['status'])) ?></span>
              </div>
            </div>
            <div class="mini-note"><?= nl2br(htmlspecialchars($row['message'])) ?></div>

            <?php if (!empty($row['response'])): ?>
              <div class="alert alert-success" style="margin:0;border-radius:16px;">
                <strong>Admin Reply</strong><br>
                <?= nl2br(htmlspecialchars($row['response'])) ?>
              </div>
            <?php else: ?>
              <form method="POST">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                <input type="hidden" name="user_id" value="<?= (int) $row['user_id'] ?>">
                <input type="hidden" name="support_id" value="<?= (int) $row['id'] ?>">
                <label for="reply_message_<?= (int) $row['id'] ?>" class="form-label">Reply to user</label>
                <textarea name="reply_message" id="reply_message_<?= (int) $row['id'] ?>" class="form-control" rows="3" required></textarea>
                <div class="support-actions" style="margin-top:12px;">
                  <button type="submit" class="btn-brand">Send Notification</button>
                </div>
              </form>
            <?php endif; ?>

            <form method="POST" onsubmit="return confirm('Delete this message?');">
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="delete_id" value="<?= (int) $row['id'] ?>">
              <button type="submit" class="btn-brand-outline">Delete</button>
            </form>
          </article>
        <?php endwhile; ?>
      </div>
    <?php else: ?>
      <p class="mini-note" style="margin:0;">No support messages found.</p>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>
