<?php
declare(strict_types=1);
// GET /api/magic.php - holiday magic balances and the audit ledger.
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$u = require_user();
ok(svc_magic((int)$u['id']));
