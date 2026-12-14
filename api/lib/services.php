<?php
declare(strict_types=1);
/**
 * Business logic behind the endpoints. Endpoints stay thin (validate -> call -> ok()).
 * Every state change that touches more than one table runs inside Db::tx().
 */
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/engine.php';
require_once __DIR__ . '/adaptation.php';
require_once __DIR__ . '/rewards.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/story.php';

const FA_MAX_MOVES = 50000;
const FA_MIN_MS_PER_MOVE = 35;
const FA_TIME_SLACK_MS = 3000;
const FA_LOGIN_MAX_FAILS = 8;
const FA_LOGIN_WINDOW_MS = 900000;

function fa_num($v): float { return $v === null ? 0.0 : (float)$v; }

function svc_log_event(?int $uid, string $type, ?string $mode = null, ?int $size = null, ?string $detail = null, ?int $ms = null): void
{
    try {
        db()->exec(
            'INSERT INTO analytics_events (user_id, event_type, mode, size, detail, duration_ms) VALUES (?, ?, ?, ?, ?, ?)',
            [$uid, $type, $mode, $size, $detail === null ? null : substr($detail, 0, 255), $ms]
        );
    } catch (DbUnavailableException $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('analytics event failed: ' . $e->getMessage()); // never break gameplay for analytics
    }
}

/* ------------------------------------------------------------------ accounts */

function svc_register(string $username, string $password, ?string $display): array
{
    $display = validate_display_name($display, $username);
    $hash = password_hash($password, PASSWORD_DEFAULT);
    try {
        $uid = db()->tx(function ($db) use ($username, $hash, $display) {
            $uid = $db->insert('INSERT INTO users (username, password_hash, display_name) VALUES (?, ?, ?)', [$username, $hash, $display]);
            $db->exec('INSERT INTO preferences (user_id) VALUES (?)', [$uid]);
            $db->exec('INSERT INTO story_progress (user_id) VALUES (?)', [$uid]);
            $db->exec("INSERT INTO powerups (user_id, kind, qty) VALUES (?, 'hint', 0)", [$uid]);
            $db->exec("INSERT INTO powerups (user_id, kind, qty) VALUES (?, 'preview', 0)", [$uid]);
            return $uid;
        });
    } catch (DbConstraintException $e) {
        throw new ApiError(409, 'username_taken', 'That username is already taken.');
    }
    return ['id' => $uid, 'username' => $username, 'display_name' => $display, 'skill_level' => 2];
}

function svc_login(string $username, string $password): array
{
    $db = db();
    $since = now_ms() - FA_LOGIN_WINDOW_MS;
    $fails = (int)$db->value('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND success = 0 AND attempted_ms > ?', [$username, $since]);
    if ($fails >= FA_LOGIN_MAX_FAILS) {
        throw new ApiError(429, 'too_many_attempts', 'Too many failed logins. Try again in a few minutes.');
    }
    $u = $db->row('SELECT id, username, display_name, skill_level, password_hash FROM users WHERE username = ?', [$username]);
    $good = $u !== null && password_verify($password, $u['password_hash']);
    $db->exec('INSERT INTO login_attempts (username, ip, success, attempted_ms) VALUES (?, ?, ?, ?)', [$username, client_ip(), $good ? 1 : 0, now_ms()]);
    if (!$good) { throw new ApiError(401, 'bad_credentials', 'Wrong username or password.'); }
    $db->exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
    unset($u['password_hash']);
    $u['id'] = (int)$u['id']; $u['skill_level'] = (int)$u['skill_level'];
    return $u;
}

function svc_prefs_get(int $uid): array
{
    $p = db()->row('SELECT color_mode, theme_auto, theme_override, volume, last_mode, last_size FROM preferences WHERE user_id = ?', [$uid]);
    if ($p === null) { throw new ApiError(404, 'not_found', 'Preferences not found.'); }
    return ['color_mode' => $p['color_mode'], 'theme_auto' => (int)$p['theme_auto'] === 1, 'theme_override' => $p['theme_override'],
            'volume' => (int)$p['volume'], 'last_mode' => $p['last_mode'], 'last_size' => (int)$p['last_size']];
}

