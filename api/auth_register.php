<?php
declare(strict_types=1);
// POST /api/auth_register.php {username, password, display_name?}
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
$in = post_body();
$username = validate_username($in['username'] ?? null);
$password = validate_password($in['password'] ?? null);
$user = svc_register($username, $password, $in['display_name'] ?? null);
session_regenerate_id(true);
$_SESSION['uid'] = $user['id'];
$_SESSION['csrf'] = bin2hex(random_bytes(16));
ok(['user' => $user, 'csrf' => $_SESSION['csrf'], 'preferences' => svc_prefs_get($user['id']), 'balances' => svc_balances($user['id'])], 201);
