<?php

require_once __DIR__ . '/../../includes/app_bootstrap.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/account_features.php';
require_once __DIR__ . '/../../includes/api_helper.php';
require_once __DIR__ . '/../../includes/notification_helper.php';
require_once __DIR__ . '/../../includes/tenant_management_helper.php';
require_once __DIR__ . '/../../sms_sender.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

apiEnsureSchema($conn);
tenantManagementEnsureSchema($conn);
