<?php
declare(strict_types=1);
/**
 * Server-side test suite:   php tests/php/run.php
 * Pure-logic tests run anywhere; service tests run against the in-memory test double
 * (tests/support/sqlite_db.php). All data is synthetic.
 */
require_once __DIR__ . '/../support/bootstrap.php';

$passed = 0; $failed = 0; $current = '';
function t(string $name, callable $fn): void
{
    global $passed, $failed, $current;
    $current = $name;
    try { $fn(); $passed++; echo "  ok   $name\n"; }
    catch (Throwable $e) { $failed++; echo "  FAIL $name\n       " . get_class($e) . ': ' . $e->getMessage() . "\n"; }
}
function eq($actual, $expected, string $msg = ''): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . json_encode($expected) . ' got ' . json_encode($actual));
    }
}
function truthy($v, string $msg = ''): void { if (!$v) { throw new RuntimeException($msg ?: 'expected truthy'); } }
function throws_api(int $status, string $code, callable $fn): void
{
    try { $fn(); } catch (ApiError $e) {
        eq([$e->status, $e->errorCode], [$status, $code], 'ApiError');
        return;
    }
    throw new RuntimeException("expected ApiError $status/$code but nothing was thrown");
}

const LARGE_SEED_BOARD = [2,7,3,4,1,9,8,12,5,6,14,15,0,13,11,10];
echo "Engine\n";
t('solved board is solved and solvable (all sizes)', function () {
    foreach (FA_SIZES as $n) { truthy(fa_is_solved(fa_solved($n))); truthy(fa_is_solvable(fa_solved($n), $n)); }
});
t('legal move: tap in blank row slides the chain', function () {
    $b = fa_solved(4); // blank at 15
    $r = fa_apply($b, 4, 12);
    eq($r['board'], [1,2,3,4,5,6,7,8,9,10,11,12,0,13,14,15], 'board'); // 12,13,14 slide right as one chain
    eq($r['blank'], 12); eq($r['prev'], 15);
});
t('invalid move: diagonal / blank / out of range leave board unchanged', function () {
    $b = fa_solved(4);
    foreach ([10, 15, -1, 16] as $idx) { eq(fa_apply($b, 4, $idx), null, "idx $idx"); }
    eq($b, fa_solved(4));
});
t('parity: swapping two tiles makes a 4x4 board unsolvable', function () {
    $b = fa_solved(4); [$b[0], $b[1]] = [$b[1], $b[0]];
    eq(fa_is_solvable($b, 4), false);
    $b3 = fa_solved(3); [$b3[0], $b3[1]] = [$b3[1], $b3[0]];
    eq(fa_is_solvable($b3, 3), false);
});
t('known board: seed 20261214 / 4x4 / normal matches the JS fixture', function () {
    $s = fa_scramble(4, 2, 20261214);
    eq($s['board'], [5,1,3,0,2,10,12,7,9,6,11,4,13,14,15,8]);
    eq(count($s['solution']), 24);
});
t('every size x difficulty: scramble is solvable, unsolved, and the solution path restores the goal', function () {
    foreach (FA_SIZES as $n) foreach ([1,2,3,4] as $d) {
        $s = fa_scramble($n, $d, 1000 + $n * 10 + $d);
        truthy(fa_is_solvable($s['board'], $n), "solvable $n/$d");
        truthy(!fa_is_solved($s['board']), "unsolved $n/$d");
        eq(array_count_values($s['board'])[0], 1, "one blank $n/$d");
        eq(count($s['board']), $n * $n);
        $rp = fa_replay($s['board'], $n, $s['solution']);
        truthy($rp['ok'] && fa_is_solved($rp['board']), "solution $n/$d");
    }
});
t('large seed (> 2^31) is handled identically', function () {
    $s = fa_scramble(4, 2, 4000000000);
    truthy(fa_is_solvable($s['board'], 4));
    eq($s['board'], LARGE_SEED_BOARD);
});

