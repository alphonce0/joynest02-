<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/rental_application_helper.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int) $_SESSION['user']['id'];
$user_type = (string) ($_SESSION['user']['user_type'] ?? 'guest');
$page_title = 'Notifications';

rentalApplicationEnsureSchema($conn);

function redirectToNotificationTarget(mysqli $conn, int $userId, string $userType, string $type, string $referenceId): void
{
    $bookingTypesForTenant = ['booking', 'booking_pending', 'booking_status', 'booking_cancel', 'contract_signed', 'contract_terminated', 'tenant_profile', 'rental_application', 'application_status', 'payment_update'];
    $bookingTypesForLandlord = ['booking_request', 'booking_status', 'contract_signed', 'contract_terminated', 'tenant_profile', 'rental_application', 'application_status', 'payment_update'];

    if ($type === 'payment_update') {
        header('Location: rent_payments.php');
        exit;
    }

    if (in_array($type, $bookingTypesForTenant, true) || in_array($type, $bookingTypesForLandlord, true)) {
        $bookingId = (int) $referenceId;
        if ($bookingId > 0) {
            if ($userType === 'tenant') {
                header('Location: fetch_tenant_bookings.php');
                exit;
            }
            if ($userType === 'landlord') {
                header('Location: landlord_bookings.php');
                exit;
            }
            if ($userType === 'admin') {
                header('Location: manage_bookings.php');
                exit;
            }
        }
    }

    if ($type === 'message' && (int) $referenceId > 0) {
        $stmt = $conn->prepare('SELECT sender_id, receiver_id, house_id FROM messages WHERE id = ? LIMIT 1');
        $messageId = (int) $referenceId;
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $msg = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($msg) {
            $partner_id = ((int) $msg['sender_id'] === $userId) ? (int) $msg['receiver_id'] : (int) $msg['sender_id'];
            header('Location: chat.php?house_id=' . (int) $msg['house_id'] . '&user_id=' . $partner_id);
            exit;
        }
    }

    if ($type === 'service_request' && (int) $referenceId > 0) {
        $requestId = (int) $referenceId;
        $stmt = $conn->prepare('SELECT booking_id FROM tenant_service_requests WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            if ($userType === 'landlord') {
                header('Location: manage_tenants.php?booking_id=' . (int) $row['booking_id']);
                exit;
            }
            header('Location: fetch_tenant_bookings.php');
            exit;
        }
    }

    if ($type === 'service_request' && $userType === 'admin') {
        header('Location: maintenance_requests.php');
        exit;
    }

    if ($type === 'admin_notice' && $userType === 'admin') {
        header('Location: admin_panel.php');
        exit;
    }

    if (str_starts_with($referenceId, 'support_')) {
        if ($userType === 'admin') {
            header('Location: support_admin.php');
            exit;
        }
        header('Location: support.php');
        exit;
    }

    if ($type === 'review') {
        header('Location: houses.php');
        exit;
    }

    header('Location: notifications.php');
    exit;
}

if (isset($_GET['notif_id'])) {
    $notif_id = (int) $_GET['notif_id'];

    $stmt = $conn->prepare('SELECT id, type, reference_id FROM notifications WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->bind_param('ii', $notif_id, $user_id);
    $stmt->execute();
    $notif = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($notif) {
        $markStmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $markStmt->bind_param('ii', $notif_id, $user_id);
        $markStmt->execute();
        $markStmt->close();

        $type = (string) ($notif['type'] ?? 'general');
        $referenceId = (string) ($notif['reference_id'] ?? '');
        redirectToNotificationTarget($conn, $user_id, $user_type, $type, $referenceId);
    }

    header('Location: notifications.php');
    exit;
}

if (isset($_GET['delete_id'])) {
    $delete_id = (int) $_GET['delete_id'];
    $stmt = $conn->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $delete_id, $user_id);
    $stmt->execute();
    $stmt->close();
    header('Location: notifications.php');
    exit;
}

$stmt = $conn->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

$unreadCount = 0;
$allNotifications = [];
while ($row = $result->fetch_assoc()) {
    $allNotifications[] = $row;
    if (!(int) $row['is_read']) {
        $unreadCount++;
    }
}
$stmt->close();

