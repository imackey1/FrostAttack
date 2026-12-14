<?php
declare(strict_types=1);
// GET /api/scores_list.php?size=4&difficulty=2&assisted=0&mode=any&rank_by=moves&limit=25
// Public. Board size, difficulty and assisted/unassisted are never mixed: they select ONE comparable group.
// Order: fewest moves (or fastest time), then the other metric, then earlier finish, then id (deterministic ties).
require_once __DIR__ . '/lib/services.php';
api_boot(['GET']);
$t0 = microtime(true);
$size = req_int($_GET, 'size', 3, 10, 4);
if (!in_array($size, FA_SIZES, true)) { fail(422, 'validation_error', 'Board size must be one of ' . implode(', ', FA_SIZES) . '.'); }
$diff = req_int($_GET, 'difficulty', 1, 4, 2);
$assisted = req_int($_GET, 'assisted', 0, 1, 0);
$mode = req_enum($_GET, 'mode', array_merge(['any'], FA_MODES), 'any');
$rank = req_enum($_GET, 'rank_by', ['moves', 'time'], 'moves');
$limit = req_int($_GET, 'limit', 1, 100, 25);
$res = svc_scores($size, $diff, $assisted, $mode === 'any' ? null : $mode, $rank, $limit);
svc_log_event(null, 'api_timing', null, null, 'scores_list', (int)round((microtime(true) - $t0) * 1000));
ok($res);
