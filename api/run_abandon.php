<?php
declare(strict_types=1);
// POST /api/run_abandon.php {run_id}  (also called with navigator.sendBeacon, so "csrf" may be in the body)
// Marks an open run abandoned. Abandoned runs never reach skill_history.
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
$u = require_user();
$in = post_body();
ok(svc_abandon((int)$u['id'], req_int($in, 'run_id', 1, PHP_INT_MAX)));
