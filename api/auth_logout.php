<?php
declare(strict_types=1);
// POST /api/auth_logout.php
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
post_body();
$_SESSION = [];
session_regenerate_id(true);
$_SESSION['csrf'] = bin2hex(random_bytes(16));
ok(['logged_out' => true, 'csrf' => $_SESSION['csrf']]);
