<?php

require_once __DIR__ . '/bootstrap.php';

apiMethod('POST');

$token = apiGetBearerToken();
if ($token) {
    apiDeleteToken($conn, $token);
}

apiJson([
    'success' => true,
    'message' => 'Logged out successfully.',
]);
