<?php
declare(strict_types=1);
// POST /api/run_assist.php {run_id, kind: "hint"|"preview"}
// Authorises one assist: free allowance first (by difficulty), then earned magic; 409 when exhausted.
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
$u = require_user();
$in = post_body();
$runId = req_int($in, 'run_id', 1, PHP_INT_MAX);
$kind = req_enum($in, 'kind', ['hint', 'preview']);
ok(svc_assist((int)$u['id'], $runId, $kind));
