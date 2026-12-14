<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/** An expected, user-facing failure with an HTTP status and a stable machine code. */
class ApiError extends RuntimeException
{
    public function __construct(public int $status, public string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}

function api_send(array $payload, int $status): void
{
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/** Success envelope: {"ok":true,"data":{...}} */
function ok(array $data = [], int $status = 200): void
{
    api_send(['ok' => true, 'data' => $data], $status);
    exit;
}

/** Failure envelope: {"ok":false,"error":{"code":"...","message":"..."}} */
function fail(int $status, string $code, string $message): void
{
    throw new ApiError($status, $code, $message);
}

function api_exception_handler(Throwable $e): void
{
    if ($e instanceof ApiError) {
        api_send(['ok' => false, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
    } elseif ($e instanceof DbUnavailableException) {
        api_send(['ok' => false, 'error' => ['code' => 'db_unavailable', 'message' => 'The server database is unavailable. Nothing was saved.']], 503);
    } elseif ($e instanceof DbConstraintException) {
        api_send(['ok' => false, 'error' => ['code' => 'conflict', 'message' => 'That record already exists.']], 409);
    } else {
        error_log('API error: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        api_send(['ok' => false, 'error' => ['code' => 'server_error', 'message' => 'Unexpected server error. Nothing was saved.']], 500);
    }
}

/** Common start-up for every endpoint: JSON-only errors, method gate, session. */
function api_boot(array $methods): void
{
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
    ob_start();
    set_exception_handler('api_exception_handler');
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        throw new ApiError(405, 'method_not_allowed', 'Method not allowed. Use ' . implode(' or ', $methods) . '.');
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('frostattack');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
}

/** Parse a JSON object body and verify the CSRF token (header or "csrf" field). */
function post_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false || $raw === '' ? '{}' : $raw, true);
    if (!is_array($data) || ($data !== [] && array_keys($data) === range(0, count($data) - 1))) {
        throw new ApiError(400, 'invalid_json', 'Request body must be a JSON object.');
    }
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf'] ?? '');
    if (!is_string($sent) || !hash_equals((string)($_SESSION['csrf'] ?? ''), $sent)) {
        throw new ApiError(403, 'csrf_invalid', 'Session check failed. Reload the page and try again.');
    }
    return $data;
}

/** Strict integer from a JSON value or query string; no silent coercion. */
function req_int(array $src, string $key, int $min, int $max, ?int $default = null): int
{
    if (!array_key_exists($key, $src) || $src[$key] === '' || $src[$key] === null) {
        if ($default !== null) { return $default; }
        throw new ApiError(422, 'validation_error', "Field '$key' is required.");
    }
    $v = $src[$key];
    if (is_string($v) && preg_match('/^-?\d+$/', $v)) { $v = (int)$v; }
    if (!is_int($v) || $v < $min || $v > $max) {
        throw new ApiError(422, 'validation_error', "Field '$key' must be an integer from $min to $max.");
    }
    return $v;
}

function req_enum(array $src, string $key, array $allowed, ?string $default = null): string
{
    $v = $src[$key] ?? null;
    if ($v === null || $v === '') {
        if ($default !== null) { return $default; }
        throw new ApiError(422, 'validation_error', "Field '$key' is required.");
    }
    if (!is_string($v) || !in_array($v, $allowed, true)) {
        throw new ApiError(422, 'validation_error', "Field '$key' must be one of: " . implode(', ', $allowed) . '.');
    }
    return $v;
}

function now_ms(): int { return (int)round(microtime(true) * 1000); }
