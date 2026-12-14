<?php
declare(strict_types=1);
// GET /api/theme.php?hour=0-23 - festive theme chosen by rule, with the inputs that produced it.
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$u = require_user();
ok(svc_theme((int)$u['id'], req_int($_GET, 'hour', 0, 23)));
