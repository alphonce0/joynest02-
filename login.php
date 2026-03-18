<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'includes/account_features.php';

if (isset($_SESSION['user']['id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";
$email = $_POST['email'] ?? '';

define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_TIME_SECONDS', 15 * 60);

function getLoginAttempt($conn, $email) {
    $stmt = $conn->prepare("SELECT attempts, last_attempt, locked_until FROM login_attempts WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows === 1) {
        return $res->fetch_assoc();
    }
    return null;
}

function updateLoginAttempt($conn, $email, $attempts, $locked_until = null) {
    $stmt = $conn->prepare("INSERT INTO login_attempts (email, attempts, last_attempt, locked_until) VALUES (?, ?, NOW(), ?) ON DUPLICATE KEY UPDATE attempts = ?, last_attempt = NOW(), locked_until = ?");
    $stmt->bind_param("sisss", $email, $attempts, $locked_until, $attempts, $locked_until);
    $stmt->execute();
    $stmt->close();
}

function resetLoginAttempt($conn, $email) {
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!joynestVerifyCsrf($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    }

    $email = trim($_POST['email'] ?? '');
    $pass = $_POST['password'] ?? '';

    if (!$error && (empty($email) || empty($pass))) {
        $error = "Email and password are required.";
    } elseif (!$error) {
        $attemptData = getLoginAttempt($conn, $email);
        $now = new DateTime('now');

        if ($attemptData && !empty($attemptData['locked_until'])) {
            $lockedUntil = new DateTime($attemptData['locked_until']);
            if ($lockedUntil > $now) {
                $diff = $lockedUntil->getTimestamp() - $now->getTimestamp();
                $error = "Too many failed attempts. Login locked for " . ceil($diff / 60) . " minutes.";
            } else {
                resetLoginAttempt($conn, $email);
                $attemptData = null;
            }
        }

        if (!$error) {
            $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($pass, $user['password'])) {
                    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($pass, PASSWORD_DEFAULT);
                        $rehashStmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                        if ($rehashStmt) {
                            $rehashStmt->bind_param('si', $newHash, $user['id']);
                            $rehashStmt->execute();
                            $rehashStmt->close();
                        }
                    }

                    resetLoginAttempt($conn, $email);
                    ensureUserTrialStatus($conn, (int) $user['id']);
                    $refresh = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
                    $refresh->bind_param('i', $user['id']);
                    $refresh->execute();
                    $user = $refresh->get_result()->fetch_assoc() ?: $user;
                    $refresh->close();
                    unset($user['password']);
                    session_regenerate_id(true);
                    $_SESSION['user'] = $user;
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $attempts = ($attemptData['attempts'] ?? 0) + 1;
                    $locked_until = null;
                    if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                        $locked_until = (new DateTime())->modify('+' . LOCKOUT_TIME_SECONDS . ' seconds')->format('Y-m-d H:i:s');
                        $error = "Too many failed attempts. Login locked for 15 minutes.";
                    } else {
                        $remaining = MAX_LOGIN_ATTEMPTS - $attempts;
                        $error = "Incorrect password. You have {$remaining} attempt(s) left before lockout.";
                    }
                    updateLoginAttempt($conn, $email, $attempts, $locked_until);
                }
            } else {
                $error = "Invalid email or password.";
            }
            $stmt->close();
        }
    }
}

$page_title = 'Login';
include 'header.php';
?>
<style>
.auth-wrap{max-width:520px;margin:0 auto;display:grid;gap:20px}
.auth-card{padding:28px;background:linear-gradient(180deg,rgba(255,255,255,.99),rgba(245,249,250,.97))}
body.dark-mode .auth-card{background:linear-gradient(180deg,rgba(24,48,57,.98),rgba(19,37,44,.98))}
.auth-card input{width:100%;min-height:56px;border-radius:16px;border:1px solid rgba(15,97,116,.24);padding:0 16px;background:#fdfefe;color:var(--shell-text);box-shadow:inset 0 1px 0 rgba(255,255,255,.65),0 8px 18px rgba(15,97,116,.08)}
body.dark-mode .auth-card input{background:#21414c;border-color:rgba(255,255,255,.18);color:var(--shell-text);box-shadow:inset 0 1px 0 rgba(255,255,255,.04),0 10px 20px rgba(0,0,0,.22)}
.auth-card input::placeholder{color:var(--shell-muted)}
.auth-card input:focus{outline:none;border-color:rgba(245,138,7,.72);box-shadow:0 0 0 4px rgba(245,138,7,.14),0 12px 26px rgba(15,97,116,.14)}
.auth-card .field{display:grid;gap:8px;margin-bottom:14px}
.auth-card label{font-weight:700}
.auth-note{color:var(--shell-muted)}
.trial-box{padding:18px;border-radius:20px;background:linear-gradient(135deg,rgba(201,123,54,.14),rgba(29,107,95,.08));border:1px solid var(--shell-line)}
</style>
<div class="page-shell auth-wrap">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-lock"></i> Secure access</span>
    <h2 class="hero-title">Login and continue your rental journey.</h2>
    <p class="hero-text">Every new account now gets a 3-month free subscription period on first use, with no payment required during the trial.</p>
  </section>
  <section class="section-card auth-card">
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= htmlspecialchars($email) ?>" required></div>
      <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" required></div>
      <button class="btn-brand" type="submit"><i class="fas fa-right-to-bracket"></i>Login</button>
    </form>
    <p class="auth-note" style="margin-top:14px;"><a href="forgot_password.php">Forgot password?</a> | <a href="register.php">Create account</a></p>
    <div class="trial-box" style="margin-top:18px;">
      <strong>New offer</strong>
      <div class="auth-note">First use includes 3 months without subscription charges for tenants and landlords.</div>
    </div>
  </section>
</div>
<?php include 'footer.php'; ?>


