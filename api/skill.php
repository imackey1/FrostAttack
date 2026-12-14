<?php
declare(strict_types=1);
// GET /api/skill.php - the adaptation state: level, current window, what the rule will decide, last adaptation.
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$u = require_user();
ok(svc_skill((int)$u['id']));
