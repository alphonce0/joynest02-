<?php
require_once __DIR__ . '/app_bootstrap.php';

function rentalApplicationColumnExists(mysqli $conn, string $table, string $column): bool
{
    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function rentalApplicationEnsureStatusEnum(mysqli $conn): void
{
    $statusResult = $conn->query("SHOW COLUMNS FROM bookings LIKE 'status'");
    $row = $statusResult instanceof mysqli_result ? $statusResult->fetch_assoc() : null;
    $type = strtolower((string) ($row['Type'] ?? ''));

    if ($type !== '' && strpos($type, "'rejected'") === false) {
        $conn->query("ALTER TABLE bookings MODIFY COLUMN status ENUM('pending', 'approved', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
    }
}

function rentalApplicationEnsureSchema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    if (!joynestCanAutoMigrate()) {
        $done = true;
        return;
    }

    rentalApplicationEnsureStatusEnum($conn);

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'occupation')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN occupation VARCHAR(120) NULL AFTER phone");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'identity_number')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN identity_number VARCHAR(120) NULL AFTER occupation");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'document_type')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN document_type VARCHAR(40) NULL AFTER identity_number");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'emergency_contact_name')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN emergency_contact_name VARCHAR(120) NULL AFTER document_type");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'emergency_contact_phone')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN emergency_contact_phone VARCHAR(30) NULL AFTER emergency_contact_name");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'payment_account_name')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN payment_account_name VARCHAR(120) NULL AFTER emergency_contact_phone");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'mpesa_number')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN mpesa_number VARCHAR(30) NULL AFTER payment_account_name");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'tigo_pesa_number')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN tigo_pesa_number VARCHAR(30) NULL AFTER mpesa_number");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'airtel_money_number')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN airtel_money_number VARCHAR(30) NULL AFTER tigo_pesa_number");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'bank_name')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN bank_name VARCHAR(120) NULL AFTER airtel_money_number");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'bank_account_name')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN bank_account_name VARCHAR(120) NULL AFTER bank_name");
    }

    if (!rentalApplicationColumnExists($conn, 'user_profiles', 'bank_account_number')) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN bank_account_number VARCHAR(80) NULL AFTER bank_account_name");
    }

    if (!rentalApplicationColumnExists($conn, 'bookings', 'application_code')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN application_code VARCHAR(40) NULL AFTER room_id");
    }

    if (!rentalApplicationColumnExists($conn, 'bookings', 'application_message')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN application_message TEXT NULL AFTER application_code");
    }

    if (!rentalApplicationColumnExists($conn, 'bookings', 'landlord_response_note')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN landlord_response_note TEXT NULL AFTER application_message");
    }

    if (!rentalApplicationColumnExists($conn, 'bookings', 'reviewed_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN reviewed_at DATETIME NULL AFTER landlord_response_note");
    }

    if (!rentalApplicationColumnExists($conn, 'bookings', 'approved_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN approved_at DATETIME NULL AFTER reviewed_at");
    }

    if (!rentalApplicationColumnExists($conn, 'bookings', 'rejected_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN rejected_at DATETIME NULL AFTER approved_at");
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS rent_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            booking_id INT UNSIGNED NOT NULL,
            tenant_id INT UNSIGNED NOT NULL,
            landlord_id INT UNSIGNED NOT NULL,
            amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            balance_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_method ENUM('cash', 'bank_transfer', 'mpesa', 'tigo_pesa', 'airtel_money', 'other') NOT NULL DEFAULT 'cash',
            payment_status ENUM('paid', 'partial', 'unpaid', 'overdue') NOT NULL DEFAULT 'unpaid',
            due_date DATE DEFAULT NULL,
            paid_on DATE DEFAULT NULL,
            transaction_reference VARCHAR(120) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            gateway_name VARCHAR(80) DEFAULT NULL,
            gateway_mode ENUM('manual','sandbox','live') NOT NULL DEFAULT 'manual',
            gateway_status ENUM('manual','initiated','pending','success','failed','cancelled') NOT NULL DEFAULT 'manual',
            payer_phone VARCHAR(30) DEFAULT NULL,
            provider_reference VARCHAR(120) DEFAULT NULL,
            checkout_request_id VARCHAR(120) DEFAULT NULL,
            raw_response LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_rent_payments_booking_id (booking_id),
            KEY idx_rent_payments_tenant_id (tenant_id),
            KEY idx_rent_payments_landlord_id (landlord_id),
            KEY idx_rent_payments_status (payment_status),
            CONSTRAINT fk_rent_payments_booking
                FOREIGN KEY (booking_id) REFERENCES bookings (id)
                ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_rent_payments_tenant
                FOREIGN KEY (tenant_id) REFERENCES users (id)
                ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_rent_payments_landlord
                FOREIGN KEY (landlord_id) REFERENCES users (id)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'gateway_name')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN gateway_name VARCHAR(80) NULL AFTER notes");
    }

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'gateway_mode')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN gateway_mode ENUM('manual','sandbox','live') NOT NULL DEFAULT 'manual' AFTER gateway_name");
    }

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'gateway_status')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN gateway_status ENUM('manual','initiated','pending','success','failed','cancelled') NOT NULL DEFAULT 'manual' AFTER gateway_mode");
    }

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'payer_phone')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN payer_phone VARCHAR(30) NULL AFTER gateway_status");
    }

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'provider_reference')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN provider_reference VARCHAR(120) NULL AFTER payer_phone");
    }

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'checkout_request_id')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN checkout_request_id VARCHAR(120) NULL AFTER provider_reference");
    }

    if (!rentalApplicationColumnExists($conn, 'rent_payments', 'raw_response')) {
        $conn->query("ALTER TABLE rent_payments ADD COLUMN raw_response LONGTEXT NULL AFTER checkout_request_id");
    }

    if (rentalApplicationColumnExists($conn, 'tenant_service_requests', 'status')) {
        $statusResult = $conn->query("SHOW COLUMNS FROM tenant_service_requests LIKE 'status'");
        $statusRow = $statusResult instanceof mysqli_result ? $statusResult->fetch_assoc() : null;
        $statusType = strtolower((string) ($statusRow['Type'] ?? ''));
        if ($statusType !== '' && strpos($statusType, "'under_review'") === false) {
            $conn->query("ALTER TABLE tenant_service_requests MODIFY COLUMN status ENUM('submitted','under_review','in_progress','resolved','closed','rejected') NOT NULL DEFAULT 'submitted'");
        }
    }

    if (!rentalApplicationColumnExists($conn, 'tenant_service_requests', 'priority')) {
        $conn->query("ALTER TABLE tenant_service_requests ADD COLUMN priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal' AFTER request_type");
    }

    if (!rentalApplicationColumnExists($conn, 'tenant_service_requests', 'attachment_path')) {
        $conn->query("ALTER TABLE tenant_service_requests ADD COLUMN attachment_path VARCHAR(255) NULL AFTER message");
    }

    if (!rentalApplicationColumnExists($conn, 'tenant_service_requests', 'resolved_at')) {
        $conn->query("ALTER TABLE tenant_service_requests ADD COLUMN resolved_at DATETIME NULL AFTER updated_at");
    }

    $conn->query("
        UPDATE bookings
        SET application_code = CONCAT('APP-', LPAD(id, 6, '0'))
        WHERE application_code IS NULL OR application_code = ''
    ");

    $done = true;
}

function rentalApplicationStatusLabel(string $status): string
{
    $normalized = strtolower(trim($status));
    $map = [
        'pending' => 'Pending Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Withdrawn',
        'completed' => 'Lease Active',
    ];

    return $map[$normalized] ?? ucfirst($normalized);
}

function maintenanceStatusLabel(string $status): string
{
    $normalized = strtolower(trim($status));
    $map = [
        'submitted' => 'Submitted',
        'under_review' => 'Under Review',
        'in_progress' => 'In Progress',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
        'rejected' => 'Rejected',
    ];

    return $map[$normalized] ?? ucfirst(str_replace('_', ' ', $normalized));
}

function paymentStatusLabel(string $status): string
{
    $normalized = strtolower(trim($status));
    $map = [
        'paid' => 'Paid',
        'partial' => 'Partially Paid',
        'unpaid' => 'Unpaid',
        'overdue' => 'Overdue',
    ];

    return $map[$normalized] ?? ucfirst($normalized);
}
