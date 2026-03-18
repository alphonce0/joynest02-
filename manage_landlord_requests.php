<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require_once __DIR__ . '/includes/db.php';
include 'lang_loader.php'; // loads $lang array

// Check admin access
if (!isset($_SESSION['user']) || $_SESSION['user']['user_type'] !== 'admin') {
    echo "<div style='max-width:400px;margin:50px auto;text-align:center;color:red;'>"
        . htmlspecialchars($lang['access_denied'] ?? "Access denied.") .
        "</div>";
    exit;
}

$page_title = $lang['manage_landlord_requests'] ?? "Manage Landlord Requests";
include 'header.php';

$message = '';

// Handle Approve or Reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    joynestRequireCsrfOrAbort('manage_landlord_requests.php');

    $requestId = intval($_POST['request_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($requestId > 0 && in_array($action, ['approve', 'reject'], true)) {
        $stmt = $conn->prepare("SELECT user_id FROM landlord_verifications WHERE id = ?");
        $stmt->bind_param("i", $requestId);
        $stmt->execute();
        $res = $stmt->get_result();
        $request = $res->fetch_assoc();
        $stmt->close();

        if ($request) {
            $userId = $request['user_id'];

            $conn->begin_transaction();

            try {
                if ($action === 'approve') {
                    $stmt1 = $conn->prepare("UPDATE users SET user_type = 'landlord' WHERE id = ?");
                    $stmt1->bind_param("i", $userId);
                    $stmt1->execute();
                    $stmt1->close();

                    $stmt2 = $conn->prepare("UPDATE landlord_verifications SET status = 'approved', approved_date = NOW() WHERE id = ?");
                    $stmt2->bind_param("i", $requestId);
                    $stmt2->execute();
                    $stmt2->close();

                    $msg = "Your landlord verification request has been approved. You are now a landlord.";
                    $stmt3 = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                    $stmt3->bind_param("is", $userId, $msg);
                    $stmt3->execute();
                    $stmt3->close();

                    $message = $lang['approve_success'] ?? "Request approved successfully.";
                } else {
                    $stmt4 = $conn->prepare("UPDATE landlord_verifications SET status = 'rejected', approved_date = NULL WHERE id = ?");
                    $stmt4->bind_param("i", $requestId);
                    $stmt4->execute();
                    $stmt4->close();

                    $msg = "Your landlord verification request has been rejected.";
                    $stmt5 = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                    $stmt5->bind_param("is", $userId, $msg);
                    $stmt5->execute();
                    $stmt5->close();

                    $message = $lang['reject_success'] ?? "Request rejected successfully.";
                }

                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('manage_landlord_requests failed: ' . $e->getMessage());
                $message = $lang['invalid_request'] ?? "Unable to process the request right now.";
            }
        } else {
            $message = $lang['no_landlord_requests'] ?? "No landlord requests found.";
        }
    } else {
        $message = $lang['invalid_request'] ?? "Invalid request.";
    }
}

// Load requests
$sql = "SELECT lv.id, lv.request_date, lv.status, u.id AS user_id, u.name, u.email, lv.house_certificate, lv.national_id,
               up.phone
        FROM landlord_verifications lv
        JOIN users u ON lv.user_id = u.id
        LEFT JOIN user_profiles up ON u.id = up.user_id
        ORDER BY lv.request_date DESC";
$result = $conn->query($sql);
?>

<style>
    .requests-container {
        max-width: 1000px;
        margin: 40px auto;
        background: #fff;
        padding: 25px 30px;
        border-radius: 14px;
        box-shadow: 0 8px 20px rgba(0,0,0,0.1);
    }
    h2 {
        text-align: center;
        margin-bottom: 30px;
        color: #0d6efd;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        font-size: 1rem;
    }
    th, td {
        border: 1px solid #ddd;
        padding: 12px 15px;
        text-align: left;
        vertical-align: middle;
    }
    th {
        background-color: #007bff;
        color: white;
    }
    tr:nth-child(even) {
        background-color: #f9f9f9;
    }
    form.inline {
        display: inline;
    }
    button.approve {
        background-color: #34d399;
        color: #065f46;
        border: none;
        padding: 6px 14px;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        margin-right: 8px;
        transition: background-color 0.3s ease;
    }
    button.approve:hover {
        background-color: #22c55e;
    }
    button.reject {
        background-color: #f87171;
        color: #7f1d1d;
        border: none;
        padding: 6px 14px;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        transition: background-color 0.3s ease;
    }
    button.reject:hover {
        background-color: #ef4444;
    }
    .message {
        background: #e0f7e9;
        color: #065f46;
        padding: 12px;
        margin-bottom: 20px;
        text-align: center;
        border-radius: 8px;
        font-weight: 600;
    }
    .status {
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 12px;
        display: inline-block;
        text-transform: capitalize;
    }
    .status.pending { background-color: #facc15; color: #1f2937; }
    .status.approved { background-color: #34d399; color: #065f46; }
    .status.rejected { background-color: #f87171; color: #7f1d1d; }
    a.doc-link {
        color: #2563eb;
        text-decoration: underline;
    }
</style>

<div class="requests-container">
    <h2><?= htmlspecialchars($page_title) ?></h2>

    <?php if (!empty($message)): ?>
        <div class="message"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($result && $result->num_rows > 0): ?>
        <div class="table-responsive">
    <table>

            <thead>
                <tr>
                    <th><?= htmlspecialchars($lang['name'] ?? 'Name') ?></th>
                    <th><?= htmlspecialchars($lang['email'] ?? 'Email') ?></th>
                    <th><?= htmlspecialchars($lang['phone'] ?? 'Phone') ?></th>
                    <th>House Certificate</th>
                    <th>National ID</th>
                    <th><?= htmlspecialchars($lang['requested_on'] ?? 'Requested On') ?></th>
                    <th><?= htmlspecialchars($lang['status'] ?? 'Status') ?></th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($row['name']) ?></td>
                    <td><?= htmlspecialchars($row['email']) ?></td>
                    <td><?= htmlspecialchars($row['phone']) ?></td>
                    <td>
                        <?php if (!empty($row['house_certificate'])): ?>
                            <a class="doc-link" href="<?= htmlspecialchars($row['house_certificate']) ?>" target="_blank" rel="noopener noreferrer">View</a>
                        <?php else: ?>
                            N/A
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($row['national_id'])): ?>
                            <a class="doc-link" href="<?= htmlspecialchars($row['national_id']) ?>" target="_blank" rel="noopener noreferrer">View</a>
                        <?php else: ?>
                            N/A
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars(date("Y-m-d", strtotime($row['request_date']))) ?></td>
                    <td><span class="status <?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars(ucfirst($row['status'])) ?></span></td>
                    <td>
                        <?php if ($row['status'] === 'pending'): ?>
                            <form method="POST" class="inline" onsubmit="return confirm('Approve this landlord request?');">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                                <input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="approve">Approve</button>
                            </form>
                            <form method="POST" class="inline" onsubmit="return confirm('Reject this landlord request?');">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars(joynestCsrfToken()) ?>">
                                <input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="reject">Reject</button>
                            </form>
                        <?php else: ?>
                            <em><?= htmlspecialchars($lang[$row['status']] ?? ucfirst($row['status'])) ?></em>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
        </div>
    <?php else: ?>
        <p style="text-align:center; font-size:1.2rem; color:#777;"><?= htmlspecialchars($lang['no_landlord_requests'] ?? "No landlord requests found.") ?></p>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>

