<?php
declare(strict_types=1);
// Test bootstrap: loads the app services and installs a fresh in-memory test double.
require_once __DIR__ . '/sqlite_db.php';
require_once __DIR__ . '/../../api/lib/services.php';

function test_use_fresh_db(): SqliteDb
{
    $db = SqliteDb::fresh();
    $GLOBALS['PUZZLE_DB_OVERRIDE'] = $db;
    return $db;
}

/** Create a synthetic user and return its id. */
function test_user(string $name = 'tester'): int
{
    $u = svc_register($name, 'correct-horse-battery', $name);
    return $u['id'];
}

/** Play a run to completion with the stored solution path. Backdates the start so the timing check passes. */
function test_solve_run(int $uid, int $runId, int $elapsedMs, ?array $movesOverride = null): array
{
    $db = db();
    $s = $db->row('SELECT puzzle_id FROM game_sessions WHERE id = ?', [$runId]);
    $moves = $movesOverride ?? json_decode((string)$db->value('SELECT solution_path FROM puzzles WHERE id = ?', [$s['puzzle_id']]), true);
    $db->exec('UPDATE game_sessions SET started_ms = started_ms - ? WHERE id = ?', [$elapsedMs + 1000, $runId]);
    return svc_complete($uid, $runId, $moves, $elapsedMs);
}
