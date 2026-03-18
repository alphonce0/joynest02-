<?php

function notificationFetchUserIdsByRole(mysqli $conn, string $role): array
{
    $stmt = $conn->prepare('SELECT id FROM users WHERE user_type = ?');
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('s', $role);
    $stmt->execute();
    $result = $stmt->get_result();
    $userIds = [];
    while ($row = $result->fetch_assoc()) {
        $userIds[] = (int) $row['id'];
    }
    $stmt->close();

    return $userIds;
}

function bookingColumnExists(mysqli $conn, string $column): bool
{
    static $cache = [];
    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }
    $safe = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM bookings LIKE '{$safe}'");
    $cache[$column] = $result instanceof mysqli_result && $result->num_rows > 0;
    return $cache[$column];
}

function createNotification(mysqli $conn, int $userId, string $type, string $message, ?string $referenceId = null): bool
{
    $stmt = $conn->prepare('INSERT INTO notifications (user_id, type, reference_id, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isss', $userId, $type, $referenceId, $message);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function createRoleNotifications(mysqli $conn, string $role, string $type, string $message, ?string $referenceId = null): int
{
    $created = 0;
    foreach (notificationFetchUserIdsByRole($conn, $role) as $userId) {
        if (createNotification($conn, $userId, $type, $message, $referenceId)) {
            $created++;
        }
    }

    return $created;
}

function getHouseStatusIdByName(mysqli $conn, string $statusName): ?int
{
    $stmt = $conn->prepare('SELECT id FROM house_statuses WHERE LOWER(status_name) = LOWER(?) LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $statusName);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : null;
}

function setHouseStatusByName(mysqli $conn, int $houseId, string $statusName): bool
{
    $statusId = getHouseStatusIdByName($conn, $statusName);
    if (!$statusId) {
        return false;
    }
    $stmt = $conn->prepare('UPDATE houses SET status_id = ?, is_available = ? WHERE id = ?');
    if (!$stmt) {
        return false;
    }
    $isAvailable = strtolower($statusName) === 'available' ? 1 : 0;
    $stmt->bind_param('iii', $statusId, $isAvailable, $houseId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function setRoomStatusByName(mysqli $conn, int $roomId, string $statusName): bool
{
    $statusId = getHouseStatusIdByName($conn, $statusName);
    if (!$statusId) {
        return false;
    }
    $stmt = $conn->prepare('UPDATE rooms SET status_id = ? WHERE id = ?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $statusId, $roomId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function syncRoomAvailability(mysqli $conn, int $roomId): void
{
    if (!bookingColumnExists($conn, 'contract_status')) {
        $activeCondition = "(status = 'approved' OR (contract_signed = 1 AND status = 'completed'))";
    } else {
        $activeCondition = "(status = 'approved' OR (contract_signed = 1 AND status = 'completed' AND contract_status = 'active'))";
    }

    $stmt = $conn->prepare("SELECT COUNT(*) AS active_count FROM bookings WHERE room_id = ? AND {$activeCondition}");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $activeCount = (int) (($stmt->get_result()->fetch_assoc()['active_count'] ?? 0));
    $stmt->close();

    if ($activeCount > 0) {
        setRoomStatusByName($conn, $roomId, 'Booked');
    } else {
        setRoomStatusByName($conn, $roomId, 'Available');
    }
}

function syncHouseAvailability(mysqli $conn, int $houseId): void
{
    $houseStmt = $conn->prepare('SELECT rental_type FROM houses WHERE id = ? LIMIT 1');
    if (!$houseStmt) {
        return;
    }
    $houseStmt->bind_param('i', $houseId);
    $houseStmt->execute();
    $house = $houseStmt->get_result()->fetch_assoc();
    $houseStmt->close();

    if (($house['rental_type'] ?? 'full') === 'room') {
        $roomStmt = $conn->prepare("SELECT
                SUM(CASE WHEN LOWER(hs.status_name) = 'available' THEN 1 ELSE 0 END) AS available_rooms,
                COUNT(*) AS total_rooms
            FROM rooms r
            JOIN house_statuses hs ON hs.id = r.status_id
            WHERE r.house_id = ?");
        if (!$roomStmt) {
            return;
        }
        $roomStmt->bind_param('i', $houseId);
        $roomStmt->execute();
        $roomData = $roomStmt->get_result()->fetch_assoc() ?: [];
        $roomStmt->close();

        $availableRooms = (int) ($roomData['available_rooms'] ?? 0);
        $totalRooms = (int) ($roomData['total_rooms'] ?? 0);
        if ($totalRooms === 0) {
            setHouseStatusByName($conn, $houseId, 'Unavailable');
        } elseif ($availableRooms > 0) {
            setHouseStatusByName($conn, $houseId, 'Available');
        } else {
            setHouseStatusByName($conn, $houseId, 'Booked');
        }
        return;
    }

    $activeCondition = "status = 'approved'";
    if (bookingColumnExists($conn, 'contract_status')) {
        $activeCondition = "(status = 'approved' OR (contract_signed = 1 AND status = 'completed' AND contract_status = 'active'))";
    } else {
        $activeCondition = "(status = 'approved' OR (contract_signed = 1 AND status = 'completed'))";
    }

    $stmt = $conn->prepare("SELECT COUNT(*) AS approved_count FROM bookings WHERE house_id = ? AND {$activeCondition}");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('i', $houseId);
    $stmt->execute();
    $approvedCount = (int) (($stmt->get_result()->fetch_assoc()['approved_count'] ?? 0));
    $stmt->close();

    if ($approvedCount > 0) {
        setHouseStatusByName($conn, $houseId, 'Booked');
    } else {
        setHouseStatusByName($conn, $houseId, 'Available');
    }
}
