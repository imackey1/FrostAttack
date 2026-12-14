<?php
declare(strict_types=1);
// POST /api/run_start.php {mode, size, puzzle_id?}
// Server picks the difficulty from the player's skill level, generates and stores the puzzle,
// abandons any run still open, and returns the board plus the assist allowance.
// With puzzle_id (a puzzle this player already received) it replays that exact board: Reset.
require_once __DIR__ . '/lib/services.php';
api_boot(['POST']);
$t0 = microtime(true);
$u = require_user();
$in = post_body();
$mode = req_enum($in, 'mode', FA_MODES);
$size = req_int($in, 'size', 3, 10);
if (!in_array($size, FA_SIZES, true)) { fail(422, 'validation_error', 'Board size must be one of ' . implode(', ', FA_SIZES) . '.'); }
$pid = array_key_exists('puzzle_id', $in) && $in['puzzle_id'] !== null ? req_int($in, 'puzzle_id', 1, PHP_INT_MAX) : null;
$run = svc_start_run((int)$u['id'], $mode, $size, $pid);
svc_log_event((int)$u['id'], 'api_timing', null, null, 'run_start', (int)round((microtime(true) - $t0) * 1000));
ok($run, 201);
