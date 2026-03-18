<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';

if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php');
    exit;
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'includes/PHPMailer-6.10.0/src/Exception.php';
require 'includes/PHPMailer-6.10.0/src/PHPMailer.php';
require 'includes/PHPMailer-6.10.0/src/SMTP.php';

date_default_timezone_set('Africa/Nairobi'); // Set your timezone here

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        $error = "❌ Please enter your email address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "❌ Invalid email format.";
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                // Generate token & expiry
                $token = bin2hex(random_bytes(32));
                $expires_at = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');

                // Delete existing tokens for this email
                $stmtDel = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
                if ($stmtDel) {
                    $stmtDel->bind_param("s", $email);
                    $stmtDel->execute();
                    $stmtDel->close();
                }

                // Insert new token
                $stmtIns = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
                if ($stmtIns) {
                    $stmtIns->bind_param("sss", $email, $token, $expires_at);
                    if (!$stmtIns->execute()) {
                        $error = "❌ Failed to create password reset token: " . $stmtIns->error;
                    }
                    $stmtIns->close();

                    if (!$error) {
                        // Build reset link - assuming reset.php is in same directory
                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
                        $currentDir = rtrim(dirname($_SERVER['REQUEST_URI']), '/\\');
                        $resetLink = $protocol . "://" . $_SERVER['HTTP_HOST'] . $currentDir . "/reset.php?token=" . urlencode($token);

                        // Send reset email
                        $mail = new PHPMailer(true);
                        try {
                            $mail->isSMTP();
                            $mail->Host = 'smtp.gmail.com';
                            $mail->SMTPAuth = true;
                            $mail->Username = 'alphoncemhagama262@gmail.com'; // your email
                            $mail->Password = 'gkrqjxpksbaaqjpx';             // your app password
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port = 587;

                            $mail->SMTPOptions = [
                                'ssl' => [
                                    'verify_peer' => false,
                                    'verify_peer_name' => false,
                                    'allow_self_signed' => true,
                                ],
                            ];

                            $mail->setFrom('alphoncemhagama262@gmail.com', 'House Renting System');
                            $mail->addAddress($email);
                            $mail->isHTML(true);
                            $mail->Subject = '🔐 Password Reset Request';
                            $mail->Body = "
                                <div style='font-family:Arial,sans-serif;line-height:1.6;color:#333;'>
                                    <h2>Password Reset Request</h2>
                                    <p>Hi,</p>
                                    <p>You requested to reset your password. Click the button below to continue:</p>
                                    <p>
                                        <a href='$resetLink' style='display:inline-block;background:#0d6efd;color:#fff;padding:12px 20px;border-radius:5px;text-decoration:none;'>
                                            Reset My Password
                                        </a>
                                    </p>
                                    <p>This link will expire in 1 hour.</p>
                                    <p>If you didn’t request this, just ignore this email.</p>
                                    <hr>
                                    <small>Sent by House Renting System</small>
                                </div>";
                            $mail->AltBody = "Copy and paste this link to reset your password: $resetLink";

                            $mail->send();

                            $success = "✅ A password reset link has been sent to your email.";
                        } catch (Exception $e) {
                            $error = "❌ Failed to send email. Error: " . $mail->ErrorInfo;
                            error_log("PHPMailer Error: " . $mail->ErrorInfo);
                        }
                    }
                } else {
                    $error = "❌ Failed to create password reset token.";
                }
            } else {
                $error = "❌ No user found with that email.";
            }
            $stmt->close();
        } else {
            $error = "❌ Database error: " . $conn->error;
        }
    }
}

$page_title = "Forgot Password";
include 'header.php';
?>

<!-- Your existing CSS here -->
<style>
/* ... Your CSS from before (unchanged) ... */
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
.auth-box input[type="email"] {
    width: 100%;
    padding: 12px 15px;
    margin-bottom: 15px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 1rem;
    transition: border-color 0.3s ease;
}
.auth-box input:focus {
    border-color: #0d6efd;
    outline: none;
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
</style>

<div class="main-content">
    <div class="auth-box">
        <h2>🔑 Forgot Password</h2>

        <?php if ($error): ?>
            <div class="message error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="message success"><?= htmlspecialchars($success) ?></div>
        <?php else: ?>
            <form method="post" novalidate>
                <input name="email" type="email" placeholder="📧 Enter your email" required>
                <button type="submit">Send Reset Link</button>
            </form>
        <?php endif; ?>

        <p><a href="login.php">← Back to login</a></p>
    </div>
</div>

<?php include 'footer.php'; ?>

