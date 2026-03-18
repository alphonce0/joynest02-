<?php
include 'includes/db.php';
include 'header.php';

$result = $conn->query("
    SELECT v.id AS request_id, u.id AS user_id, u.name, u.email, u.phone, v.status, v.request_date 
    FROM landlord_verifications v
    JOIN users u ON v.user_id = u.id
    WHERE v.status = 'pending'
");
?>

<h2>Pending Landlord Requests</h2>
<table border="1">
    <tr>
        <th>Name</th><th>Email</th><th>Phone</th><th>Requested On</th><th>Actions</th>
    </tr>
    <?php while($row = $result->fetch_assoc()): ?>
    <tr>
        <td><?= htmlspecialchars($row['name']) ?></td>
        <td><?= htmlspecialchars($row['email']) ?></td>
        <td><?= htmlspecialchars($row['phone']) ?></td>
        <td><?= htmlspecialchars($row['request_date']) ?></td>
        <td>
            <a href="approve_landlord.php?id=<?= $row['request_id'] ?>">✅ Approve</a> | 
            <a href="reject_landlord.php?id=<?= $row['request_id'] ?>">❌ Reject</a>
        </td>
    </tr>
    <?php endwhile; ?>
</table>

<?php include 'footer.php'; ?>

