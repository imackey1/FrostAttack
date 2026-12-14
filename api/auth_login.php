<?php
declare(strict_types=1);
// POST /api/auth_login.php {username, password}
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
$in = post_body();
$username = validate_username($in['username'] ?? null);
if (!is_string($in['password'] ?? null) || $in['password'] === '') { fail(422, 'validation_error', 'Password is required.'); }
$user = svc_login($username, $in['password']);
session_regenerate_id(true);
$_SESSION['uid'] = $user['id'];
$_SESSION['csrf'] = bin2hex(random_bytes(16));
ok(['user' => $user, 'csrf' => $_SESSION['csrf'], 'preferences' => svc_prefs_get($user['id']), 'balances' => svc_balances($user['id'])]);
