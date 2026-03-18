<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once 'includes/db.php';
include 'lang_loader.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'tenant') {
    header("Location: login.php");
    exit;
}

$tenant_id = $_SESSION['user']['id'];

// Fetch tenant info
$stmt = $conn->prepare("
    SELECT u.id, u.name, u.email, u.phone, u.created_at, rp.contract_file
    FROM users u
    LEFT JOIN user_profiles rp ON u.id = rp.user_id
    WHERE u.id = ?
");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$result = $stmt->get_result();
$tenant = $result->fetch_assoc();

// Count bookings
$bookings_stmt = $conn->prepare("SELECT COUNT(*) AS booking_count FROM bookings WHERE tenant_id = ?");
$bookings_stmt->bind_param("i", $tenant_id);
$bookings_stmt->execute();
$booking_result = $bookings_stmt->get_result();
$booking_data = $booking_result->fetch_assoc();
$booking_count = $booking_data['booking_count'] ?? 0;

$page_title = $lang['contract_report'] ?? 'Tenant Contract Report';
include 'header.php';
?>

<style>
  .tenant-report-container {
    max-width: 900px;
    margin: 40px auto;
    background-color: #ffffff;
    border-radius: 12px;
    box-shadow: 0 0 20px rgba(0, 0, 0, 0.05);
    padding: 30px;
  }

  .tenant-report-title {
    font-size: 28px;
    font-weight: 700;
    color: #007BFF;
    margin-bottom: 20px;
    text-align: center;
  }

  .tenant-info p {
    font-size: 16px;
    margin-bottom: 10px;
  }

  .tenant-info strong {
    color: #333;
  }

  .contract-section h5 {
    font-size: 20px;
    font-weight: 600;
    color: #444;
    margin-top: 30px;
    margin-bottom: 15px;
  }

  .contract-section .no-contract {
    color: #dc3545;
    font-weight: 500;
  }

  .contract-section embed,
  .contract-section img {
    width: 100%;
    border-radius: 8px;
    border: 1px solid #ccc;
  }

  .export-btn {
    margin-top: 20px;
    text-align: right;
  }

  .export-btn .btn {
    background-color: #28a745;
    color: white;
    border: none;
    padding: 10px 18px;
    font-size: 16px;
    border-radius: 5px;
    transition: background-color 0.3s ease;
    text-decoration: none;
    display: inline-block;
  }

  .export-btn .btn:hover {
    background-color: #218838;
  }

  @media (max-width: 767px) {
    .tenant-info {
      font-size: 15px;
    }

    .export-btn {
      text-align: center;
    }
  }
</style>

<!-- ✅ Tenant Report Content -->
<div class="container tenant-report-container">
  <h3 class="tenant-report-title"><?= $lang['tenant_profile_summary'] ?? 'Tenant Profile Summary' ?></h3>

  <div class="row tenant-info">
    <div class="col-md-6">
      <p><strong><?= $lang['name'] ?? 'Name' ?>:</strong> <?= htmlspecialchars($tenant['name']) ?></p>
      <p><strong><?= $lang['email'] ?? 'Email' ?>:</strong> <?= htmlspecialchars($tenant['email']) ?></p>
      <p><strong><?= $lang['phone'] ?? 'Phone' ?>:</strong> <?= htmlspecialchars($tenant['phone']) ?></p>
    </div>
    <div class="col-md-6">
      <p><strong><?= $lang['bookings'] ?? 'Bookings' ?>:</strong> <?= $booking_count ?></p>
      <p><strong><?= $lang['account_created'] ?? 'Account Created' ?>:</strong>
        <?= date("F j, Y", strtotime($tenant['created_at'])) ?></p>
    </div>
  </div>

  <div class="contract-section">
    <h5><?= $lang['contract_agreement'] ?? 'Contract Agreement' ?></h5>

    <?php if (!empty($tenant['contract_file']) && file_exists('uploads/contracts/' . $tenant['contract_file'])): ?>
      <?php
        $file_path = 'uploads/contracts/' . $tenant['contract_file'];
        $file_ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
      ?>

      <div class="mt-3">
        <?php if ($file_ext === 'pdf'): ?>
          <embed src="<?= $file_path ?>" type="application/pdf" height="450px" />
        <?php else: ?>
          <img src="<?= $file_path ?>" alt="Contract">
        <?php endif; ?>
      </div>

      <div class="export-btn">
        <a href="<?= $file_path ?>" download class="btn">
          <?= $lang['download_contract'] ?? 'Download Contract' ?>
        </a>
      </div>
    <?php else: ?>
      <p class="no-contract mt-3"><?= $lang['no_contract_uploaded'] ?? 'No contract uploaded yet.' ?></p>

      <div class="export-btn">
        <button type="button" class="btn" onclick="alert('<?= $lang['no_contract_warning'] ?? 'No contract available to export.' ?>')">
          <?= $lang['download_contract'] ?? 'Download Contract' ?>
        </button>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include 'footer.php'; ?>


