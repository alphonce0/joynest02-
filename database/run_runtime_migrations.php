<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/rental_application_helper.php';
require_once __DIR__ . '/../includes/system_billing_helper.php';
require_once __DIR__ . '/../includes/tenant_management_helper.php';

rentalApplicationEnsureSchema($conn);
systemBillingEnsureSchema($conn);
tenantManagementEnsureSchema($conn);

echo "Runtime migrations completed successfully.\n";
