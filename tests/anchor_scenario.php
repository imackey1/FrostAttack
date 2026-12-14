<?php
declare(strict_types=1);
/**
 * Santa architecture anchor, runnable from the CLI.
 *
 *   php tests/anchor_scenario.php            # against the real database (Codd MySQL via api/config.local.php)
 *   php tests/anchor_scenario.php --cleanup  # same, then delete the synthetic user and puzzles it created
 *   php tests/anchor_scenario.php --sqlite   # offline rehearsal against the in-memory test double
 *
 * Scenario: record 3 completed runs from fixed seeds, predict the next difficulty from the rule BEFORE
 * starting the next puzzle, then start and abandon a 4th run and show that nothing adapted.
 * All data is synthetic (user anchor_demo_xxxx). Nothing outside this app's own tables is touched.
 */
$sqlite = in_array('--sqlite', $argv, true);
$cleanup = in_array('--cleanup', $argv, true);
if ($sqlite) {
    require_once __DIR__ . '/support/bootstrap.php';
    test_use_fresh_db();
} else {
    require_once __DIR__ . '/../api/lib/services.php';
}

function line(string $s = ''): void { echo $s . "\n"; }
function show(string $label, $v): void { echo str_pad($label, 34) . (is_string($v) ? $v : json_encode($v)) . "\n"; }

$name = 'anchor_demo_' . substr(bin2hex(random_bytes(3)), 0, 6);
$user = svc_register($name, 'anchor-demo-' . bin2hex(random_bytes(4)), 'Anchor Demo');
$uid = $user['id'];
$puzzleIds = [];
line("== Santa anchor scenario for synthetic user $name (id $uid) ==");
show('Starting level', svc_skill($uid)['level']);

$scenario = [[4, 20261201], [4, 20261202], [4, 20261203]];
foreach ($scenario as $i => [$size, $seed]) {
    $run = svc_start_run($uid, 'olaf', $size, null, $seed);
    $puzzleIds[] = $run['puzzle_id'];
    $path = json_decode((string)db()->value('SELECT solution_path FROM puzzles WHERE id = ?', [$run['puzzle_id']]), true);
    $elapsed = count($path) * 1500;                                    // 1.5 s per move: a plausible human pace
    db()->exec('UPDATE game_sessions SET started_ms = started_ms - ? WHERE id = ?', [$elapsed + 1000, $run['run_id']]);
    $before = svc_skill($uid);
    $res = svc_complete($uid, $run['run_id'], $path, $elapsed);
    line();
    line('-- Completed run ' . ($i + 1) . " (run_id {$run['run_id']}, seed $seed, {$size}x{$size}, difficulty {$run['difficulty']})");
    show('moves / par', $res['moves'] . ' / ' . $res['par_moves']);
    show('efficiency, speed, score', [$res['score']['efficiency'], $res['score']['speed'], $res['score']['score']]);
    show('window before (scores)', $before['window_scores']);
    show('adaptation', ['action' => $res['adaptation']['action'], 'reason' => $res['adaptation']['reason'], 'level' => $res['adaptation']['level'], 'next' => $res['adaptation']['next']]);
}

line();
$pre = svc_skill($uid);
line('== PREDICTION (made before the next puzzle is triggered) ==');
show('level / next puzzle difficulty', [$pre['level'], $pre['next_puzzle_difficulty']]);
show('skill_history rows', $pre['history_rows']);
show('current window', $pre['window_scores']);

$run4 = svc_start_run($uid, 'olaf', 4, null, 20261204);
$puzzleIds[] = $run4['puzzle_id'];
show('4th run started, difficulty', $run4['difficulty']);
svc_abandon($uid, $run4['run_id']);
$post = svc_skill($uid);
line();
line('== AFTER THE ABANDONED 4TH RUN ==');
show('run status in game_sessions', db()->value('SELECT status FROM game_sessions WHERE id = ?', [$run4['run_id']]));
show('level / next puzzle difficulty', [$post['level'], $post['next_puzzle_difficulty']]);
show('skill_history rows', $post['history_rows']);
show('current window', $post['window_scores']);
$same = $post['level'] === $pre['level'] && $post['history_rows'] === $pre['history_rows'] && $post['window_scores'] === $pre['window_scores'];
line();
line($same ? 'PASS: the abandoned run added no adaptation input.' : 'FAIL: the abandoned run changed the skill estimate.');

if ($cleanup && !$sqlite) {
    db()->exec('DELETE FROM users WHERE id = ?', [$uid]);   // cascades sessions, history, gifts, prefs...
    foreach ($puzzleIds as $pid) { db()->exec('DELETE FROM puzzles WHERE id = ?', [$pid]); }
    line('Cleaned up the synthetic user and its puzzles.');
} elseif (!$sqlite) {
    line("Rows kept for inspection: SELECT * FROM game_sessions WHERE user_id = $uid;  (run with --cleanup to remove them)");
}
exit($same ? 0 : 1);