function svc_prefs_set(int $uid, array $in): array
{
    $sets = []; $vals = [];
    if (array_key_exists('color_mode', $in)) { $sets[] = 'color_mode = ?'; $vals[] = req_enum($in, 'color_mode', ['system', 'light', 'dark']); }
    if (array_key_exists('theme_auto', $in)) {
        if (!is_bool($in['theme_auto'])) { throw new ApiError(422, 'validation_error', "Field 'theme_auto' must be true or false."); }
        $sets[] = 'theme_auto = ?'; $vals[] = $in['theme_auto'] ? 1 : 0;
    }
    if (array_key_exists('theme_override', $in)) {
        if ($in['theme_override'] === null) { $sets[] = 'theme_override = ?'; $vals[] = null; }
        else { $sets[] = 'theme_override = ?'; $vals[] = req_enum($in, 'theme_override', FA_THEMES); }
    }
    if (array_key_exists('volume', $in)) { $sets[] = 'volume = ?'; $vals[] = req_int($in, 'volume', 0, 100); }
    if (array_key_exists('last_mode', $in)) { $sets[] = 'last_mode = ?'; $vals[] = req_enum($in, 'last_mode', FA_MODES); }
    if (array_key_exists('last_size', $in)) { $sets[] = 'last_size = ?'; $vals[] = req_int($in, 'last_size', 3, 10); if (!in_array($vals[count($vals) - 1], FA_SIZES, true)) { throw new ApiError(422, 'validation_error', 'Unsupported board size.'); } }
    if ($sets) {
        $vals[] = $uid;
        db()->exec('UPDATE preferences SET ' . implode(', ', $sets) . ' WHERE user_id = ?', $vals);
    }
    return svc_prefs_get($uid);
}

/* ---------------------------------------------------------------- skill / magic */

function svc_balances(int $uid): array
{
    $out = ['hint' => 0, 'preview' => 0];
    foreach (db()->rows('SELECT kind, qty FROM powerups WHERE user_id = ?', [$uid]) as $r) { $out[$r['kind']] = (int)$r['qty']; }
    return $out;
}

