<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
include_once 'includes/account_features.php';
require_once 'includes/rental_application_helper.php';
require_once 'includes/input_validation.php';

if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$name = $email = $phone = $user_type = $occupation = $identityNumber = $documentType = '';
$houseCertPath = $nidPath = '';

rentalApplicationEnsureSchema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!joynestVerifyCsrf($_POST['csrf'] ?? null)) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    }

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $occupation = trim($_POST['occupation'] ?? '');
    $identityNumber = trim($_POST['identity_number'] ?? '');
    $documentType = trim($_POST['document_type'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $user_type = trim($_POST['user_type'] ?? '');

    if ($name === '' || $email === '' || $phone === '' || $password === '' || $confirm === '' || $user_type === '') $errors[] = 'All fields are required.';
    if ($name !== '' && !preg_match('/^[a-zA-Z\s]{2,}$/', $name)) $errors[] = 'Name must be at least 2 characters and contain only letters and spaces.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';
    if ($phone !== '' && !joynestIsValidTanzaniaPhone($phone)) $errors[] = joynestPhoneValidationMessage();
    $documentError = joynestValidateDocumentSelection($documentType, $identityNumber);
    if ($documentError !== null) $errors[] = $documentError;
    if ($password !== '') {
        if ($password !== $confirm) $errors[] = 'Passwords do not match.';
        elseif (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[\W]/', $password)) $errors[] = 'Password must be at least 8 characters long and include uppercase, lowercase, number, and special character.';
    }
    if (!in_array($user_type, ['tenant', 'landlord'], true)) $errors[] = 'Invalid user type selected.';

    if ($user_type === 'landlord' && !$errors) {
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'documents';
        if (!empty($_FILES['house_certificate']['name'])) {
            try {
                $houseCertPath = 'uploads/documents/' . joynestStoreUploadedFile($_FILES['house_certificate'], $uploadDir, [
                    'prefix' => 'house_certificate',
                    'allowed_extensions' => ['pdf'],
                    'allowed_mimes' => ['application/pdf'],
                    'max_size' => 5 * 1024 * 1024,
                ]);
            } catch (RuntimeException $e) {
                $errors[] = 'House certificate upload failed: ' . $e->getMessage();
            }
        } else $errors[] = 'House certificate is required.';

        if (!empty($_FILES['national_id']['name'])) {
            try {
                $nidPath = 'uploads/documents/' . joynestStoreUploadedFile($_FILES['national_id'], $uploadDir, [
                    'prefix' => 'national_id',
                    'allowed_extensions' => ['pdf'],
                    'allowed_mimes' => ['application/pdf'],
                    'max_size' => 5 * 1024 * 1024,
                ]);
            } catch (RuntimeException $e) {
                $errors[] = 'National ID upload failed: ' . $e->getMessage();
            }
        } else $errors[] = 'National ID is required.';
    }

    if (!$errors) {
        $check = $conn->prepare('SELECT id FROM users WHERE email = ?');
        $check->bind_param('s', $email);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) $errors[] = 'Email already registered.';
        $check->close();
    }

    if (!$errors) {
        $phone = joynestNormalizeTanzaniaPhone($phone);
        $documentType = joynestNormalizeDocumentType($documentType);
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $actual_user_type = $user_type === 'landlord' ? 'pending_landlord' : $user_type;
        $stmt = $conn->prepare('INSERT INTO users (name, email, password, phone, user_type, house_certificate, national_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssssss', $name, $email, $hashed, $phone, $actual_user_type, $houseCertPath, $nidPath);
        if ($stmt->execute()) {
            $user_id = (int) $stmt->insert_id;
            ensureUserTrialStatus($conn, $user_id);
            $profile = $conn->prepare('INSERT INTO user_profiles (user_id, name, phone, occupation, identity_number, document_type) VALUES (?, ?, ?, ?, ?, ?)');
            $profile->bind_param('isssss', $user_id, $name, $phone, $occupation, $identityNumber, $documentType);
            $profile->execute();
            $profile->close();
            if ($actual_user_type === 'pending_landlord') {
                $verify = $conn->prepare("INSERT INTO landlord_verifications (user_id, request_date, status, house_certificate, national_id) VALUES (?, NOW(), 'pending', ?, ?)");
                $verify->bind_param('iss', $user_id, $houseCertPath, $nidPath);
                $verify->execute();
                $verify->close();
            }
            $_SESSION['user'] = ['id' => $user_id, 'name' => $name, 'email' => $email, 'user_type' => $actual_user_type];
            header('Location: dashboard.php');
            exit;
        }
        $errors[] = 'Registration failed: ' . $conn->error;
        $stmt->close();
    }
}

$page_title = 'Create JoyNest Account';
include 'header.php';
?>
<style>
.reg-grid{display:grid;grid-template-columns:minmax(0,1.1fr) 460px;gap:22px}.reg-card{padding:24px}.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.field{display:grid;gap:8px}.field label{font-weight:800}.reg-card input,.reg-card select{width:100%}.upload-card{padding:18px;border-radius:18px;background:var(--shell-brand-soft);display:grid;gap:10px;margin-top:12px}.helper{color:var(--shell-muted)}@media (max-width:980px){.reg-grid,.field-grid{grid-template-columns:1fr}}
</style>
<div class="page-shell">
  <div class="reg-grid">
    <section class="section-card page-hero">
      <span class="info-pill"><i class="fas fa-house-user"></i> Join JoyNest</span>
      <h2 class="hero-title">Simple registration for anyone.</h2>
      <p class="hero-text">Create a tenant or landlord account, enjoy your 3-month free access period, and start finding your happy home with a more welcoming signup flow.</p>
      <div class="stat-grid" style="margin-top:22px;">
        <div class="glass-stat"><strong>3 months</strong><span>Free access</span></div>
        <div class="glass-stat"><strong>56</strong><span>Sample homes ready</span></div>
      </div>
    </section>
    <section class="section-card reg-card">
      <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $e) echo '<div>' . htmlspecialchars($e) . '</div>'; ?></div><?php endif; ?>
