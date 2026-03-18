<?php
require_once __DIR__ . '/app_bootstrap.php';

function systemBillingColumnExists(mysqli $conn, string $table, string $column): bool
{
    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function systemBillingEnsureSchema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    if (!joynestCanAutoMigrate()) {
        $done = true;
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS system_billing_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            item_code VARCHAR(60) NOT NULL,
            item_name VARCHAR(120) NOT NULL,
            billing_type ENUM('subscription','premium_listing','featured_listing','verification','sms_bundle','other') NOT NULL DEFAULT 'subscription',
            description TEXT DEFAULT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            billing_cycle ENUM('one_time','monthly','yearly') NOT NULL DEFAULT 'one_time',
            target_role ENUM('all','tenant','landlord','admin') NOT NULL DEFAULT 'all',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_system_billing_items_code (item_code),
            KEY idx_system_billing_items_type (billing_type),
            KEY idx_system_billing_items_role (target_role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS system_billing_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            recorded_by_user_id INT UNSIGNED DEFAULT NULL,
            billing_item_id INT UNSIGNED DEFAULT NULL,
            target_house_id INT UNSIGNED DEFAULT NULL,
            item_code VARCHAR(60) DEFAULT NULL,
            item_name VARCHAR(120) NOT NULL,
            billing_type ENUM('subscription','premium_listing','featured_listing','verification','sms_bundle','other') NOT NULL DEFAULT 'subscription',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_method ENUM('cash', 'bank_transfer', 'mpesa', 'tigo_pesa', 'airtel_money', 'other') NOT NULL DEFAULT 'cash',
            payment_status ENUM('paid', 'partial', 'unpaid', 'overdue') NOT NULL DEFAULT 'unpaid',
            starts_on DATE DEFAULT NULL,
            ends_on DATE DEFAULT NULL,
            activation_status ENUM('pending','active','inactive','failed') NOT NULL DEFAULT 'pending',
            activated_at DATETIME DEFAULT NULL,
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
            KEY idx_system_billing_payments_user_id (user_id),
            KEY idx_system_billing_payments_recorded_by (recorded_by_user_id),
            KEY idx_system_billing_payments_item_id (billing_item_id),
            KEY idx_system_billing_payments_target_house_id (target_house_id),
            KEY idx_system_billing_payments_type (billing_type),
            CONSTRAINT fk_system_billing_payments_user
                FOREIGN KEY (user_id) REFERENCES users (id)
                ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_system_billing_payments_recorded_by
                FOREIGN KEY (recorded_by_user_id) REFERENCES users (id)
                ON DELETE SET NULL ON UPDATE CASCADE,
            CONSTRAINT fk_system_billing_payments_item
                FOREIGN KEY (billing_item_id) REFERENCES system_billing_items (id)
                ON DELETE SET NULL ON UPDATE CASCADE,
            CONSTRAINT fk_system_billing_payments_target_house
                FOREIGN KEY (target_house_id) REFERENCES houses (id)
                ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (!systemBillingColumnExists($conn, 'system_billing_payments', 'target_house_id')) {
        $conn->query("ALTER TABLE system_billing_payments ADD COLUMN target_house_id INT UNSIGNED NULL AFTER billing_item_id");
    }

    if (!systemBillingColumnExists($conn, 'system_billing_payments', 'activation_status')) {
        $conn->query("ALTER TABLE system_billing_payments ADD COLUMN activation_status ENUM('pending','active','inactive','failed') NOT NULL DEFAULT 'pending' AFTER ends_on");
    }

    if (!systemBillingColumnExists($conn, 'system_billing_payments', 'activated_at')) {
        $conn->query("ALTER TABLE system_billing_payments ADD COLUMN activated_at DATETIME NULL AFTER activation_status");
    }

    if (!systemBillingColumnExists($conn, 'users', 'subscription_plan_name')) {
        if (!systemBillingColumnExists($conn, 'users', 'subscription_status')) {
            $conn->query("ALTER TABLE users ADD COLUMN subscription_status VARCHAR(40) NULL AFTER user_type");
        }
        $conn->query("ALTER TABLE users ADD COLUMN subscription_plan_name VARCHAR(120) NULL AFTER subscription_status");
    }

    if (!systemBillingColumnExists($conn, 'users', 'trial_started_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN trial_started_at DATETIME NULL AFTER national_id");
    }

    if (!systemBillingColumnExists($conn, 'users', 'trial_ends_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN trial_ends_at DATETIME NULL AFTER trial_started_at");
    }

    if (!systemBillingColumnExists($conn, 'users', 'subscription_status')) {
        $conn->query("ALTER TABLE users ADD COLUMN subscription_status VARCHAR(40) NULL AFTER trial_ends_at");
    }

    if (!systemBillingColumnExists($conn, 'users', 'subscription_activated_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN subscription_activated_at DATETIME NULL AFTER subscription_plan_name");
    }

    if (!systemBillingColumnExists($conn, 'users', 'subscription_ends_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN subscription_ends_at DATETIME NULL AFTER subscription_activated_at");
    }

    if (!systemBillingColumnExists($conn, 'users', 'verification_badge_status')) {
        $conn->query("ALTER TABLE users ADD COLUMN verification_badge_status ENUM('not_verified','verified') NOT NULL DEFAULT 'not_verified' AFTER subscription_ends_at");
    }

    if (!systemBillingColumnExists($conn, 'users', 'verification_paid_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN verification_paid_at DATETIME NULL AFTER verification_badge_status");
    }

    if (!systemBillingColumnExists($conn, 'users', 'sms_credit_balance')) {
        $conn->query("ALTER TABLE users ADD COLUMN sms_credit_balance INT NOT NULL DEFAULT 0 AFTER verification_paid_at");
    }

    if (!systemBillingColumnExists($conn, 'houses', 'featured_until')) {
        $conn->query("ALTER TABLE houses ADD COLUMN featured_until DATETIME NULL AFTER updated_at");
    }

    if (!systemBillingColumnExists($conn, 'houses', 'premium_until')) {
        $conn->query("ALTER TABLE houses ADD COLUMN premium_until DATETIME NULL AFTER featured_until");
    }

    $items = [
        ['PLAN-STANDARD', 'Standard Subscription', 'subscription', 'Core subscription for continued access after trial.', 25000, 'monthly', 'landlord'],
        ['PLAN-PRO', 'Pro Landlord Plan', 'subscription', 'Expanded tools for growing landlords and property operators.', 60000, 'monthly', 'landlord'],
        ['FEATURED-LISTING', 'Featured Listing', 'featured_listing', 'Push one listing higher across discovery surfaces.', 10000, 'one_time', 'landlord'],
        ['PREMIUM-VERIFY', 'Account Verification', 'verification', 'Manual verification and trust badge package.', 15000, 'one_time', 'all'],
        ['SMS-BUNDLE', 'SMS Notification Bundle', 'sms_bundle', 'Extra notification credits for tenant and landlord alerts.', 8000, 'one_time', 'landlord'],
    ];

    $insert = $conn->prepare("
        INSERT INTO system_billing_items (item_code, item_name, billing_type, description, amount, billing_cycle, target_role)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            item_name = VALUES(item_name),
            billing_type = VALUES(billing_type),
            description = VALUES(description),
            amount = VALUES(amount),
            billing_cycle = VALUES(billing_cycle),
            target_role = VALUES(target_role),
            is_active = 1
    ");

    if ($insert) {
        foreach ($items as $item) {
            [$code, $name, $type, $description, $amount, $cycle, $role] = $item;
            $insert->bind_param('ssssdss', $code, $name, $type, $description, $amount, $cycle, $role);
            $insert->execute();
        }
        $insert->close();
    }

    $done = true;
}

function systemBillingTypeLabel(string $type): string
{
    $map = [
        'subscription' => 'Subscription',
        'premium_listing' => 'Premium Listing',
        'featured_listing' => 'Featured Listing',
        'verification' => 'Verification',
        'sms_bundle' => 'SMS Bundle',
        'other' => 'Other Service',
    ];
    $normalized = strtolower(trim($type));
    return $map[$normalized] ?? ucfirst(str_replace('_', ' ', $normalized));
}

function systemBillingCycleLabel(string $cycle): string
{
    $map = [
        'one_time' => 'One Time',
        'monthly' => 'Monthly',
        'yearly' => 'Yearly',
    ];
    $normalized = strtolower(trim($cycle));
    return $map[$normalized] ?? ucfirst(str_replace('_', ' ', $normalized));
}

function systemBillingFeatureTargetNeeded(string $type): bool
{
    return in_array(strtolower(trim($type)), ['premium_listing', 'featured_listing'], true);
}

function systemBillingActivationLabel(string $status): string
{
    $normalized = strtolower(trim($status));
    $map = [
        'pending' => 'Pending Activation',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'failed' => 'Activation Failed',
    ];

    return $map[$normalized] ?? ucfirst(str_replace('_', ' ', $normalized));
}

function systemBillingApplyActivation(mysqli $conn, int $paymentId): array
{
    $stmt = $conn->prepare("
        SELECT sbp.*, u.user_type
        FROM system_billing_payments sbp
        JOIN users u ON u.id = sbp.user_id
        WHERE sbp.id = ?
        LIMIT 1
    ");
    $stmt->bind_param('i', $paymentId);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) {
        return ['ok' => false, 'message' => 'Billing payment not found.'];
    }

    if (($payment['payment_status'] ?? '') !== 'paid') {
        $update = $conn->prepare("UPDATE system_billing_payments SET activation_status = 'pending', activated_at = NULL WHERE id = ?");
        $update->bind_param('i', $paymentId);
        $update->execute();
        $update->close();
        return ['ok' => true, 'message' => 'Activation left pending until payment is fully paid.', 'activation_status' => 'pending'];
    }

    $type = strtolower((string) $payment['billing_type']);
    $itemName = (string) $payment['item_name'];
    $startsOn = !empty($payment['starts_on']) ? strtotime((string) $payment['starts_on']) : time();
    $endsOn = !empty($payment['ends_on']) ? strtotime((string) $payment['ends_on'] . ' 23:59:59') : null;

    if ($endsOn === null) {
        if ($type === 'subscription') {
            $endsOn = strtotime('+30 days', $startsOn);
        } elseif ($type === 'featured_listing') {
            $endsOn = strtotime('+30 days', $startsOn);
        } elseif ($type === 'premium_listing') {
            $endsOn = strtotime('+60 days', $startsOn);
        } else {
            $endsOn = strtotime('+365 days', $startsOn);
        }
    }

    $startDateTime = date('Y-m-d H:i:s', $startsOn);
    $endDateTime = date('Y-m-d H:i:s', $endsOn);
    $message = 'Feature activated.';

    if ($type === 'subscription') {
        $status = 'active';
        $plan = $itemName;
        $update = $conn->prepare("
            UPDATE users
            SET subscription_status = ?, subscription_plan_name = ?, subscription_activated_at = ?, subscription_ends_at = ?
            WHERE id = ?
        ");
        $update->bind_param('ssssi', $status, $plan, $startDateTime, $endDateTime, $payment['user_id']);
        $update->execute();
        $update->close();
        $message = 'Subscription activated successfully.';
    } elseif ($type === 'verification') {
        $verified = 'verified';
        $update = $conn->prepare("UPDATE users SET verification_badge_status = ?, verification_paid_at = ? WHERE id = ?");
        $update->bind_param('ssi', $verified, $startDateTime, $payment['user_id']);
        $update->execute();
        $update->close();
        $message = 'Verification badge activated successfully.';
    } elseif ($type === 'sms_bundle') {
        $credits = max(1, (int) floor(((float) $payment['amount']) / 100));
        $update = $conn->prepare("UPDATE users SET sms_credit_balance = sms_credit_balance + ? WHERE id = ?");
        $update->bind_param('ii', $credits, $payment['user_id']);
        $update->execute();
        $update->close();
        $message = 'SMS bundle credits added successfully.';
    } elseif (in_array($type, ['featured_listing', 'premium_listing'], true)) {
        $targetHouseId = (int) ($payment['target_house_id'] ?? 0);
        if ($targetHouseId <= 0) {
            $fail = $conn->prepare("UPDATE system_billing_payments SET activation_status = 'failed' WHERE id = ?");
            $fail->bind_param('i', $paymentId);
            $fail->execute();
            $fail->close();
            return ['ok' => false, 'message' => 'Listing activation requires a target house.', 'activation_status' => 'failed'];
        }

        $column = $type === 'featured_listing' ? 'featured_until' : 'premium_until';
        $conn->query("UPDATE houses SET {$column} = '" . $conn->real_escape_string($endDateTime) . "' WHERE id = " . (int) $targetHouseId . " LIMIT 1");
        $message = $type === 'featured_listing'
            ? 'Featured listing activated successfully.'
            : 'Premium listing activated successfully.';
    }

    $activatedAt = date('Y-m-d H:i:s');
    $updatePayment = $conn->prepare("UPDATE system_billing_payments SET activation_status = 'active', activated_at = ? WHERE id = ?");
    $updatePayment->bind_param('si', $activatedAt, $paymentId);
    $updatePayment->execute();
    $updatePayment->close();

    return ['ok' => true, 'message' => $message, 'activation_status' => 'active'];
}
