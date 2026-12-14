<?php
declare(strict_types=1);
// GET /api/health.php - proves PHP can reach MySQL (503 JSON when it cannot).
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$t = microtime(true);
db()->value('SELECT 1');
ok(['db' => 'up', 'php' => PHP_VERSION, 'query_ms' => (int)round((microtime(true) - $t) * 1000)]);
