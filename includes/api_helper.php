<?php

function apiEnsureSchema(mysqli $conn): void
{
    static $bootstrapped = false;

    if ($bootstrapped) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash VARCHAR(255) NOT NULL UNIQUE,
            device_name VARCHAR(150) DEFAULT NULL,
            last_used_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME DEFAULT NULL,
            INDEX idx_api_tokens_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $bootstrapped = true;
}

function apiJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apiReadJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function apiError(string $message, int $statusCode = 400, array $extra = []): void
{
    apiJson(array_merge([
        'success' => false,
        'message' => $message,
    ], $extra), $statusCode);
}

function apiMethod(string $method): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== strtoupper($method)) {
        apiError('Method not allowed.', 405);
    }
}

function apiGetBearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if ($header === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if ($header && preg_match('/Bearer\s+(.+)$/i', $header, $matches)) {
        return trim($matches[1]);
    }

    return null;
}

function apiCreateToken(mysqli $conn, int $userId, ?string $deviceName = null, ?string $expiresAt = null): string
{
    apiEnsureSchema($conn);

    $plainToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $plainToken);

    $stmt = $conn->prepare('INSERT INTO api_tokens (user_id, token_hash, device_name, last_used_at, expires_at) VALUES (?, ?, ?, NOW(), ?)');
    if (!$stmt) {
        throw new RuntimeException('Unable to create API token.');
    }
    $stmt->bind_param('isss', $userId, $tokenHash, $deviceName, $expiresAt);
    $stmt->execute();
    $stmt->close();

    return $plainToken;
}

function apiDeleteToken(mysqli $conn, string $plainToken): void
{
    apiEnsureSchema($conn);

    $tokenHash = hash('sha256', $plainToken);
    $stmt = $conn->prepare('DELETE FROM api_tokens WHERE token_hash = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $stmt->close();
}

function apiSanitizeUser(array $user): array
{
    unset($user['password']);
    return $user;
}

function apiRequireAuth(mysqli $conn): array
{
    apiEnsureSchema($conn);

    $plainToken = apiGetBearerToken();
    if (!$plainToken) {
        apiError('Authentication token is required.', 401);
    }

    $tokenHash = hash('sha256', $plainToken);
    $stmt = $conn->prepare("
        SELECT u.*, t.id AS api_token_id
        FROM api_tokens t
        JOIN users u ON u.id = t.user_id
        WHERE t.token_hash = ?
          AND (t.expires_at IS NULL OR t.expires_at > NOW())
        LIMIT 1
    ");
    if (!$stmt) {
        apiError('Unable to validate token.', 500);
    }
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        apiError('Invalid or expired token.', 401);
    }

    $touch = $conn->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?');
    if ($touch) {
        $touch->bind_param('i', $user['api_token_id']);
        $touch->execute();
        $touch->close();
    }

    return apiSanitizeUser($user);
}

function apiHouseCardQuery(): string
{
    return "
        SELECT
            h.id,
            h.title,
            h.location,
            h.owner_id,
            h.rental_type,
            hs.status_name,
            COALESCE(hd.price, 0) AS price,
            COALESCE(hd.description, '') AS description,
            hd.duration_type,
            (
                SELECT COUNT(*)
                FROM rooms r
                JOIN house_statuses rhs ON rhs.id = r.status_id
                WHERE r.house_id = h.id
            ) AS room_count,
            (
                SELECT COUNT(*)
                FROM rooms r
                JOIN house_statuses rhs ON rhs.id = r.status_id
                WHERE r.house_id = h.id AND LOWER(rhs.status_name) = 'available'
            ) AS available_room_count,
            (
                SELECT image_url
                FROM house_images hi
                WHERE hi.house_id = h.id
                LIMIT 1
            ) AS image_url
        FROM houses h
        JOIN house_statuses hs ON hs.id = h.status_id
        LEFT JOIN house_details hd ON hd.house_id = h.id
    ";
}
