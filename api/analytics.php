<?php
declare(strict_types=1);
// GET /api/analytics.php - player stats (from real records), puzzle popularity, API timings.
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$u = require_user();
ok(svc_analytics((int)$u['id']));
