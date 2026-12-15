<?php
declare(strict_types=1);
/**
 * Santa's adaptation rule (pure functions - no database access, easy to test).
 *
 *   efficiency  = min(1, par_moves / moves)              par_moves = length of the stored solution path
 *   speed       = min(1, (3 s * par_moves) / seconds)
 *   run_score   = 0.6 * efficiency + 0.4 * speed
 *   window      = the newest completed UNASSISTED runs played at the current level
 *                 (history resets when the level changes)
 *   decision    = with fewer than 3 runs in the window: hold (collecting data)
 *                 mean(run_score of newest 3) >= 0.50 -> level + 1 (max 4)
 *                 mean(...)                   <  0.20 -> level - 1 (min 1)
 *                 otherwise hold
 *
 * Abandoned runs and assisted runs never reach skill_history, so they cannot
 * change the estimate. The only writer is run_complete (the completion boundary).
 */
const FA_UP_THRESHOLD = 0.50;
const FA_DOWN_THRESHOLD = 0.20;
const FA_WINDOW = 3;
const FA_PAR_SECONDS_PER_MOVE = 3.0;
const FA_LEVELS = [1 => 'easy', 2 => 'normal', 3 => 'hard', 4 => 'expert'];

function fa_run_score(int $moves, int $elapsedMs, int $par): array
{
    $eff = $moves > 0 ? min(1.0, $par / $moves) : 0.0;
    $secs = max(0.001, $elapsedMs / 1000);
    $spd = min(1.0, ($par * FA_PAR_SECONDS_PER_MOVE) / $secs);
    return [
        'efficiency' => round($eff, 4),
        'speed' => round($spd, 4),
        'score' => round(0.6 * $eff + 0.4 * $spd, 4),
    ];
}

/** @param float[] $scores newest-first run scores in the current-level window */
function fa_adapt(int $level, array $scores): array
{
    $count = count($scores);
    $base = ['level' => $level, 'window_count' => $count, 'mean' => null];
    if ($count < FA_WINDOW) {
        return $base + ['next' => $level, 'action' => 'hold', 'reason' => 'need_' . FA_WINDOW . '_runs'];
    }
    $recent = array_slice($scores, 0, FA_WINDOW);
    $mean = array_sum($recent) / FA_WINDOW;   // decide on the exact mean; report it rounded
    $base['mean'] = round($mean, 4);
    if ($mean >= FA_UP_THRESHOLD) {
        return $level < 4
            ? $base + ['next' => $level + 1, 'action' => 'up', 'reason' => 'mean_at_or_above_' . FA_UP_THRESHOLD]
            : $base + ['next' => $level, 'action' => 'hold', 'reason' => 'already_max_level'];
    }
    if ($mean < FA_DOWN_THRESHOLD) {
        return $level > 1
            ? $base + ['next' => $level - 1, 'action' => 'down', 'reason' => 'mean_below_' . FA_DOWN_THRESHOLD]
            : $base + ['next' => $level, 'action' => 'hold', 'reason' => 'already_min_level'];
    }
    return $base + ['next' => $level, 'action' => 'hold', 'reason' => 'in_band'];
}
