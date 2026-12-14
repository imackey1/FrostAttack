<?php
declare(strict_types=1);
require_once __DIR__ . '/http.php';

function current_user(): ?array
{
    $uid = $_SESSION['uid'] ?? null;
    if (!is_int($uid)) { return null; }
    return db()->row('SELECT id, username, display_name, skill_level FROM users WHERE id = ?', [$uid]);
}

function require_user(): array
{
    $u = current_user();
    if ($u === null) { throw new ApiError(401, 'auth_required', 'Please log in first.'); }
    return $u;
}

function validate_username(mixed $v): string
{
    if (!is_string($v) || !preg_match('/^[A-Za-z0-9_]{3,24}$/', $v)) {
        throw new ApiError(422, 'validation_error', 'Username must be 3-24 letters, numbers or underscores.');
    }
    return $v;
}

function validate_password(mixed $v): string
{
    if (!is_string($v) || strlen($v) < 8 || strlen($v) > 72) {
        throw new ApiError(422, 'validation_error', 'Password must be 8-72 characters.');
    }
    return $v;
}

function validate_display_name(mixed $v, string $fallback): string
{
    if ($v === null || $v === '') { return $fallback; }
    if (!is_string($v)) { throw new ApiError(422, 'validation_error', 'Display name must be text.'); }
    $v = trim($v);
    $len = function_exists('mb_strlen') ? mb_strlen($v) : strlen($v);
    if ($len < 1 || $len > 32 || preg_match('/[\x00-\x1F<>]/', $v)) {
        throw new ApiError(422, 'validation_error', 'Display name must be 1-32 characters without < > or control characters.');
    }
    return $v;
}

function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
