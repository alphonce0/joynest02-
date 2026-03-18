<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';

date_default_timezone_set('Africa/Nairobi'); // Set your timezone

$error = '';
$success = '';
$token = $_GET['token'] ?? ($_POST['token'] ?? '');

// Validate token and get email
$validToken = false;
$email = '';

if (!empty($token)) {
    // Use the current time in PHP and compare against expires_at for timezone consistency
    $now = (new DateTime())->format('Y-m-d H:i:s');
    
    $stmt = $conn->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > ?");
    if ($stmt) {
        $stmt->bind_param("ss", $token, $now);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows === 1) {
            $row = $result->fetch_assoc();
            $email = $row['email'];
            $validToken = true;
        }
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$validToken) {
        $error = "❌ This reset link is invalid or expired.";
    } elseif (empty($password) || empty($confirm)) {
        $error = "❌ All fields are required.";
    } elseif ($password !== $confirm) {
        $error = "❌ Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $error = "❌ Password must be at least 6 characters.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $update = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
        if ($update) {
            $update->bind_param("ss", $hashed, $email);
            if ($update->execute()) {
                $update->close();

                // Delete token
                $del = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
                if ($del) {
                    $del->bind_param("s", $email);
                    $del->execute();
                    $del->close();
                }

                $success = "✅ Password changed successfully. Redirecting to login...";
                echo "<script>
                    setTimeout(() => { window.location.href = 'login.php'; }, 3000);
                </script>";
            } else {
                $error = "❌ Failed to update password.";
            }
        } else {
            $error = "❌ Database error while updating password.";
        }
    }
}

$page_title = "Reset Password";
include 'header.php';
?>

<style>
html, body {
    height: 100%;
    margin: 0; padding: 0;
    font-family: 'Segoe UI', sans-serif;
    background: url('uploads/sample6.jpg') no-repeat center center/cover;
    display: flex; flex-direction: column;
}
.main-content {
    flex: 1; display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.auth-box {
    max-width: 400px;
    width: 100%;
    background: rgba(255,255,255,0.95);
    padding: 30px 25px;
    border-radius: 10px;
    box-shadow: 0 8px 24px rgba(0,0,0,0.2);
    animation: fadeIn 0.6s ease;
    text-align: center;
}
@keyframes fadeIn {
    from {opacity: 0; transform: translateY(20px);}
    to {opacity: 1; transform: translateY(0);}
}
.auth-box h2 {
    margin-bottom: 20px;
    color: #0d6efd;
}
.auth-box input[type="password"], .auth-box input[type="text"] {
    width: 100%;
    padding: 12px 15px;
    margin-bottom: 5px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 1rem;
    transition: border-color 0.3s ease;
}
.auth-box input:focus {
    border-color: #0d6efd;
    outline: none;
}
.password-wrapper {
    position: relative;
}
.toggle-password {
    position: absolute;
    right: 12px;
    top: 12px;
    cursor: pointer;
    user-select: none;
    font-size: 0.9rem;
    color: #0d6efd;
}
.auth-box button {
    width: 100%;
    padding: 12px;
    font-size: 1rem;
    border: none;
    background-color: #0d6efd;
    color: #fff;
    border-radius: 6px;
    transition: background-color 0.3s ease;
    cursor: pointer;
    margin-top: 15px;
}
.auth-box button:hover {
    background-color: #0b5ed7;
}
.message {
    margin-bottom: 15px;
    padding: 10px 15px;
    border-radius: 6px;
    font-weight: 500;
}
.error {
    background: #ffe0e0;
    color: #cc0000;
}
.success {
    background: #e0ffe0;
    color: #006600;
}
/* Password strength meter styles */
.strength-meter {
    height: 8px;
    width: 100%;
    background: #eee;
    border-radius: 4px;
    margin: 8px 0 20px 0;
    overflow: hidden;
}
.strength-meter-fill {
    height: 100%;
    width: 0%;
    background: red;
    border-radius: 4px;
    transition: width 0.3s ease;
}
.strength-text {
    font-size: 0.9rem;
    font-weight: 600;
    margin-bottom: 10px;
    text-align: left;
}
.strength-weak { color: red; }
.strength-medium { color: orange; }
.strength-strong { color: green; }
</style>

<div class="main-content">
    <div class="auth-box">
        <h2>🔐 Reset Your Password</h2>

        <?php if ($error): ?>
            <div class="message error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="message success"><?= htmlspecialchars($success) ?></div>
            <p><a href="login.php">Click here if not redirected</a></p>
        <?php elseif ($validToken): ?>
            <form method="post" novalidate>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <div class="password-wrapper">
                    <input id="password" type="password" name="password" placeholder="🔒 New password" required autocomplete="new-password">
                    <span id="togglePassword" class="toggle-password">Show</span>
                </div>

                <div class="strength-text" id="strengthText"></div>
                <div class="strength-meter"><div id="strengthMeterFill" class="strength-meter-fill"></div></div>

                <div class="password-wrapper">
                    <input id="confirm_password" type="password" name="confirm_password" placeholder="🔒 Confirm password" required autocomplete="new-password">
                    <span id="toggleConfirmPassword" class="toggle-password">Show</span>
                </div>

                <button type="submit">Reset Password</button>
            </form>
        <?php else: ?>
            <div class="message error">❌ Invalid or expired reset token.</div>
        <?php endif; ?>
    </div>
</div>

<script>
const passwordInput = document.getElementById('password');
const confirmPasswordInput = document.getElementById('confirm_password');
const togglePassword = document.getElementById('togglePassword');
const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
const strengthMeterFill = document.getElementById('strengthMeterFill');
const strengthText = document.getElementById('strengthText');

togglePassword.addEventListener('click', () => {
    const type = passwordInput.type === 'password' ? 'text' : 'password';
    passwordInput.type = type;
    togglePassword.textContent = type === 'password' ? 'Show' : 'Hide';
});

toggleConfirmPassword.addEventListener('click', () => {
    const type = confirmPasswordInput.type === 'password' ? 'text' : 'password';
    confirmPasswordInput.type = type;
    toggleConfirmPassword.textContent = type === 'password' ? 'Show' : 'Hide';
});

passwordInput.addEventListener('input', () => {
    const val = passwordInput.value;
    let strength = 0;

    if (val.length >= 6) strength++;
    if (/[A-Z]/.test(val)) strength++;
    if (/[0-9]/.test(val)) strength++;
    if (/[\W]/.test(val)) strength++;

    // Update meter width and color
    switch (strength) {
        case 0:
        case 1:
            strengthMeterFill.style.width = '25%';
            strengthMeterFill.style.backgroundColor = 'red';
            strengthText.textContent = 'Weak password';
            strengthText.className = 'strength-text strength-weak';
            break;
        case 2:
            strengthMeterFill.style.width = '50%';
            strengthMeterFill.style.backgroundColor = 'orange';
            strengthText.textContent = 'Moderate password';
            strengthText.className = 'strength-text strength-medium';
            break;
        case 3:
            strengthMeterFill.style.width = '75%';
            strengthMeterFill.style.backgroundColor = 'yellowgreen';
            strengthText.textContent = 'Strong password';
            strengthText.className = 'strength-text strength-strong';
            break;
        case 4:
            strengthMeterFill.style.width = '100%';
            strengthMeterFill.style.backgroundColor = 'green';
            strengthText.textContent = 'Very strong password';
            strengthText.className = 'strength-text strength-strong';
            break;
    }
});
</script>

<?php include 'footer.php'; ?>

