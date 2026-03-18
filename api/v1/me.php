<?php

require_once __DIR__ . '/bootstrap.php';

apiMethod('GET');

$user = apiRequireAuth($conn);

apiJson([
    'success' => true,
    'user' => $user,
]);
