<?php
declare(strict_types=1);
// GET /api/gifts.php - earned gifts (inventory) and still-locked gifts.
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$u = require_user();
ok(svc_gifts((int)$u['id']));