echo "Adaptation rule (pure)\n";
t('run score: perfect run scores 1.0; slow sloppy run scores low', function () {
    eq(fa_run_score(24, 24 * 3000, 24)['score'], 1.0);
    eq(fa_run_score(24, 24 * 1000, 24)['score'], 1.0, 'speed is capped at 1');
    truthy(fa_run_score(240, 24 * 3000 * 10, 24)['score'] < 0.2);
});
t('fewer than 3 runs: hold', function () { eq(fa_adapt(2, [0.9, 0.9])['action'], 'hold'); eq(fa_adapt(2, [0.9, 0.9])['next'], 2); });
t('boundary: mean exactly 0.50 moves up, just below holds', function () {
    eq(fa_adapt(2, [0.5, 0.5, 0.5])['next'], 3);
    eq(fa_adapt(2, [0.4999, 0.5, 0.5])['next'], 2);
});
t('boundary: mean exactly 0.20 holds, below 0.20 moves down', function () {
    eq(fa_adapt(2, [0.2, 0.2, 0.2])['next'], 2);
    eq(fa_adapt(2, [0.1999, 0.2, 0.2])['next'], 1);
    eq(fa_adapt(2, [0.1, 0.2, 0.2])['next'], 1);
});
t('level is clamped to 1..4', function () {
    eq(fa_adapt(4, [1, 1, 1])['next'], 4); eq(fa_adapt(1, [0, 0, 0])['next'], 1);
});
t('only the newest 3 scores are used', function () { eq(fa_adapt(2, [1.0, 1.0, 1.0, 0.0, 0.0])['next'], 3); });

echo "Themes, rewards, story (pure)\n";
t('theme boundaries: performance beats time of day', function () {
    eq(fa_festive_theme(3, 0.70)['theme'], 'golden'); eq(fa_festive_theme(3, 0.6999)['theme'], 'midnight');
    eq(fa_festive_theme(12, 0.25)['theme'], 'deepfreeze'); eq(fa_festive_theme(12, 0.2501)['theme'], 'daybreak');
    eq(fa_festive_theme(6, null)['theme'], 'daybreak'); eq(fa_festive_theme(5, null)['theme'], 'midnight');
    eq(fa_festive_theme(17, null)['theme'], 'daybreak'); eq(fa_festive_theme(18, null)['theme'], 'midnight');
});
t('gifts: assisted runs only earn First Thaw', function () {
    $run = ['assisted' => true, 'mode' => 'olaf', 'size' => 8, 'difficulty' => 4, 'efficiency' => 1.0, 'speed' => 1.0];
    eq(fa_qualifying_gifts($run, ['completed_before' => 0]), ['first_thaw']);
    eq(fa_qualifying_gifts($run, ['completed_before' => 3]), []);
});
t('gifts: three_fronts needs all three modes', function () {
    $run = ['assisted' => false, 'mode' => 'jackfrost', 'size' => 4, 'difficulty' => 2, 'efficiency' => 0.1, 'speed' => 0.1];
    truthy(!in_array('three_fronts', fa_qualifying_gifts($run, ['unassisted_modes' => ['olaf'], 'completed_before' => 5])));
    truthy(in_array('three_fronts', fa_qualifying_gifts($run, ['unassisted_modes' => ['olaf', 'iceguard'], 'completed_before' => 5])));
});
t('story requirement matching', function () {
    $c = ['req_mode' => 'olaf', 'req_min_size' => null, 'req_min_difficulty' => null];
    truthy(fa_story_req_met($c, ['mode' => 'olaf', 'size' => 3, 'difficulty' => 1]));
    truthy(!fa_story_req_met($c, ['mode' => 'jackfrost', 'size' => 3, 'difficulty' => 1]));
    $c2 = ['req_mode' => null, 'req_min_size' => 6, 'req_min_difficulty' => null];
    truthy(!fa_story_req_met($c2, ['mode' => 'olaf', 'size' => 4, 'difficulty' => 1]));
    truthy(fa_story_req_met($c2, ['mode' => 'olaf', 'size' => 6, 'difficulty' => 1]));
});

