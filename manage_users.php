<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    joynestRequireCsrfOrAbort('manage_users.php?error=' . urlencode('Your session expired. Please refresh and try again.'));

    $action = trim((string) ($_POST['action'] ?? ''));
    $id = (int) ($_POST['user_id'] ?? 0);

    if ($id <= 0) {
        header('Location: manage_users.php?error=' . urlencode('Invalid user selected.'));
        exit;
    }

    if ($action === 'change_role') {
        $role = trim((string) ($_POST['role'] ?? ''));
        if (!in_array($role, ['tenant', 'landlord', 'admin'], true)) {
            header('Location: manage_users.php?error=' . urlencode('Invalid role selected.'));
            exit;
        }

        $stmt = $conn->prepare('UPDATE users SET user_type = ? WHERE id = ?');
        $stmt->bind_param('si', $role, $id);
        $stmt->execute();
        $stmt->close();

        header('Location: manage_users.php?success=' . urlencode('User role updated.'));
        exit;
    }

    if ($action === 'delete_user') {
        if ($id === (int) $_SESSION['user']['id']) {
            header('Location: manage_users.php?error=' . urlencode('You cannot delete your current admin account.'));
            exit;
        }

        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();

        header('Location: manage_users.php?success=' . urlencode('User deleted.'));
        exit;
    }

    header('Location: manage_users.php?error=' . urlencode('Unknown user action.'));
    exit;
}

$page_title = 'Manage Users';

$summaryResult = $conn->query("SELECT user_type, COUNT(*) AS total FROM users GROUP BY user_type");
$totals = ['tenant' => 0, 'landlord' => 0, 'admin' => 0];
while ($summaryResult && $row = $summaryResult->fetch_assoc()) {
    $type = strtolower((string) $row['user_type']);
    if (isset($totals[$type])) {
        $totals[$type] = (int) $row['total'];
    }
}

$result = $conn->query('SELECT id, name, email, phone, user_type, created_at FROM users ORDER BY id DESC');
$users = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

include 'header.php';
?>
<style>
.user-grid{display:grid;gap:18px}.user-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}.user-card{display:grid;grid-template-columns:minmax(0,1.3fr) auto;gap:18px;padding:20px;border-radius:24px;background:var(--shell-card);border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.user-card h3{margin:0;font-family:'Sora',sans-serif;font-size:1.08rem}.user-meta{display:flex;flex-wrap:wrap;gap:10px;margin-top:10px;color:var(--shell-muted);font-weight:700}.user-actions{display:grid;gap:10px;align-content:start}.role-badge{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;background:var(--shell-brand-soft);color:var(--shell-brand-2);font-weight:800;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.role-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}.role-actions form{margin:0}.role-actions button{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:0 12px;border-radius:12px;border:1px solid var(--shell-line);background:var(--shell-card-strong);font-weight:800}.role-actions .delete-link{color:#b33232}.empty-state{padding:32px;text-align:center}@media (max-width:860px){.user-card{grid-template-columns:1fr}}
</style>
<div class="page-shell user-grid">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-users"></i> User administration</span>
    <h2 class="hero-title">Manage the people using <span class="brand-joynest">JoyNest</span>.</h2>
    <p class="hero-text">Review tenants, landlords, and admins in one cleaner workspace. Promote roles, remove old accounts, and keep the platform organized with the same visual style used across the rest of the system.</p>
  </section>

  <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger" style="margin:0;border-radius:18px;"><?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <section class="user-summary">
    <div class="glass-stat"><strong><?= count($users) ?></strong><span>All users</span></div>
    <div class="glass-stat"><strong><?= $totals['tenant'] ?></strong><span>Tenants</span></div>
    <div class="glass-stat"><strong><?= $totals['landlord'] ?></strong><span>Landlords</span></div>
    <div class="glass-stat"><strong><?= $totals['admin'] ?></strong><span>Admins</span></div>
  </section>

  <section class="user-grid">
    <?php if ($users): ?>
      <?php foreach ($users as $managedUser): ?>
        <article class="user-card">
          <div>
            <span class="role-badge"><?= htmlspecialchars($managedUser['user_type']) ?></span>
            <h3><?= htmlspecialchars($managedUser['name']) ?></h3>
            <div class="user-meta">
              <span><i class="fas fa-envelope"></i> <?= htmlspecialchars($managedUser['email']) ?></span>
              <span><i class="fas fa-phone"></i> <?= htmlspecialchars($managedUser['phone'] ?: 'No phone') ?></span>
              <span><i class="fas fa-calendar"></i> Joined <?= htmlspecialchars($managedUser['created_at'] ? date('M j, Y', strtotime($managedUser['created_at'])) : 'Recently') ?></span>
            </div>
            <?php if ((int) $_SESSION['user']['id'] !== (int) $managedUser['id']): ?>
              <div class="role-actions">
                <form method="POST">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                  <input type="hidden" name="action" value="change_role">
                  <input type="hidden" name="user_id" value="<?= (int) $managedUser['id'] ?>">
                  <input type="hidden" name="role" value="tenant">
                  <button type="submit">Set Tenant</button>
                </form>
                <form method="POST">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                  <input type="hidden" name="action" value="change_role">
                  <input type="hidden" name="user_id" value="<?= (int) $managedUser['id'] ?>">
                  <input type="hidden" name="role" value="landlord">
                  <button type="submit">Set Landlord</button>
                </form>
                <form method="POST">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                  <input type="hidden" name="action" value="change_role">
                  <input type="hidden" name="user_id" value="<?= (int) $managedUser['id'] ?>">
                  <input type="hidden" name="role" value="admin">
                  <button type="submit">Set Admin</button>
                </form>
                <form method="POST" onsubmit="return confirm('Delete this user?');">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="user_id" value="<?= (int) $managedUser['id'] ?>">
                  <button class="delete-link" type="submit">Delete</button>
                </form>
              </div>
            <?php else: ?>
              <p class="mini-note" style="margin-top:14px;">This is your current admin account.</p>
            <?php endif; ?>
          </div>
          <div class="user-actions">
            <a class="btn-brand-outline" href="messages.php">Open Messages</a>
            <a class="btn-brand" href="admin_panel.php">Admin Panel</a>
          </div>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <section class="section-card empty-state">
        <h3 style="margin-top:0;font-family:'Sora',sans-serif;">No users found</h3>
        <p class="mini-note">New registrations will appear here when people start joining the system.</p>
      </section>
    <?php endif; ?>
  </section>
</div>
<?php include 'footer.php'; ?>
