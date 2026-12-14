<?php
declare(strict_types=1);
// GET /api/me.php - session bootstrap: CSRF token, current user (or null), preferences, skill level.
// The CSRF token comes back even when the database is down so the client can still show a clear status.
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$csrf = $_SESSION['csrf'];
$user = null; $prefs = null; $balances = null;
if (isset($_SESSION['uid'])) {
    $user = current_user();
    if ($user === null) { unset($_SESSION['uid']); }
    else {
        $user['id'] = (int)$user['id']; $user['skill_level'] = (int)$user['skill_level'];
        $prefs = svc_prefs_get($user['id']);
        $balances = svc_balances($user['id']);
    }
}
ok(['csrf' => $csrf, 'user' => $user, 'preferences' => $prefs, 'balances' => $balances]);