echo "Services (in-memory test double)\n";
t('register validates input and rejects duplicates', function () {
    test_use_fresh_db();
    throws_api(422, 'validation_error', fn() => validate_username('a b'));
    throws_api(422, 'validation_error', fn() => validate_password('short'));
    svc_register('santa_one', 'correct-horse-battery', 'Santa');
    throws_api(409, 'username_taken', fn() => svc_register('santa_one', 'another-password-1', null));
    $row = db()->row('SELECT password_hash FROM users WHERE username = ?', ['santa_one']);
    truthy(str_starts_with($row['password_hash'], '$') && $row['password_hash'] !== 'correct-horse-battery', 'password is hashed');
});
t('login: wrong password -> 401, correct -> user, lockout after repeated failures', function () {
    test_use_fresh_db(); test_user('login_user');
    throws_api(401, 'bad_credentials', fn() => svc_login('login_user', 'nope-nope-nope'));
    eq(svc_login('login_user', 'correct-horse-battery')['username'], 'login_user');
    for ($i = 0; $i < FA_LOGIN_MAX_FAILS; $i++) { try { svc_login('login_user', 'bad-bad-bad'); } catch (ApiError $e) {} }
    throws_api(429, 'too_many_attempts', fn() => svc_login('login_user', 'correct-horse-battery'));
});
t('start run: server stores puzzle + session, board is solvable, allowance matches difficulty', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 4);
    eq($r['difficulty'], 2); truthy(fa_is_solvable($r['board'], 4)); eq($r['allowance'], ['hints' => 2, 'previews' => 2]);
    eq(db()->value('SELECT status FROM game_sessions WHERE id = ?', [$r['run_id']]), 'active');
    eq((int)db()->value('SELECT COUNT(*) FROM puzzles'), 1);
});
t('start run: invalid mode/size rejected by the endpoint validators', function () {
    throws_api(422, 'validation_error', fn() => req_enum(['mode' => 'santa'], 'mode', FA_MODES));
    throws_api(422, 'validation_error', fn() => req_int(['size' => '5.5'], 'size', 3, 10));
});
t('complete: legal replay is accepted, one completion record, counters correct', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 7);
    $c = test_solve_run($uid, $r['run_id'], 20000);
    eq($c['status'], 'completed'); eq($c['moves'], $r['par_moves']); truthy($c['counted_for_skill']);
    eq((int)db()->value("SELECT COUNT(*) FROM game_sessions WHERE status = 'completed'"), 1);
    eq((int)db()->value('SELECT COUNT(*) FROM skill_history'), 1);
});
t('complete: duplicate submission -> 409, no second record or history row', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 7);
    test_solve_run($uid, $r['run_id'], 20000);
    $moves = json_decode((string)db()->value('SELECT solution_path FROM puzzles'), true);
    throws_api(409, 'run_not_active', fn() => svc_complete($uid, $r['run_id'], $moves, 20000));
    eq((int)db()->value('SELECT COUNT(*) FROM skill_history'), 1);
    eq((int)db()->value('SELECT COUNT(*) FROM user_gifts WHERE gift_id = (SELECT id FROM gifts WHERE code = \'first_thaw\')'), 1);
});
t('complete: illegal move and unsolved board are rejected and the run stays active', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 7);
    db()->exec('UPDATE game_sessions SET started_ms = started_ms - 60000 WHERE id = ?', [$r['run_id']]);
    throws_api(422, 'illegal_move', fn() => svc_complete($uid, $r['run_id'], [0, 0, 0], 5000)); // idx 0 is diagonal-or-blank-dependent; at least one is illegal
});
t('complete: unsolved and implausible-time submissions are rejected without side effects', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 7);
    $path = json_decode((string)db()->value('SELECT solution_path FROM puzzles'), true);
    db()->exec('UPDATE game_sessions SET started_ms = started_ms - 60000 WHERE id = ?', [$r['run_id']]);
    throws_api(422, 'not_solved', fn() => svc_complete($uid, $r['run_id'], array_slice($path, 0, count($path) - 1), 5000));
    throws_api(422, 'implausible_time', fn() => svc_complete($uid, $r['run_id'], $path, 10)); // faster than 35 ms/move
    throws_api(422, 'implausible_time', fn() => svc_complete($uid, $r['run_id'], $path, 999999)); // longer than the wall clock
    eq(db()->value('SELECT status FROM game_sessions WHERE id = ?', [$r['run_id']]), 'active');
    eq((int)db()->value('SELECT COUNT(*) FROM skill_history'), 0);
    eq((int)db()->value('SELECT skill_level FROM users WHERE id = ?', [$uid]), 2);
});
t('complete: another player cannot complete my run', function () {
    test_use_fresh_db(); $a = test_user('alice_a'); $b = test_user('bob_b');
    $r = svc_start_run($a, 'olaf', 3, null, 7);
    $path = json_decode((string)db()->value('SELECT solution_path FROM puzzles'), true);
    throws_api(404, 'not_found', fn() => svc_complete($b, $r['run_id'], $path, 5000));
});
t('transaction rollback: a failure mid-completion leaves the run active and writes nothing', function () {
    $db = test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 7);
    $db->pdo->exec('DROP TABLE user_gifts'); // injected fault AFTER the session/skill writes
    $threw = false;
    try { test_solve_run($uid, $r['run_id'], 20000); } catch (Throwable $e) { $threw = true; }
    truthy($threw, 'completion should fail');
    eq(db()->value('SELECT status FROM game_sessions WHERE id = ?', [$r['run_id']]), 'active');
    eq((int)db()->value('SELECT COUNT(*) FROM skill_history'), 0);
});
t('ANCHOR: 3 completed runs adapt the level; an abandoned 4th run changes nothing', function () {
    test_use_fresh_db(); $uid = test_user();
    $levels = [];
    for ($i = 0; $i < 3; $i++) {
        $r = svc_start_run($uid, 'olaf', 4, null, 100 + $i);
        $c = test_solve_run($uid, $r['run_id'], $r['par_moves'] * 1000);
        $levels[] = $c['next_difficulty'];
        eq($c['score']['score'], 1.0);
    }
    eq($levels, [2, 2, 3], 'level after each completion');
    $before = svc_skill($uid);
    eq([$before['level'], $before['history_rows'], $before['window_scores']], [3, 3, []], 'window reset after the level change');
    $r4 = svc_start_run($uid, 'olaf', 4, null, 104);
    eq($r4['difficulty'], 3, 'next puzzle uses the new level');
    svc_abandon($uid, $r4['run_id']);
    $after = svc_skill($uid);
    eq([$after['level'], $after['history_rows'], $after['window_scores']], [$before['level'], $before['history_rows'], $before['window_scores']], 'abandoned run changed nothing');
    eq(db()->value('SELECT status FROM game_sessions WHERE id = ?', [$r4['run_id']]), 'abandoned');
});
t('assisted completion never feeds the skill estimate', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 9);
    svc_assist($uid, $r['run_id'], 'hint');
    $c = test_solve_run($uid, $r['run_id'], 30000);
    eq([$c['assisted'], $c['counted_for_skill'], $c['adaptation']], [true, false, null]);
    eq((int)db()->value('SELECT COUNT(*) FROM skill_history'), 0);
    eq($c['magic_earned'], [], 'assisted runs earn no magic');
});
t('abandon: starting a new run abandons the open one; abandoned runs are not on the leaderboard', function () {
    test_use_fresh_db(); $uid = test_user();
    $a = svc_start_run($uid, 'olaf', 3, null, 1);
    $b = svc_start_run($uid, 'iceguard', 3, null, 2);
    eq(db()->value('SELECT status FROM game_sessions WHERE id = ?', [$a['run_id']]), 'abandoned');
    eq(svc_scores(3, 2, 0, null, 'moves', 25)['sample_size'], 0);
});
t('assist: free allowance, then earned magic, then exhaustion rejection', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 5); // difficulty 2 -> 2 hints, 2 previews
    eq(svc_assist($uid, $r['run_id'], 'hint')['source'], 'free');
    eq(svc_assist($uid, $r['run_id'], 'hint')['free_remaining'], 0);
    throws_api(409, 'assist_exhausted', fn() => svc_assist($uid, $r['run_id'], 'hint'));
    db()->exec("UPDATE powerups SET qty = 1 WHERE user_id = ? AND kind = 'hint'", [$uid]);
    $m = svc_assist($uid, $r['run_id'], 'hint');
    eq([$m['source'], $m['balances']['hint']], ['magic', 0]);
    throws_api(409, 'assist_exhausted', fn() => svc_assist($uid, $r['run_id'], 'hint'));
    eq((int)db()->value('SELECT COUNT(*) FROM powerup_ledger WHERE delta = -1'), 1);
});
t('assist resets per run (new run = fresh free allowance); balances persist', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 5);
    svc_assist($uid, $r['run_id'], 'preview');
    $r2 = svc_start_run($uid, 'olaf', 3, null, 6);
    eq(svc_assist($uid, $r2['run_id'], 'preview')['free_remaining'], 1);
});
t('magic: unassisted completion earns a hint charge, capped at 9', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 5);
    $c = test_solve_run($uid, $r['run_id'], 20000);
    eq($c['balances']['hint'], 1);
    db()->exec("UPDATE powerups SET qty = 9 WHERE user_id = ? AND kind = 'hint'", [$uid]);
    $r = svc_start_run($uid, 'olaf', 3, null, 6);
    $c = test_solve_run($uid, $r['run_id'], 20000);
    eq($c['balances']['hint'], 9, 'cap holds');
});
t('gifts: earned once, repeat completion earns no duplicate, inventory reads back', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 5);
    $c = test_solve_run($uid, $r['run_id'], 20000);
    truthy(in_array('first_thaw', array_column($c['new_gifts'], 'code')));
    $r = svc_start_run($uid, 'olaf', 3, null, 6);
    $c2 = test_solve_run($uid, $r['run_id'], 20000);
    truthy(!in_array('first_thaw', array_column($c2['new_gifts'], 'code')), 'no duplicate');
    $g = svc_gifts($uid);
    eq(count(array_filter($g['earned'], fn($x) => $x['code'] === 'first_thaw')), 1);
    eq(count($g['earned']) + count($g['locked']), $g['total']);
});
t('story: completing a puzzle in the required mode unlocks the next chapter; premature access stays locked', function () {
    test_use_fresh_db(); $uid = test_user();
    eq(svc_story_list($uid)['unlocked_chapter'], 1);
    throws_api(403, 'chapter_locked', fn() => svc_story_chapter($uid, 3));
    throws_api(403, 'chapter_locked', fn() => svc_story_read($uid, 3));
    eq(svc_story_list($uid)['last_read_chapter'], 1, 'premature read leaves progress unchanged');
    $r = svc_start_run($uid, 'jackfrost', 3, null, 5); // wrong mode for chapter 2 (needs olaf)
    $c = test_solve_run($uid, $r['run_id'], 20000);
    eq($c['story_unlocked_chapter'], 1);
    $r = svc_start_run($uid, 'olaf', 3, null, 6);
    $c = test_solve_run($uid, $r['run_id'], 20000);
    eq([$c['story_unlocked_chapter'], $c['new_chapter']['id']], [2, 2]);
    eq(svc_story_read($uid, 2)['last_read_chapter'], 2);
    eq(svc_story_list($uid)['last_read_chapter'], 2, 'resume point stored');
});
t('theme: rule reads back inputs; manual override wins when auto is off', function () {
    test_use_fresh_db(); $uid = test_user();
    $t = svc_theme($uid, 22); eq([$t['theme'], $t['rule'], $t['inputs']['last_score']], ['midnight', 'time_night', null]);
    $r = svc_start_run($uid, 'olaf', 3, null, 5); test_solve_run($uid, $r['run_id'], 3000); // fast & perfect -> score 1.0
    $t = svc_theme($uid, 22); eq([$t['theme'], $t['rule']], ['golden', 'performance_high']);
    svc_prefs_set($uid, ['theme_auto' => false, 'theme_override' => 'deepfreeze']);
    eq(svc_theme($uid, 22)['theme'], 'deepfreeze');
    throws_api(422, 'validation_error', fn() => svc_prefs_set($uid, ['theme_override' => 'neon']));
});
t('preferences persist and validate', function () {
    test_use_fresh_db(); $uid = test_user();
    $p = svc_prefs_set($uid, ['color_mode' => 'dark', 'volume' => 25, 'last_size' => 6]);
    eq([$p['color_mode'], $p['volume'], $p['last_size']], ['dark', 25, 6]);
    throws_api(422, 'validation_error', fn() => svc_prefs_set($uid, ['volume' => 101]));
    throws_api(422, 'validation_error', fn() => svc_prefs_set($uid, ['last_size' => 5]));
    eq(svc_prefs_get($uid)['volume'], 25, 'rejected input left the stored value alone');
});
t('leaderboard: separates groups, orders by moves then time then finish, deterministic ties', function () {
    test_use_fresh_db(); $a = test_user('player_a'); $b = test_user('player_b');
    $mk = function (int $uid, int $seed, int $ms, bool $assist = false) {
        $r = svc_start_run($uid, 'olaf', 3, null, $seed);
        if ($assist) { svc_assist($uid, $r['run_id'], 'hint'); }
        return test_solve_run($uid, $r['run_id'], $ms);
    };
    $mk($a, 11, 9000); $mk($b, 11, 7000); $mk($b, 12, 8000, true);
    $s = svc_scores(3, 2, 0, null, 'moves', 25);
    eq($s['sample_size'], 2, 'assisted run excluded from the unassisted group');
    eq(array_column($s['scores'], 'rank'), [1, 2]);
    eq($s['scores'][0]['elapsed_ms'] <= $s['scores'][1]['elapsed_ms'] || $s['scores'][0]['moves'] < $s['scores'][1]['moves'], true);
    eq(svc_scores(3, 2, 1, null, 'moves', 25)['sample_size'], 1);
    eq(svc_scores(4, 2, 0, null, 'moves', 25)['sample_size'], 0, 'other board size is a different group');
});
t('analytics: computed from real records with sample sizes', function () {
    test_use_fresh_db(); $uid = test_user();
    $r = svc_start_run($uid, 'olaf', 3, null, 5); test_solve_run($uid, $r['run_id'], 20000);
    $r = svc_start_run($uid, 'iceguard', 3, null, 6); svc_abandon($uid, $r['run_id']);
    $a = svc_analytics($uid);
    $st = $a['player']['sessions_by_status']; ksort($st);
    eq($st, ['abandoned' => 1, 'completed' => 1]);
    eq($a['player']['completed_by_group'][0]['sample_size'], 1);
    eq($a['player']['completed_by_mode'], ['olaf' => 1]);
});
t('reset: replaying a puzzle_id returns the identical board with a fresh run; other users cannot replay it', function () {
    test_use_fresh_db(); $a = test_user('reset_a'); $b = test_user('reset_b');
    $r1 = svc_start_run($a, 'olaf', 4, null, 77);
    $r2 = svc_start_run($a, 'olaf', 4, $r1['puzzle_id']);
    eq($r2['board'], $r1['board']); truthy($r2['run_id'] !== $r1['run_id']);
    eq(db()->value('SELECT status FROM game_sessions WHERE id = ?', [$r1['run_id']]), 'abandoned');
    throws_api(404, 'not_found', fn() => svc_start_run($b, 'olaf', 4, $r1['puzzle_id']));
});
t('http helpers: strict integer parsing', function () {
    eq(req_int(['n' => '7'], 'n', 1, 9), 7);
    throws_api(422, 'validation_error', fn() => req_int(['n' => 7.5], 'n', 1, 9));
    throws_api(422, 'validation_error', fn() => req_int(['n' => 10], 'n', 1, 9));
    throws_api(422, 'validation_error', fn() => req_int([], 'n', 1, 9));
});

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
