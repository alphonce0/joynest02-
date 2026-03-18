<?php

if (defined('JOYNEST_BOOTSTRAPPED')) {
    return;
}

define('JOYNEST_BOOTSTRAPPED', true);

function joynestEnv(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return (string) $value;
}

function joynestIsProduction(): bool
{
    $env = strtolower(trim((string) joynestEnv('JOYNEST_APP_ENV', 'development')));
    return in_array($env, ['prod', 'production', 'live'], true);
}

function joynestFlag(string $key, bool $default = false): bool
{
    $value = strtolower(trim((string) joynestEnv($key, $default ? '1' : '0')));
    return in_array($value, ['1', 'true', 'yes', 'on'], true);
}

function joynestConfigurePhp(): void
{
    static $configured = false;
    if ($configured) {
        return;
    }

    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('display_errors', joynestIsProduction() ? '0' : '1');

    if (
        !headers_sent()
        && !in_array(PHP_SAPI, ['cli', 'phpdbg'], true)
        && extension_loaded('zlib')
        && !ini_get('zlib.output_compression')
        && (strpos((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false)
        && !ob_get_level()
    ) {
        ob_start('ob_gzhandler');
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        $configuredSessionPath = joynestEnv('JOYNEST_SESSION_SAVE_PATH', __DIR__ . '/../tmp/sessions');
        if (!is_dir($configuredSessionPath)) {
            @mkdir($configuredSessionPath, 0755, true);
        }
        if (is_dir($configuredSessionPath) && is_writable($configuredSessionPath)) {
            ini_set('session.save_path', $configuredSessionPath);
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', joynestIsProduction() ? 'Strict' : 'Lax');
    }

    $configured = true;
}

function joynestStartSession(): void
{
    joynestConfigurePhp();

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || joynestFlag('JOYNEST_FORCE_SECURE_COOKIE', false)
    );

    session_name(joynestEnv('JOYNEST_SESSION_NAME', 'JOYNESTSESSID'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => joynestEnv('JOYNEST_SESSION_DOMAIN', ''),
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => joynestIsProduction() ? 'Strict' : 'Lax',
    ]);

    session_start();

    $now = time();
    $rotationWindow = (int) joynestEnv('JOYNEST_SESSION_ROTATE_SECONDS', '900');
    if (empty($_SESSION['_joynest_session_started_at'])) {
        session_regenerate_id(true);
        $_SESSION['_joynest_session_started_at'] = $now;
    } elseif (($now - (int) $_SESSION['_joynest_session_started_at']) >= $rotationWindow) {
        session_regenerate_id(true);
        $_SESSION['_joynest_session_started_at'] = $now;
    }
}

function joynestCsrfToken(): string
{
    joynestStartSession();

    if (empty($_SESSION['_joynest_csrf'])) {
        $_SESSION['_joynest_csrf'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['_joynest_csrf'];
}

function joynestVerifyCsrf(?string $token): bool
{
    joynestStartSession();
    $sessionToken = (string) ($_SESSION['_joynest_csrf'] ?? '');
    return $sessionToken !== '' && $token !== null && hash_equals($sessionToken, $token);
}

function joynestRequestCsrfToken(): ?string
{
    return $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
}

function joynestRequireCsrfOrAbort(?string $redirect = null, bool $json = false): void
{
    if (joynestVerifyCsrf(joynestRequestCsrfToken())) {
        return;
    }

    if ($json) {
        http_response_code(419);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh and try again.']);
        exit;
    }

    if ($redirect !== null) {
        header('Location: ' . $redirect);
        exit;
    }

    http_response_code(419);
    exit('Security token expired. Please refresh the page and try again.');
}

function joynestCanAutoMigrate(): bool
{
    return joynestFlag('JOYNEST_AUTO_MIGRATE', !joynestIsProduction());
}

function joynestEnsureDirectory(string $directory): void
{
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to prepare directory: ' . $directory);
    }
}

function joynestSanitizeFilename(string $filename): string
{
    $filename = basename($filename);
    $filename = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename);
    return trim((string) $filename, '._');
}

function joynestStoreUploadedFile(array $file, string $targetDirectory, array $options = []): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload did not complete successfully.');
    }

    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Invalid uploaded file.');
    }

    $maxSize = (int) ($options['max_size'] ?? (5 * 1024 * 1024));
    if ((int) ($file['size'] ?? 0) <= 0 || (int) ($file['size'] ?? 0) > $maxSize) {
        throw new RuntimeException('The uploaded file exceeds the allowed size.');
    }

    $originalName = joynestSanitizeFilename((string) ($file['name'] ?? 'upload.bin'));
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = array_map('strtolower', $options['allowed_extensions'] ?? []);
    if ($allowedExtensions && !in_array($extension, $allowedExtensions, true)) {
        throw new RuntimeException('This file type is not allowed.');
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        }
    }

    $allowedMimes = $options['allowed_mimes'] ?? [];
    if ($allowedMimes && $mime !== '' && !in_array($mime, $allowedMimes, true)) {
        throw new RuntimeException('Uploaded file content does not match the allowed type.');
    }

    joynestEnsureDirectory($targetDirectory);

    $prefix = trim((string) ($options['prefix'] ?? 'file'));
    $generatedName = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6));
    if ($extension !== '') {
        $generatedName .= '.' . $extension;
    }

    $destination = rtrim($targetDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $generatedName;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Failed to move the uploaded file.');
    }

    return $generatedName;
}

joynestConfigurePhp();
joynestStartSession();
