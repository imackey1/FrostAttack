<?php
declare(strict_types=1);
// POST /api/run_complete.php {run_id, moves: int[], elapsed_ms}
// The server replays every move from the stored board. Illegal moves, unsolved boards, implausible
// times and repeat submissions are rejected and leave the run (and the skill estimate) untouched.
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
$t0 = microtime(true);
$u = require_user();
$in = post_body();
$runId = req_int($in, 'run_id', 1, PHP_INT_MAX);
$elapsed = req_int($in, 'elapsed_ms', 0, 86400000);
$moves = $in['moves'] ?? null;
if (!is_array($moves) || $moves === [] || count($moves) > FA_MAX_MOVES) {
    fail(422, 'validation_error', "Field 'moves' must be a non-empty array of at most " . FA_MAX_MOVES . ' integers.');
}
foreach ($moves as $m) {
    if (!is_int($m) || $m < 0 || $m > 99) { fail(422, 'validation_error', "Every entry in 'moves' must be a cell index from 0 to 99."); }
}
$moves = array_values($moves);
$res = svc_complete((int)$u['id'], $runId, $moves, $elapsed);
svc_log_event((int)$u['id'], 'api_timing', null, null, 'run_complete', (int)round((microtime(true) - $t0) * 1000));
ok($res);
