<?php
require_once __DIR__ . '/app_bootstrap.php';

require_once __DIR__ . '/notification_helper.php';

function tenantManagementColumnExists(mysqli $conn, string $table, string $column): bool
{
    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function tenantManagementEnsureSchema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    if (!joynestCanAutoMigrate()) {
        $done = true;
        return;
    }

    if (!tenantManagementColumnExists($conn, 'users', 'tenant_management_enabled')) {
        if (tenantManagementColumnExists($conn, 'users', 'subscription_status')) {
            $conn->query("ALTER TABLE users ADD COLUMN tenant_management_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER subscription_status");
        } else {
            $conn->query("ALTER TABLE users ADD COLUMN tenant_management_enabled TINYINT(1) NOT NULL DEFAULT 0");
        }
    }

    if (!tenantManagementColumnExists($conn, 'bookings', 'contract_status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN contract_status ENUM('not_signed','active','terminated','ended') NOT NULL DEFAULT 'not_signed' AFTER contract_signed");
    }

    if (!tenantManagementColumnExists($conn, 'bookings', 'contract_termination_reason')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN contract_termination_reason TEXT NULL AFTER contract_status");
    }

    if (!tenantManagementColumnExists($conn, 'bookings', 'contract_terminated_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN contract_terminated_at DATETIME NULL AFTER contract_termination_reason");
    }

    if (!tenantManagementColumnExists($conn, 'bookings', 'contract_reminder_sent_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN contract_reminder_sent_at DATETIME NULL AFTER contract_terminated_at");
    }

    if (!tenantManagementColumnExists($conn, 'bookings', 'tenant_notes')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN tenant_notes TEXT NULL AFTER contract_reminder_sent_at");
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS tenant_service_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            booking_id INT UNSIGNED NOT NULL,
            landlord_id INT UNSIGNED NOT NULL,
            tenant_id INT UNSIGNED NOT NULL,
            request_type ENUM('service','problem','other') NOT NULL DEFAULT 'service',
            subject VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
            landlord_response TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant_service_requests_booking_id (booking_id),
            KEY idx_tenant_service_requests_landlord_id (landlord_id),
            KEY idx_tenant_service_requests_tenant_id (tenant_id),
            KEY idx_tenant_service_requests_status (status),
            CONSTRAINT fk_tenant_service_requests_booking
                FOREIGN KEY (booking_id) REFERENCES bookings (id)
                ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_tenant_service_requests_landlord
                FOREIGN KEY (landlord_id) REFERENCES users (id)
                ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_tenant_service_requests_tenant
                FOREIGN KEY (tenant_id) REFERENCES users (id)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    tenantManagementNormalizeContracts($conn);
    $done = true;
}

function tenantManagementNormalizeContracts(mysqli $conn): void
{
    static $normalized = false;
    if ($normalized) {
        return;
    }

    if (tenantManagementColumnExists($conn, 'bookings', 'contract_status')) {
        $conn->query("
            UPDATE bookings
            SET contract_status = 'active'
            WHERE contract_signed = 1
              AND COALESCE(contract_file, '') <> ''
              AND contract_status = 'not_signed'
              AND contract_terminated_at IS NULL
        ");

        $conn->query("
            UPDATE bookings
            SET contract_status = 'terminated'
            WHERE contract_signed = 1
              AND contract_terminated_at IS NOT NULL
              AND contract_status <> 'terminated'
        ");
    }

    $normalized = true;
}

function isTenantManagementEnabled(mysqli $conn, int $landlordId): bool
{
    tenantManagementEnsureSchema($conn);
    $stmt = $conn->prepare('SELECT tenant_management_enabled FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $landlordId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return !empty($row['tenant_management_enabled']);
}

function setTenantManagementEnabled(mysqli $conn, int $landlordId, bool $enabled): bool
{
    tenantManagementEnsureSchema($conn);
    $value = $enabled ? 1 : 0;
    $stmt = $conn->prepare('UPDATE users SET tenant_management_enabled = ? WHERE id = ?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $value, $landlordId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function activeContractTargetLabel(array $booking): string
{
    $roomName = trim((string) ($booking['room_name'] ?? ''));
    if ($roomName !== '') {
        return $roomName . ' - ' . (string) ($booking['house_title'] ?? 'House');
    }
    return (string) ($booking['house_title'] ?? 'House');
}

function sendContractEndingAlerts(mysqli $conn, ?int $landlordId = null, ?int $tenantId = null): void
{
    tenantManagementEnsureSchema($conn);

    $sql = "
        SELECT b.id, b.end_date, b.contract_reminder_sent_at, b.tenant_id, h.owner_id,
               h.title AS house_title, r.room_name
        FROM bookings b
        JOIN houses h ON h.id = b.house_id
        LEFT JOIN rooms r ON r.id = b.room_id
        WHERE b.contract_signed = 1
          AND b.contract_status = 'active'
          AND b.end_date IS NOT NULL
          AND DATEDIFF(b.end_date, CURDATE()) BETWEEN 0 AND 7
          AND b.contract_reminder_sent_at IS NULL
    ";

    $types = '';
    $params = [];
    if ($landlordId !== null) {
        $sql .= ' AND h.owner_id = ?';
        $types .= 'i';
        $params[] = $landlordId;
    }
    if ($tenantId !== null) {
        $sql .= ' AND b.tenant_id = ?';
        $types .= 'i';
        $params[] = $tenantId;
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return;
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $row) {
        $target = activeContractTargetLabel($row);
        $daysLeft = max(0, (int) ((strtotime((string) $row['end_date']) - strtotime(date('Y-m-d'))) / 86400));
        $tenantMessage = "Your contract for '{$target}' is ending in {$daysLeft} day(s) on {$row['end_date']}.";
        $landlordMessage = "The tenant contract for '{$target}' is ending in {$daysLeft} day(s) on {$row['end_date']}.";
        createNotification($conn, (int) $row['tenant_id'], 'contract_reminder', $tenantMessage, (string) $row['id']);
        createNotification($conn, (int) $row['owner_id'], 'contract_reminder', $landlordMessage, (string) $row['id']);

        $update = $conn->prepare('UPDATE bookings SET contract_reminder_sent_at = NOW() WHERE id = ?');
        if ($update) {
            $bookingId = (int) $row['id'];
            $update->bind_param('i', $bookingId);
            $update->execute();
            $update->close();
        }
    }
}
