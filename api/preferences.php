<?php
declare(strict_types=1);
// GET /api/preferences.php            -> current preferences
// POST /api/preferences.php {color_mode?, theme_auto?, theme_override?, volume?, last_mode?, last_size?}
require_once __DIR__ . '/lib/services.php';
api_boot(['GET', 'POST']);
$u = require_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = post_body();
    ok(['preferences' => svc_prefs_set((int)$u['id'], $in)]);
}
ok(['preferences' => svc_prefs_get((int)$u['id'])]);
