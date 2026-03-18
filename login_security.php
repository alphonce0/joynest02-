<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';

if (!isset($_SESSION['user']['id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user']['id'];
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    joynestRequireCsrfOrAbort('login_security.php');

    if (isset($_POST['update_email'])) {
        $newEmail = trim($_POST['email'] ?? '');
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $checkStmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $checkStmt->bind_param('si', $newEmail, $userId);
            $checkStmt->execute();
            $emailExists = $checkStmt->get_result()->fetch_assoc();
            $checkStmt->close();

            if ($emailExists) {
                $error = 'That email address is already in use.';
            } else {
                $stmt = $conn->prepare('UPDATE users SET email = ? WHERE id = ?');
                $stmt->bind_param('si', $newEmail, $userId);
                if ($stmt->execute()) {
                    $_SESSION['user']['email'] = $newEmail;
                    $message = 'Email updated successfully.';
                } else {
                    $error = 'Failed to update email.';
                }
                $stmt->close();
            }
        }
    }

    if (isset($_POST['change_password'])) {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $conn->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->bind_result($hashed);
        $stmt->fetch();
        $stmt->close();

        if (!password_verify($current, $hashed)) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $newHashed = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmt->bind_param('si', $newHashed, $userId);
            if ($stmt->execute()) {
                $message = 'Password changed successfully.';
            } else {
                $error = 'Failed to change password.';
            }
            $stmt->close();
        }
    }
}

$stmt = $conn->prepare('SELECT email, user_type FROM users WHERE id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$page_title = 'Login & Security';
include 'header.php';
?>
<style>
.security-layout{display:grid;gap:22px}.security-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px}.security-card{padding:24px}.security-card h3{margin:0 0 10px;font-family:'Sora',sans-serif}.security-card p{margin:0;color:var(--shell-muted);line-height:1.65}.security-form{display:grid;gap:14px;margin-top:18px}.split-actions{display:flex;flex-wrap:wrap;gap:12px}.status-note{padding:14px 16px;border-radius:16px;font-weight:800}.status-note.success{background:rgba(41,132,90,.12);color:#25684b}.status-note.error{background:rgba(195,62,62,.12);color:#9f2f2f}
</style>
<div class="page-shell security-layout">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-lock"></i> Account protection</span>
    <h2 class="hero-title">Keep your <span class="brand-joynest">JoyNest</span> account secure.</h2>
    <p class="hero-text">Update your email, rotate your password, and keep your login access healthy through the same clean settings layout used across the rest of the platform.</p>
  </section>

  <?php if ($message): ?>
    <div class="status-note success"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="status-note error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <section class="security-grid">
    <article class="section-card security-card">
      <h3>Email Settings</h3>
      <p>Your sign-in email is used to identify your account and receive important updates.</p>
      <form method="post" class="security-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <label for="email">Change Email</label>
        <input type="email" name="email" id="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
        <div class="split-actions">
          <button type="submit" name="update_email" class="btn-brand">Update Email</button>
          <a href="profile.php" class="btn-brand-outline">Back to Profile</a>
        </div>
      </form>
    </article>

    <article class="section-card security-card">
      <h3>Password Settings</h3>
      <p>Choose a stronger password to protect your account against unauthorized access.</p>
      <form method="post" class="security-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <label for="current_password">Current Password</label>
        <input type="password" name="current_password" id="current_password" required>
        <label for="new_password">New Password</label>
        <input type="password" name="new_password" id="new_password" required>
        <label for="confirm_password">Confirm New Password</label>
        <input type="password" name="confirm_password" id="confirm_password" required>
        <button type="submit" name="change_password" class="btn-brand">Change Password</button>
      </form>
    </article>
  </section>
</div>
<?php include 'footer.php'; ?>
