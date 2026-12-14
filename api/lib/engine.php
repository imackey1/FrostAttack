<?php
declare(strict_types=1);
/**
 * Puzzle engine (server-authoritative twin of js/game.js).
 *
 * Board: flat array of n*n ints, 0 = blank, solved = [1,2,...,n*n-1,0].
 * Move: a "tap" on cell index i. Legal iff i is not the blank and shares a row or
 * column with the blank. Every cell between the tap and the blank shifts one step
 * toward the blank (a chain of ordinary single-tile slides), so every legal move is
 * a composition of classic moves and therefore preserves solvability.
 */

const FA_SIZES = [3, 4, 6, 8, 10];
const FA_MODES = ['olaf', 'iceguard', 'jackfrost'];

function fa_solved(int $n): array
{
    $b = [];
    for ($i = 1; $i < $n * $n; $i++) { $b[] = $i; }
    $b[] = 0;
    return $b;
}

function fa_is_solved(array $b): bool
{
    $len = count($b);
    for ($i = 0; $i < $len - 1; $i++) {
        if ($b[$i] !== $i + 1) { return false; }
    }
    return $b[$len - 1] === 0;
}

/** Apply a tap. Returns ['board'=>array,'blank'=>int,'prev'=>int] or null when illegal. */
function fa_apply(array $board, int $n, int $idx): ?array
{
    $len = $n * $n;
    if ($idx < 0 || $idx >= $len) { return null; }
    $blank = array_search(0, $board, true);
    if ($blank === false || $idx === $blank) { return null; }
    $sameRow = intdiv($idx, $n) === intdiv($blank, $n);
    $sameCol = ($idx % $n) === ($blank % $n);
    if (!$sameRow && !$sameCol) { return null; }
    $step = $sameRow ? ($idx > $blank ? 1 : -1) : ($idx > $blank ? $n : -$n);
    $cur = $blank;
    while ($cur !== $idx) {
        $board[$cur] = $board[$cur + $step];
        $cur += $step;
    }
    $board[$idx] = 0;
    return ['board' => $board, 'blank' => $idx, 'prev' => $blank];
}

function fa_inversions(array $board): int
{
    $tiles = array_values(array_filter($board, fn($v) => $v !== 0));
    $inv = 0;
    $c = count($tiles);
    for ($i = 0; $i < $c; $i++) {
        for ($j = $i + 1; $j < $c; $j++) {
            if ($tiles[$i] > $tiles[$j]) { $inv++; }
        }
    }
    return $inv;
}

/** Parity test for the standard goal (1..n*n-1, blank last). */
function fa_is_solvable(array $board, int $n): bool
{
    $inv = fa_inversions($board);
    if ($n % 2 === 1) { return $inv % 2 === 0; }
    $blank = array_search(0, $board, true);
    $rowFromBottom = $n - intdiv((int)$blank, $n);
    return ($inv + $rowFromBottom) % 2 === 1;
}

/** mulberry32 - identical output to js/game.js makeRng(). */
final class FaRng
{
    private int $a;
    public function __construct(int $seed) { $this->a = $seed & 0xFFFFFFFF; }

    private static function imul(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF; $b &= 0xFFFFFFFF;
        return (($a & 0xFFFF) * $b + ((((($a >> 16) * $b)) & 0xFFFF) << 16)) & 0xFFFFFFFF;
    }

    public function next(): float
    {
        $m = 0xFFFFFFFF;
        $this->a = ($this->a + 0x6D2B79F5) & $m;
        $t = self::imul($this->a ^ ($this->a >> 15), 1 | $this->a);
        $t = (($t + self::imul($t ^ ($t >> 7), 61 | $t)) & $m) ^ $t;
        return ((($t ^ ($t >> 14)) & $m)) / 4294967296;
    }
}

function fa_steps_for(int $n, int $difficulty): int
{
    $factor = [1 => 0.8, 2 => 1.5, 3 => 2.5, 4 => 4.0][$difficulty] ?? 1.5;
    return max(6, (int)floor($n * $n * $factor + 0.5));
}

/**
 * Strategic row/column slide shuffle. Each step taps a cell in the blank's row or
 * column (axis alternates, 70% of the time following the preference), never the
 * cell that would immediately undo the previous slide. Returns the start board,
 * the taps used, and the reverse path (solution_path) that restores the goal.
 */
function fa_scramble(int $n, int $difficulty, int $seed): array
{
    $rng = new FaRng($seed);
    $board = fa_solved($n);
    $blank = $n * $n - 1;
    $last = -1;
    $total = fa_steps_for($n, $difficulty);
    $taps = [];
    $sol = [];
    $i = 0;
    while ($i < $total || (fa_is_solved($board) && $i < $total + 100)) {
        $br = intdiv($blank, $n);
        $bc = $blank % $n;
        $preferRow = ($i % 2 === 0);
        $useRow = ($rng->next() < 0.7) ? $preferRow : !$preferRow;
        $cands = [];
        for ($k = 0; $k < $n; $k++) {
            $idx = $useRow ? $br * $n + $k : $k * $n + $bc;
            $same = $useRow ? ($k === $bc) : ($k === $br);
            if (!$same && $idx !== $last) { $cands[] = $idx; }
        }
        $pick = $cands[(int)floor($rng->next() * count($cands))];
        $res = fa_apply($board, $n, $pick);
        $board = $res['board'];
        $taps[] = $pick;
        $sol[] = $blank;
        $last = $blank;
        $blank = $pick;
        $i++;
    }
    return ['board' => $board, 'taps' => $taps, 'solution' => array_reverse($sol)];
}

/** Replay moves from a start board. ['ok'=>bool,'index'=>failing move index,'board'=>final board]. */
function fa_replay(array $board, int $n, array $moves): array
{
    foreach ($moves as $i => $m) {
        if (!is_int($m)) { return ['ok' => false, 'index' => $i, 'board' => $board]; }
        $res = fa_apply($board, $n, $m);
        if ($res === null) { return ['ok' => false, 'index' => $i, 'board' => $board]; }
        $board = $res['board'];
    }
    return ['ok' => true, 'index' => -1, 'board' => $board];
}

/** Hints/previews allowed per run by difficulty: [hints, previews]. */
function fa_allowance(int $difficulty): array
{
    return [1 => [3, 2], 2 => [2, 2], 3 => [1, 1], 4 => [0, 1]][$difficulty] ?? [2, 2];
}
