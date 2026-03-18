<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/input_validation.php';

if (!isset($_SESSION['user']['id'])) {
    header('Location: login.php');
    exit;
}

rentalApplicationEnsureSchema($conn);

$userId = (int) $_SESSION['user']['id'];
$error = '';

function saveUserProfile(mysqli $conn, int $userId, string $name, string $phone, string $bio, string $occupation, string $identityNumber, string $documentType, string $emergencyName, string $emergencyPhone, string $paymentAccountName, string $mpesaNumber, string $tigoPesaNumber, string $airtelMoneyNumber, string $bankName, string $bankAccountName, string $bankAccountNumber, ?string $profilePic = null): bool
{
    $conn->begin_transaction();

    try {
        $stmtUser = $conn->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?');
        $stmtUser->bind_param('ssi', $name, $phone, $userId);
        $stmtUser->execute();
        $stmtUser->close();

        $check = $conn->prepare('SELECT id FROM user_profiles WHERE user_id = ?');
        $check->bind_param('i', $userId);
        $check->execute();
        $exists = $check->get_result()->num_rows > 0;
        $check->close();

        if ($exists) {
            if ($profilePic !== null) {
                $stmt = $conn->prepare('UPDATE user_profiles SET name = ?, phone = ?, bio = ?, occupation = ?, identity_number = ?, document_type = ?, emergency_contact_name = ?, emergency_contact_phone = ?, payment_account_name = ?, mpesa_number = ?, tigo_pesa_number = ?, airtel_money_number = ?, bank_name = ?, bank_account_name = ?, bank_account_number = ?, profile_pic = ? WHERE user_id = ?');
                $stmt->bind_param('ssssssssssssssssi', $name, $phone, $bio, $occupation, $identityNumber, $documentType, $emergencyName, $emergencyPhone, $paymentAccountName, $mpesaNumber, $tigoPesaNumber, $airtelMoneyNumber, $bankName, $bankAccountName, $bankAccountNumber, $profilePic, $userId);
            } else {
                $stmt = $conn->prepare('UPDATE user_profiles SET name = ?, phone = ?, bio = ?, occupation = ?, identity_number = ?, document_type = ?, emergency_contact_name = ?, emergency_contact_phone = ?, payment_account_name = ?, mpesa_number = ?, tigo_pesa_number = ?, airtel_money_number = ?, bank_name = ?, bank_account_name = ?, bank_account_number = ? WHERE user_id = ?');
                $stmt->bind_param('sssssssssssssssi', $name, $phone, $bio, $occupation, $identityNumber, $documentType, $emergencyName, $emergencyPhone, $paymentAccountName, $mpesaNumber, $tigoPesaNumber, $airtelMoneyNumber, $bankName, $bankAccountName, $bankAccountNumber, $userId);
            }
        } else {
            $stmt = $conn->prepare('INSERT INTO user_profiles (user_id, name, phone, bio, occupation, identity_number, document_type, emergency_contact_name, emergency_contact_phone, payment_account_name, mpesa_number, tigo_pesa_number, airtel_money_number, bank_name, bank_account_name, bank_account_number, profile_pic) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('issssssssssssssss', $userId, $name, $phone, $bio, $occupation, $identityNumber, $documentType, $emergencyName, $emergencyPhone, $paymentAccountName, $mpesaNumber, $tigoPesaNumber, $airtelMoneyNumber, $bankName, $bankAccountName, $bankAccountNumber, $profilePic);
        }

        $stmt->execute();
        $stmt->close();
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $GLOBALS['error'] = 'Error updating profile: ' . $e->getMessage();
        return false;
    }
}

$stmt = $conn->prepare('SELECT name, phone, bio, occupation, identity_number, document_type, emergency_contact_name, emergency_contact_phone, payment_account_name, mpesa_number, tigo_pesa_number, airtel_money_number, bank_name, bank_account_name, bank_account_number, profile_pic FROM user_profiles WHERE user_id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc() ?: [
    'name' => $_SESSION['user']['name'] ?? '',
    'phone' => $_SESSION['user']['phone'] ?? '',
    'bio' => '',
    'occupation' => '',
    'identity_number' => '',
    'document_type' => '',
    'emergency_contact_name' => '',
    'emergency_contact_phone' => '',
    'payment_account_name' => '',
    'mpesa_number' => '',
    'tigo_pesa_number' => '',
    'airtel_money_number' => '',
    'bank_name' => '',
    'bank_account_name' => '',
    'bank_account_number' => '',
    'profile_pic' => '',
];
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!joynestVerifyCsrf($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $bio = trim((string) ($_POST['bio'] ?? ''));
    $occupation = trim((string) ($_POST['occupation'] ?? ''));
    $identityNumber = trim((string) ($_POST['identity_number'] ?? ''));
    $documentType = trim((string) ($_POST['document_type'] ?? ''));
    $emergencyName = trim((string) ($_POST['emergency_contact_name'] ?? ''));
    $emergencyPhone = trim((string) ($_POST['emergency_contact_phone'] ?? ''));
    $paymentAccountName = trim((string) ($_POST['payment_account_name'] ?? ''));
    $mpesaNumber = trim((string) ($_POST['mpesa_number'] ?? ''));
    $tigoPesaNumber = trim((string) ($_POST['tigo_pesa_number'] ?? ''));
    $airtelMoneyNumber = trim((string) ($_POST['airtel_money_number'] ?? ''));
    $bankName = trim((string) ($_POST['bank_name'] ?? ''));
    $bankAccountName = trim((string) ($_POST['bank_account_name'] ?? ''));
    $bankAccountNumber = trim((string) ($_POST['bank_account_number'] ?? ''));
    $pic = null;

    if (!$error && $name === '') {
        $error = 'Full name is required.';
    }

    if (!$error && $phone !== '' && !joynestIsValidTanzaniaPhone($phone)) {
        $error = joynestPhoneValidationMessage();
    }

    $documentError = joynestValidateDocumentSelection($documentType, $identityNumber);
    if (!$error && $documentError !== null) {
        $error = $documentError;
    }

    foreach ([
        'Emergency contact phone' => $emergencyPhone,
        'M-Pesa number' => $mpesaNumber,
        'Tigo Pesa number' => $tigoPesaNumber,
        'Airtel Money number' => $airtelMoneyNumber,
    ] as $label => $number) {
        if (!$error && $number !== '' && !joynestIsValidTanzaniaPhone($number)) {
            $error = $label . ' must be a valid Tanzania number starting with 255.';
        }
    }

    if (!$error && !empty($_FILES['profile_pic']['name']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
        try {
            $dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
            $pic = joynestStoreUploadedFile($_FILES['profile_pic'], $dir, [
                'prefix' => 'profile',
                'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif'],
                'allowed_mimes' => ['image/jpeg', 'image/png', 'image/gif'],
                'max_size' => 4 * 1024 * 1024,
            ]);

            if (!empty($profile['profile_pic'])) {
                $oldPath = $dir . DIRECTORY_SEPARATOR . basename((string) $profile['profile_pic']);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }

    if (!$error) {
        $phone = $phone !== '' ? joynestNormalizeTanzaniaPhone($phone) : '';
        $documentType = joynestNormalizeDocumentType($documentType);
        $emergencyPhone = $emergencyPhone !== '' ? joynestNormalizeTanzaniaPhone($emergencyPhone) : '';
        $mpesaNumber = $mpesaNumber !== '' ? joynestNormalizeTanzaniaPhone($mpesaNumber) : '';
        $tigoPesaNumber = $tigoPesaNumber !== '' ? joynestNormalizeTanzaniaPhone($tigoPesaNumber) : '';
        $airtelMoneyNumber = $airtelMoneyNumber !== '' ? joynestNormalizeTanzaniaPhone($airtelMoneyNumber) : '';
    }

    if (!$error && saveUserProfile($conn, $userId, $name, $phone, $bio, $occupation, $identityNumber, $documentType, $emergencyName, $emergencyPhone, $paymentAccountName, $mpesaNumber, $tigoPesaNumber, $airtelMoneyNumber, $bankName, $bankAccountName, $bankAccountNumber, $pic)) {
        $_SESSION['user']['name'] = $name;
        $_SESSION['user']['phone'] = $phone;
        header('Location: profile.php?updated=1');
        exit;
    }
}

$page_title = 'Edit Profile';
include 'header.php';
?>
<style>
.edit-wrap{max-width:980px;margin:0 auto;display:grid;gap:22px}.edit-card{padding:24px}.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.thumb{width:90px;height:90px;border-radius:22px;object-fit:cover;margin-top:8px}@media (max-width:800px){.field-grid{grid-template-columns:1fr}}
</style>
<div class="page-shell edit-wrap">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-user-pen"></i> Profile settings</span>
    <h2 class="hero-title">Update your JoyNest profile details.</h2>
    <p class="hero-text">Keep your contact information, verification details, emergency contacts, and landlord payment details current for a smoother rental workflow.</p>
  </section>

  <section class="section-card edit-card">
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
      <div class="field-grid">
        <div><label for="name">Full Name</label><input id="name" name="name" type="text" value="<?= htmlspecialchars((string) $profile['name']) ?>" required></div>
        <div><label for="phone">Phone Number</label><input id="phone" name="phone" type="text" value="<?= htmlspecialchars(($profile['phone'] ?? '') !== '' ? joynestPhoneForInput((string) $profile['phone']) : '255') ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone></div>
      </div>
      <div class="field-grid" style="margin-top:12px;">
        <div><label for="occupation">Occupation</label><input id="occupation" name="occupation" type="text" value="<?= htmlspecialchars((string) $profile['occupation']) ?>"></div>
        <div><label for="document_type">Document Type</label><select id="document_type" name="document_type"><option value="">Select document type</option><?php foreach (joynestSupportedDocumentTypes() as $docValue => $docLabel): ?><option value="<?= htmlspecialchars($docValue) ?>" <?= (($profile['document_type'] ?? '') === $docValue) ? 'selected' : '' ?>><?= htmlspecialchars($docLabel) ?></option><?php endforeach; ?></select></div>
      </div>
      <div style="margin-top:12px;"><label for="identity_number">Document Number</label><input id="identity_number" name="identity_number" type="text" value="<?= htmlspecialchars((string) $profile['identity_number']) ?>" placeholder="<?= htmlspecialchars(joynestDocumentPlaceholder((string) ($profile['document_type'] ?? ''))) ?>"></div>
      <div class="field-grid" style="margin-top:12px;">
        <div><label for="emergency_contact_name">Emergency Contact Name</label><input id="emergency_contact_name" name="emergency_contact_name" type="text" value="<?= htmlspecialchars((string) $profile['emergency_contact_name']) ?>"></div>
        <div><label for="emergency_contact_phone">Emergency Contact Phone</label><input id="emergency_contact_phone" name="emergency_contact_phone" type="text" value="<?= htmlspecialchars((string) (($profile['emergency_contact_phone'] ?? '') !== '' ? joynestPhoneForInput((string) $profile['emergency_contact_phone']) : '')) ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone></div>
      </div>
      <?php if (($_SESSION['user']['user_type'] ?? '') === 'landlord'): ?>
      <div style="margin-top:18px;"><strong style="display:block;margin-bottom:10px;">Landlord Payment Details</strong></div>
      <div class="field-grid" style="margin-top:12px;">
        <div><label for="payment_account_name">Account / Receiver Name</label><input id="payment_account_name" name="payment_account_name" type="text" value="<?= htmlspecialchars((string) $profile['payment_account_name']) ?>"></div>
        <div><label for="mpesa_number">M-Pesa Number</label><input id="mpesa_number" name="mpesa_number" type="text" value="<?= htmlspecialchars((string) (($profile['mpesa_number'] ?? '') !== '' ? joynestPhoneForInput((string) $profile['mpesa_number']) : '')) ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone></div>
      </div>
      <div class="field-grid" style="margin-top:12px;">
        <div><label for="tigo_pesa_number">Tigo Pesa Number</label><input id="tigo_pesa_number" name="tigo_pesa_number" type="text" value="<?= htmlspecialchars((string) (($profile['tigo_pesa_number'] ?? '') !== '' ? joynestPhoneForInput((string) $profile['tigo_pesa_number']) : '')) ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone></div>
        <div><label for="airtel_money_number">Airtel Money Number</label><input id="airtel_money_number" name="airtel_money_number" type="text" value="<?= htmlspecialchars((string) (($profile['airtel_money_number'] ?? '') !== '' ? joynestPhoneForInput((string) $profile['airtel_money_number']) : '')) ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone></div>
      </div>
      <div class="field-grid" style="margin-top:12px;">
        <div><label for="bank_name">Bank Name</label><input id="bank_name" name="bank_name" type="text" value="<?= htmlspecialchars((string) $profile['bank_name']) ?>"></div>
        <div><label for="bank_account_name">Bank Account Name</label><input id="bank_account_name" name="bank_account_name" type="text" value="<?= htmlspecialchars((string) $profile['bank_account_name']) ?>"></div>
      </div>
      <div class="field-grid" style="margin-top:12px;">
        <div><label for="bank_account_number">Bank Account Number</label><input id="bank_account_number" name="bank_account_number" type="text" value="<?= htmlspecialchars((string) $profile['bank_account_number']) ?>"></div>
      </div>
      <?php endif; ?>
      <div style="margin-top:12px;"><label for="bio">Bio</label><textarea id="bio" name="bio" rows="5"><?= htmlspecialchars((string) $profile['bio']) ?></textarea></div>
      <div style="margin-top:12px;">
        <label for="profile_pic">Profile Picture</label>
        <?php if (!empty($profile['profile_pic'])): ?><img src="uploads/<?= htmlspecialchars((string) $profile['profile_pic']) ?>" class="thumb" alt="Current picture"><?php endif; ?>
        <input id="profile_pic" name="profile_pic" type="file" accept=".jpg,.jpeg,.png,.gif">
      </div>
      <div class="hero-actions">
        <button type="submit" class="btn-brand">Save Changes</button>
        <a href="profile.php" class="btn-brand-outline">Cancel</a>
      </div>
    </form>
  </section>
</div>
<script>
const profileDocumentType = document.getElementById('document_type');
const profileIdentityInput = document.getElementById('identity_number');
const profileDocumentPlaceholders = {
  nida: '19901234-12345-00001-00',
  passport: 'AB1234567',
  driving_license: 'TZ-DL-1234567',
  voter_id: 'VOTER-123456789',
  other: 'Enter document number'
};
function updateProfileDocumentPlaceholder() {
  profileIdentityInput.placeholder = profileDocumentPlaceholders[profileDocumentType.value] || 'Enter document number';
}
function normalizeTzPhoneInput(event) {
  const digits = event.target.value.replace(/\D+/g, '');
  if (digits === '') {
    event.target.value = '';
    return;
  }
  event.target.value = digits.startsWith('255') ? digits : '255' + digits.replace(/^0+/, '');
}
profileDocumentType.addEventListener('change', updateProfileDocumentPlaceholder);
updateProfileDocumentPlaceholder();
document.querySelectorAll('[data-tz-phone]').forEach((input) => {
  input.addEventListener('blur', normalizeTzPhoneInput);
});
</script>
<?php include 'footer.php'; ?>