/** Current-level window of unassisted completed runs, newest first (scores only). */
function svc_skill_window(int $uid): array
{
    $scores = [];
    foreach (db()->rows('SELECT run_score, level_before, level_after FROM skill_history WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$uid]) as $r) {
        if ((int)$r['level_after'] !== (int)$r['level_before']) { break; } // a level change closes the previous window
        $scores[] = (float)$r['run_score'];
    }
    return $scores;
}

function svc_skill(int $uid): array
{
    $level = (int)db()->value('SELECT skill_level FROM users WHERE id = ?', [$uid]);
    $window = svc_skill_window($uid);
    $decision = fa_adapt($level, $window);
    $last = db()->row('SELECT run_id, run_score, level_before, level_after FROM skill_history WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
    return [
        'level' => $level, 'level_name' => FA_LEVELS[$level] ?? 'normal', 'next_puzzle_difficulty' => $level,
        'window_scores' => $window, 'window_needed' => FA_WINDOW, 'mean' => $decision['mean'],
        'if_window_full' => $decision, 'last_adaptation' => $last,
        'history_rows' => (int)db()->value('SELECT COUNT(*) FROM skill_history WHERE user_id = ?', [$uid]),
        'rule' => ['up_at_or_above' => FA_UP_THRESHOLD, 'down_below' => FA_DOWN_THRESHOLD, 'window' => FA_WINDOW,
                   'score' => '0.6*efficiency + 0.4*speed', 'only_unassisted_completed_runs' => true],
    ];
}

/* ----------------------------------------------------------------------- runs */

function svc_start_run(int $uid, string $mode, int $size, ?int $puzzleId = null, ?int $seed = null): array
{
    return db()->tx(function ($db) use ($uid, $mode, $size, $puzzleId, $seed) {
        $db->exec("UPDATE game_sessions SET status = 'abandoned', ended_ms = ?, ended_at = NOW() WHERE user_id = ? AND status = 'active'", [now_ms(), $uid]);
        $level = (int)$db->value('SELECT skill_level FROM users WHERE id = ? FOR UPDATE', [$uid]);
        if ($puzzleId !== null) {
            // Reset = same board again: only a puzzle this player has already been given.
            $p = $db->row('SELECT p.* FROM puzzles p JOIN game_sessions s ON s.puzzle_id = p.id WHERE p.id = ? AND s.user_id = ? LIMIT 1', [$puzzleId, $uid]);
            if ($p === null) { throw new ApiError(404, 'not_found', 'That puzzle is not available to you.'); }
            $pid = (int)$p['id']; $diff = (int)$p['difficulty']; $size = (int)$p['size']; $mode = $p['mode'];
            $board = json_decode($p['start_board'], true); $par = count(json_decode($p['solution_path'], true));
        } else {
            $diff = $level;
            $seed = $seed ?? random_int(1, 2147483647);
            $s = fa_scramble($size, $diff, $seed);
            $board = $s['board']; $par = count($s['solution']);
            $pid = $db->insert(
                'INSERT INTO puzzles (seed, mode, size, difficulty, difficulty_rating, scramble_steps, start_board, solution_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$seed, $mode, $size, $diff, round($par / ($size * $size), 3), $par, json_encode($board), json_encode($s['solution'])]
            );
        }
        $rid = $db->insert(
            "INSERT INTO game_sessions (user_id, puzzle_id, mode, size, difficulty, status, started_ms, par_moves) VALUES (?, ?, ?, ?, ?, 'active', ?, ?)",
            [$uid, $pid, $mode, $size, $diff, now_ms(), $par]
        );
        $db->exec('UPDATE preferences SET last_mode = ?, last_size = ? WHERE user_id = ?', [$mode, $size, $uid]);
        svc_log_event($uid, 'run_started', $mode, $size, 'difficulty=' . $diff);
        $al = fa_allowance($diff);
        return [
            'run_id' => $rid, 'puzzle_id' => $pid, 'mode' => $mode, 'size' => $size, 'difficulty' => $diff,
            'difficulty_name' => FA_LEVELS[$diff] ?? 'normal', 'board' => $board, 'par_moves' => $par,
            'allowance' => ['hints' => $al[0], 'previews' => $al[1]], 'balances' => svc_balances($uid),
        ];
    });
}

function svc_assist(int $uid, int $runId, string $kind): array
{
    return db()->tx(function ($db) use ($uid, $runId, $kind) {
        $s = $db->row('SELECT id, difficulty, status, hints_used, previews_used FROM game_sessions WHERE id = ? AND user_id = ? FOR UPDATE', [$runId, $uid]);
        if ($s === null) { throw new ApiError(404, 'not_found', 'Run not found.'); }
        if ($s['status'] !== 'active') { throw new ApiError(409, 'run_not_active', 'This run is already finished.'); }
        $col = $kind === 'hint' ? 'hints_used' : 'previews_used';
        $al = fa_allowance((int)$s['difficulty']);
        $free = $kind === 'hint' ? $al[0] : $al[1];
        $used = (int)$s[$col];
        $source = 'free';
        if ($used >= $free) {
            $n = $db->exec('UPDATE powerups SET qty = qty - 1 WHERE user_id = ? AND kind = ? AND qty > 0', [$uid, $kind]);
            if ($n === 0) { throw new ApiError(409, 'assist_exhausted', 'No ' . $kind . 's left: the free allowance is used up and you have no magic to spend.'); }
            $db->exec('INSERT INTO powerup_ledger (user_id, kind, delta, reason, run_id) VALUES (?, ?, -1, ?, ?)', [$uid, $kind, 'spent_on_run', $runId]);
            $source = 'magic';
        }
        $db->exec("UPDATE game_sessions SET $col = $col + 1, assisted = 1 WHERE id = ?", [$runId]);
        svc_log_event($uid, 'assist_used', null, null, $kind . ':' . $source);
        return ['kind' => $kind, 'source' => $source, 'free_remaining' => max(0, $free - ($used + 1)),
                'used' => $used + 1, 'balances' => svc_balances($uid)];
    });
}

function svc_abandon(int $uid, int $runId): array
{
    $n = db()->exec("UPDATE game_sessions SET status = 'abandoned', ended_ms = ?, ended_at = NOW() WHERE id = ? AND user_id = ? AND status = 'active'", [now_ms(), $runId, $uid]);
    if ($n === 0) {
        $s = db()->row('SELECT status FROM game_sessions WHERE id = ? AND user_id = ?', [$runId, $uid]);
        if ($s === null) { throw new ApiError(404, 'not_found', 'Run not found.'); }
        return ['abandoned' => false, 'status' => $s['status']];
    }
    svc_log_event($uid, 'run_abandoned');
    return ['abandoned' => true, 'status' => 'abandoned'];
}

/**
 * THE completion boundary. The only place a run becomes 'completed', the only writer of
 * skill_history, gifts, magic earnings and story unlocks. The server replays the moves
 * from the stored board; the client's claim of "solved" is never trusted.
 */
function svc_complete(int $uid, int $runId, array $moves, int $elapsedMs): array
{
    return db()->tx(function ($db) use ($uid, $runId, $moves, $elapsedMs) {
        $s = $db->row('SELECT * FROM game_sessions WHERE id = ? AND user_id = ? FOR UPDATE', [$runId, $uid]);
        if ($s === null) { throw new ApiError(404, 'not_found', 'Run not found.'); }
        if ($s['status'] !== 'active') { throw new ApiError(409, 'run_not_active', 'This run was already ' . $s['status'] . '. No second record was created.'); }
        $n = (int)$s['size'];
        $start = json_decode((string)$db->value('SELECT start_board FROM puzzles WHERE id = ?', [$s['puzzle_id']]), true);
        $rp = fa_replay($start, $n, $moves);
        if (!$rp['ok']) { throw new ApiError(422, 'illegal_move', 'Move #' . ($rp['index'] + 1) . ' is not legal for this board. The run stays open.'); }
        if (!fa_is_solved($rp['board'])) { throw new ApiError(422, 'not_solved', 'Those moves do not solve the board. The run stays open.'); }
        $count = count($moves);
        $wall = now_ms() - (int)$s['started_ms'];
        if ($elapsedMs > $wall + FA_TIME_SLACK_MS || $elapsedMs < $count * FA_MIN_MS_PER_MOVE) {
            throw new ApiError(422, 'implausible_time', 'The reported time does not fit this run. The run stays open.');
        }

        $assisted = (int)$s['assisted'] === 1;
        $par = (int)$s['par_moves'];
        $sc = fa_run_score($count, $elapsedMs, $par);
        $completedBefore = (int)$db->value("SELECT COUNT(*) FROM game_sessions WHERE user_id = ? AND status = 'completed'", [$uid]);
        $modesBefore = array_column($db->rows("SELECT DISTINCT mode FROM game_sessions WHERE user_id = ? AND status = 'completed' AND assisted = 0", [$uid]), 'mode');

        $changed = $db->exec(
            "UPDATE game_sessions SET status = 'completed', ended_ms = ?, ended_at = NOW(), moves = ?, elapsed_ms = ?, run_score = ? WHERE id = ? AND status = 'active'",
            [now_ms(), $count, $elapsedMs, $sc['score'], $runId]
        );
        if ($changed !== 1) { throw new ApiError(409, 'run_not_active', 'This run was already finished.'); }

        // --- adaptation (unassisted completed runs only)
        $skill = null;
        $level = (int)$db->value('SELECT skill_level FROM users WHERE id = ? FOR UPDATE', [$uid]);
        if (!$assisted) {
            $window = array_merge([$sc['score']], svc_skill_window($uid));
            $skill = fa_adapt($level, $window);
            $db->exec(
                'INSERT INTO skill_history (user_id, run_id, run_score, level_before, level_after, window_count) VALUES (?, ?, ?, ?, ?, ?)',
                [$uid, $runId, $sc['score'], $level, $skill['next'], min(count($window), FA_WINDOW)]
            );
            if ($skill['next'] !== $level) { $db->exec('UPDATE users SET skill_level = ? WHERE id = ?', [$skill['next'], $uid]); $level = $skill['next']; }
        }

        // --- gifts (UNIQUE(user_id, gift_id) blocks duplicates)
        $run = ['assisted' => $assisted, 'mode' => $s['mode'], 'size' => $n, 'difficulty' => (int)$s['difficulty'],
                'efficiency' => $sc['efficiency'], 'speed' => $sc['speed']];
        $newGifts = [];
        foreach (fa_qualifying_gifts($run, ['unassisted_modes' => $modesBefore, 'completed_before' => $completedBefore]) as $code) {
            $g = $db->row('SELECT id, code, name, description FROM gifts WHERE code = ?', [$code]);
            if ($g === null) { continue; }
            try {
                $db->exec('INSERT INTO user_gifts (user_id, gift_id, run_id) VALUES (?, ?, ?)', [$uid, $g['id'], $runId]);
                $newGifts[] = ['code' => $g['code'], 'name' => $g['name'], 'description' => $g['description']];
            } catch (DbConstraintException $e) { /* already owned: nothing earned twice */ }
        }

        // --- magic earned
        $magic = [];
        foreach (fa_magic_earned($assisted, $sc['score']) as $kind => $amt) {
            $up = $db->exec('UPDATE powerups SET qty = qty + ? WHERE user_id = ? AND kind = ? AND qty + ? <= ' . FA_MAGIC_CAP, [$amt, $uid, $kind, $amt]);
            if ($up === 1) {
                $db->exec('INSERT INTO powerup_ledger (user_id, kind, delta, reason, run_id) VALUES (?, ?, ?, ?, ?)', [$uid, $kind, $amt, 'earned_on_completion', $runId]);
                $magic[$kind] = $amt;
            }
        }

        // --- story
        $story = $db->row('SELECT unlocked_chapter FROM story_progress WHERE user_id = ? FOR UPDATE', [$uid]);
        $unlocked = (int)($story['unlocked_chapter'] ?? 1);
        $newChapter = null;
        $next = $db->row('SELECT id, title, req_mode, req_min_size, req_min_difficulty FROM story_chapters WHERE id = ?', [$unlocked + 1]);
        if ($next !== null && fa_story_req_met($next, $run)) {
            $db->exec('UPDATE story_progress SET unlocked_chapter = ? WHERE user_id = ? AND unlocked_chapter = ?', [$unlocked + 1, $uid, $unlocked]);
            $unlocked++;
            $newChapter = ['id' => (int)$next['id'], 'title' => $next['title']];
        }

        svc_log_event($uid, 'run_completed', $s['mode'], $n, 'moves=' . $count . ';assisted=' . ($assisted ? 1 : 0));

        return [
            'run_id' => $runId, 'status' => 'completed', 'moves' => $count, 'elapsed_ms' => $elapsedMs, 'par_moves' => $par,
            'assisted' => $assisted, 'score' => $sc, 'counted_for_skill' => !$assisted,
            'adaptation' => $skill, 'next_difficulty' => $level, 'next_difficulty_name' => FA_LEVELS[$level] ?? 'normal',
            'new_gifts' => $newGifts, 'magic_earned' => $magic, 'balances' => svc_balances($uid),
            'story_unlocked_chapter' => $unlocked, 'new_chapter' => $newChapter,
        ];
    });
}

/* ---------------------------------------------------------- gifts / story / theme */

function svc_gifts(int $uid): array
{
    $earned = db()->rows('SELECT g.code, g.name, g.description, ug.earned_at, ug.run_id FROM user_gifts ug JOIN gifts g ON g.id = ug.gift_id WHERE ug.user_id = ? ORDER BY ug.id', [$uid]);
    $have = array_column($earned, 'code');
    $all = db()->rows('SELECT code, name, description FROM gifts ORDER BY id');
    $locked = array_values(array_filter($all, fn($g) => !in_array($g['code'], $have, true)));
    return ['earned' => $earned, 'locked' => $locked, 'total' => count($all)];
}

function svc_magic(int $uid): array
{
    return ['balances' => svc_balances($uid), 'cap' => FA_MAGIC_CAP,
            'ledger' => db()->rows('SELECT kind, delta, reason, run_id, created_at FROM powerup_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$uid])];
}

function svc_story_list(int $uid): array
{
    $p = db()->row('SELECT unlocked_chapter, last_read_chapter FROM story_progress WHERE user_id = ?', [$uid]) ?? ['unlocked_chapter' => 1, 'last_read_chapter' => 1];
    $unlocked = (int)$p['unlocked_chapter'];
    $out = [];
    foreach (db()->rows('SELECT id, title, req_text FROM story_chapters ORDER BY id') as $c) {
        $out[] = ['id' => (int)$c['id'], 'title' => (int)$c['id'] <= $unlocked ? $c['title'] : 'Locked chapter', 'unlocked' => (int)$c['id'] <= $unlocked,
                  'requirement' => (int)$c['id'] <= $unlocked ? null : $c['req_text']];
    }
    return ['unlocked_chapter' => $unlocked, 'last_read_chapter' => (int)$p['last_read_chapter'], 'chapters' => $out];
}

function svc_story_chapter(int $uid, int $id): array
{
    $unlocked = (int)db()->value('SELECT unlocked_chapter FROM story_progress WHERE user_id = ?', [$uid]);
    $c = db()->row('SELECT id, title, body, req_text FROM story_chapters WHERE id = ?', [$id]);
    if ($c === null) { throw new ApiError(404, 'not_found', 'No such chapter.'); }
    if ($id > $unlocked) { throw new ApiError(403, 'chapter_locked', 'Chapter ' . $id . ' is locked. ' . $c['req_text']); }
    return ['id' => (int)$c['id'], 'title' => $c['title'], 'body' => $c['body']];
}

function svc_story_read(int $uid, int $id): array
{
    $ch = svc_story_chapter($uid, $id); // throws 403 when locked; progress untouched
    db()->exec('UPDATE story_progress SET last_read_chapter = ? WHERE user_id = ?', [$id, $uid]);
    return $ch + ['last_read_chapter' => $id];
}

function svc_theme(int $uid, int $hour): array
{
    $prefs = svc_prefs_get($uid);
    $last = db()->value("SELECT run_score FROM game_sessions WHERE user_id = ? AND status = 'completed' ORDER BY ended_ms DESC, id DESC LIMIT 1", [$uid]);
    $lastScore = $last === null ? null : (float)$last;
    if (!$prefs['theme_auto'] && $prefs['theme_override'] !== null) {
        return ['theme' => $prefs['theme_override'], 'rule' => 'manual', 'inputs' => ['hour' => $hour, 'last_score' => $lastScore, 'theme_auto' => false]];
    }
    $t = fa_festive_theme($hour, $lastScore);
    return $t + ['inputs' => ['hour' => $hour, 'last_score' => $lastScore, 'theme_auto' => true,
                              'high' => FA_THEME_HIGH, 'low' => FA_THEME_LOW]];
}

/* ------------------------------------------------------- leaderboard / analytics */

function svc_scores(int $size, int $difficulty, int $assisted, ?string $mode, string $rankBy, int $limit): array
{
    $order = $rankBy === 'time'
        ? 's.elapsed_ms ASC, s.moves ASC, s.ended_ms ASC, s.id ASC'
        : 's.moves ASC, s.elapsed_ms ASC, s.ended_ms ASC, s.id ASC';
    $where = "s.status = 'completed' AND s.size = ? AND s.difficulty = ? AND s.assisted = ?";
    $params = [$size, $difficulty, $assisted];
    if ($mode !== null) { $where .= ' AND s.mode = ?'; $params[] = $mode; }
    $limit = max(1, min(100, $limit));
    $rows = db()->rows(
        "SELECT s.id, u.display_name, s.mode, s.size, s.difficulty, s.moves, s.elapsed_ms, s.assisted, s.ended_at
         FROM game_sessions s JOIN users u ON u.id = s.user_id
         WHERE $where ORDER BY $order LIMIT $limit", $params);
    $total = (int)db()->value("SELECT COUNT(*) FROM game_sessions s WHERE $where", $params);
    $rank = 0;
    $out = [];
    foreach ($rows as $r) {
        $rank++;
        $out[] = ['rank' => $rank, 'id' => (int)$r['id'], 'player' => $r['display_name'], 'mode' => $r['mode'], 'size' => (int)$r['size'],
                  'difficulty' => (int)$r['difficulty'], 'moves' => (int)$r['moves'], 'elapsed_ms' => (int)$r['elapsed_ms'],
                  'assisted' => (int)$r['assisted'] === 1, 'completed_at' => $r['ended_at']];
    }
    return ['group' => ['size' => $size, 'difficulty' => $difficulty, 'difficulty_name' => FA_LEVELS[$difficulty] ?? '', 'assisted' => $assisted === 1,
                        'mode' => $mode ?? 'any', 'rank_by' => $rankBy, 'units' => ['time' => 'milliseconds', 'moves' => 'taps']],
            'sample_size' => $total, 'shown' => count($out), 'scores' => $out];
}

function svc_analytics(int $uid): array
{
    $db = db();
    $status = [];
    foreach ($db->rows('SELECT status, COUNT(*) AS n FROM game_sessions WHERE user_id = ? GROUP BY status', [$uid]) as $r) { $status[$r['status']] = (int)$r['n']; }
    $groups = [];
    foreach ($db->rows(
        "SELECT size, difficulty, assisted, COUNT(*) AS n, AVG(moves) AS avg_moves, AVG(elapsed_ms) AS avg_ms, MIN(moves) AS best_moves, MIN(elapsed_ms) AS best_ms
         FROM game_sessions WHERE user_id = ? AND status = 'completed' GROUP BY size, difficulty, assisted ORDER BY size, difficulty, assisted", [$uid]) as $r) {
        $groups[] = ['size' => (int)$r['size'], 'difficulty' => (int)$r['difficulty'], 'assisted' => (int)$r['assisted'] === 1, 'sample_size' => (int)$r['n'],
                     'avg_moves' => round(fa_num($r['avg_moves']), 1), 'avg_seconds' => round(fa_num($r['avg_ms']) / 1000, 1),
                     'best_moves' => (int)$r['best_moves'], 'best_seconds' => round(fa_num($r['best_ms']) / 1000, 1)];
    }
    $byMode = [];
    foreach ($db->rows("SELECT mode, COUNT(*) AS n FROM game_sessions WHERE user_id = ? AND status = 'completed' GROUP BY mode ORDER BY mode", [$uid]) as $r) { $byMode[$r['mode']] = (int)$r['n']; }
    $progress = array_reverse($db->rows('SELECT run_id, run_score, level_before, level_after FROM skill_history WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$uid]));
    $recent = $db->rows("SELECT id, mode, size, difficulty, status, moves, elapsed_ms, assisted, run_score FROM game_sessions WHERE user_id = ? AND status <> 'active' ORDER BY id DESC LIMIT 10", [$uid]);
    $pop = [];
    foreach ($db->rows("SELECT mode, size, COUNT(*) AS n FROM game_sessions GROUP BY mode, size ORDER BY n DESC, mode, size LIMIT 15") as $r) { $pop[] = ['mode' => $r['mode'], 'size' => (int)$r['size'], 'runs' => (int)$r['n']]; }
    $sys = [];
    foreach ($db->rows("SELECT detail AS endpoint, COUNT(*) AS n, AVG(duration_ms) AS avg_ms, MAX(duration_ms) AS max_ms FROM analytics_events WHERE event_type = 'api_timing' GROUP BY detail ORDER BY detail") as $r) {
        $sys[] = ['endpoint' => $r['endpoint'], 'calls' => (int)$r['n'], 'avg_ms' => round(fa_num($r['avg_ms']), 1), 'max_ms' => (int)$r['max_ms']];
    }
    return [
        'player' => ['sessions_by_status' => $status, 'completed_by_group' => $groups, 'completed_by_mode' => $byMode,
                     'skill_progression' => $progress, 'recent_runs' => $recent,
                     'note' => 'Averages are per group (board size, difficulty, assisted). sample_size is the number of completed runs in that group.'],
        'puzzle_popularity' => $pop,
        'system_performance' => $sys,
    ];
}