include 'header.php';
?>
<style>
.notifications-stack{display:grid;gap:22px}.notif-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.notif-list{display:grid;gap:14px}.notif-card{display:grid;grid-template-columns:auto 1fr auto;gap:16px;align-items:start;padding:18px;border-radius:22px;background:var(--shell-card-strong);border:1px solid var(--shell-line)}.notif-card.unread{box-shadow:0 0 0 2px rgba(245,138,7,.12) inset}.notif-icon{width:48px;height:48px;border-radius:16px;display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(135deg,var(--shell-brand-soft),transparent);color:var(--shell-brand);font-size:1.1rem}.notif-title{margin:0;font-family:'Sora',sans-serif;font-size:1rem}.notif-copy{margin:6px 0 0;color:var(--shell-muted);line-height:1.65}.notif-meta{margin-top:10px;color:var(--shell-muted);font-size:.88rem;font-weight:700}.notif-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.empty-panel{padding:28px;text-align:center}.status-dot{display:inline-flex;align-items:center;gap:8px;font-weight:800}.status-dot::before{content:'';width:10px;height:10px;border-radius:999px;background:var(--shell-brand)}@media (max-width:760px){.notif-card{grid-template-columns:1fr}.notif-actions{justify-content:flex-start}}
</style>
<div class="page-shell notifications-stack">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-bell"></i> JoyNest alerts</span>
    <h2 class="hero-title">Stay updated when rental applications, payments, maintenance, and account events happen.</h2>
    <p class="hero-text">This notification center tracks the most important actions in the system, especially applications, approvals, maintenance updates, payments, and communication changes.</p>
  </section>

  <section class="notif-summary">
    <div class="glass-stat"><strong><?= count($allNotifications) ?></strong><span>Total notifications</span></div>
    <div class="glass-stat"><strong><?= $unreadCount ?></strong><span>Unread alerts</span></div>
  </section>

  <section class="section-card" style="padding:22px;">
    <div class="section-head">
      <div>
        <h2>Recent Notifications</h2>
        <p class="mini-note">Open a notification to mark it as read and go to the related place in the system.</p>
      </div>
    </div>

    <div class="notif-list">
      <?php if ($allNotifications): ?>
        <?php foreach ($allNotifications as $row): ?>
          <?php
            $type = (string) ($row['type'] ?? 'general');
            $icon = 'fa-bell';
            if (str_contains($type, 'booking') || str_contains($type, 'application')) {
                $icon = 'fa-file-signature';
            } elseif ($type === 'message') {
                $icon = 'fa-comments';
            } elseif ($type === 'review') {
                $icon = 'fa-star';
            } elseif ($type === 'payment_update') {
                $icon = 'fa-wallet';
            } elseif ($type === 'service_request') {
                $icon = 'fa-screwdriver-wrench';
            }
          ?>
          <article class="notif-card <?= (int) $row['is_read'] === 0 ? 'unread' : '' ?>">
            <div class="notif-icon"><i class="fas <?= htmlspecialchars($icon) ?>"></i></div>
            <div>
              <h3 class="notif-title"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $type))) ?></h3>
              <p class="notif-copy"><?= htmlspecialchars($row['message']) ?></p>
              <div class="notif-meta">
                <span class="status-dot"><?= (int) $row['is_read'] === 0 ? 'Unread' : 'Read' ?></span>
                <span style="margin-left:12px;"><?= date('F j, Y, g:i a', strtotime($row['created_at'])) ?></span>
              </div>
            </div>
            <div class="notif-actions">
              <a class="btn-brand-outline" href="notifications.php?notif_id=<?= (int) $row['id'] ?>">Open</a>
              <a class="btn-brand-outline" href="notifications.php?delete_id=<?= (int) $row['id'] ?>" onclick="return confirm('Delete this notification?');">Delete</a>
            </div>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <section class="empty-panel">
          <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No notifications yet</h3>
          <p class="mini-note">When applications, maintenance updates, payments, approvals, or messages happen, they will appear here.</p>
        </section>
      <?php endif; ?>
    </div>
  </section>
</div>
<?php include 'footer.php'; ?>