<form method="POST" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
        <div class="field-grid">
          <div class="field"><label for="name">Full name</label><input id="name" type="text" name="name" value="<?= htmlspecialchars($name) ?>" required></div>
          <div class="field"><label for="phone">Phone</label><input id="phone" type="text" name="phone" value="<?= htmlspecialchars($phone !== '' ? joynestPhoneForInput($phone) : '255') ?>" placeholder="255712345678" inputmode="numeric" pattern="255[0-9]{9}" data-tz-phone required></div>
        </div>
        <div class="field" style="margin-top:12px;"><label for="email">Email</label><input id="email" type="email" name="email" value="<?= htmlspecialchars($email) ?>" required></div>
        <div class="field-grid" style="margin-top:12px;">
          <div class="field"><label for="occupation">Occupation</label><input id="occupation" type="text" name="occupation" value="<?= htmlspecialchars($occupation) ?>" placeholder="Teacher, Nurse, Driver"></div>
          <div class="field">
            <label for="document_type">Document type</label>
            <select id="document_type" name="document_type">
              <option value="">Select document type</option>
              <?php foreach (joynestSupportedDocumentTypes() as $docValue => $docLabel): ?>
                <option value="<?= htmlspecialchars($docValue) ?>" <?= $documentType === $docValue ? 'selected' : '' ?>><?= htmlspecialchars($docLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="field" style="margin-top:12px;">
          <label for="identity_number">Document number</label>
          <input id="identity_number" type="text" name="identity_number" value="<?= htmlspecialchars($identityNumber) ?>" placeholder="<?= htmlspecialchars(joynestDocumentPlaceholder($documentType)) ?>">
        </div>
        </div>
        <div class="field-grid" style="margin-top:12px;">
          <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required></div>
          <div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" required></div>
        </div>
        <div class="field" style="margin-top:12px;"><label for="user_type">Account type</label><select id="user_type" name="user_type" required><option value="">Select role</option><option value="tenant" <?= $user_type === 'tenant' ? 'selected' : '' ?>>Tenant</option><option value="landlord" <?= $user_type === 'landlord' ? 'selected' : '' ?>>Landlord</option></select></div>
        <div id="landlordFields" class="upload-card" style="display:none;">
          <div class="helper">Landlords can upload verification documents now so approval is faster.</div>
          <div class="field"><label>House certificate (PDF)</label><input type="file" name="house_certificate" accept=".pdf"></div>
          <div class="field"><label>National ID (PDF)</label><input type="file" name="national_id" accept=".pdf"></div>
        </div>
        <div class="hero-actions"><button class="btn-brand" type="submit"><i class="fas fa-user-plus"></i>Create account</button><a class="btn-brand-outline" href="login.php">Already registered?</a></div>
      </form>
    </section>
  </div>
</div>
<script>
const typeSelect = document.getElementById('user_type');
const landlordFields = document.getElementById('landlordFields');
const documentTypeSelect = document.getElementById('document_type');
const identityInput = document.getElementById('identity_number');
function toggleLandlordFields(){ landlordFields.style.display = typeSelect.value === 'landlord' ? 'grid' : 'none'; }
typeSelect.addEventListener('change', toggleLandlordFields); toggleLandlordFields();
const documentPlaceholders = {
  nida: '19901234-12345-00001-00',
  passport: 'AB1234567',
  driving_license: 'TZ-DL-1234567',
  voter_id: 'VOTER-123456789',
  other: 'Enter document number'
};
function updateDocumentPlaceholder() {
  identityInput.placeholder = documentPlaceholders[documentTypeSelect.value] || 'Enter document number';
}
function normalizePhoneInput(event) {
  const digits = event.target.value.replace(/\D+/g, '');
  event.target.value = digits === '' ? '255' : (digits.startsWith('255') ? digits : '255' + digits.replace(/^0+/, ''));
}
documentTypeSelect.addEventListener('change', updateDocumentPlaceholder);
updateDocumentPlaceholder();
document.querySelectorAll('[data-tz-phone]').forEach((input) => {
  input.addEventListener('blur', normalizePhoneInput);
});
</script>
<?php include 'footer.php'; ?>

