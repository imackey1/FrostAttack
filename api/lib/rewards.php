<?php
declare(strict_types=1);
/** Pure reward rules: which gifts a completed run qualifies for. */

/**
 * @param array $run  ['assisted'=>bool,'mode'=>string,'size'=>int,'difficulty'=>int,'efficiency'=>float,'speed'=>float]
 * @param array $ctx  ['unassisted_modes'=>string[] modes already completed unassisted BEFORE this run,
 *                     'completed_before'=>int completed runs (any) BEFORE this run]
 * @return string[] gift codes this run qualifies for (duplicates are blocked by the DB unique key)
 */
function fa_qualifying_gifts(array $run, array $ctx): array
{
    $codes = [];
    if (($ctx['completed_before'] ?? 0) === 0) { $codes[] = 'first_thaw'; }
    if ($run['assisted']) { return $codes; }
    if ($run['size'] >= 6) { $codes[] = 'frostbreaker'; }
    if ($run['size'] >= 8) { $codes[] = 'big_board_hero'; }
    if ($run['speed'] >= 1.0) { $codes[] = 'speed_sleigh'; }
    if ($run['efficiency'] >= 0.6) { $codes[] = 'sharp_scout'; }
    if ($run['mode'] === 'jackfrost' && $run['difficulty'] >= 3) { $codes[] = 'frost_kings_bane'; }
    $modes = array_unique(array_merge($ctx['unassisted_modes'] ?? [], [$run['mode']]));
    if (count(array_intersect($modes, FA_MODES)) === count(FA_MODES)) { $codes[] = 'three_fronts'; }
    return $codes;
}

/** Magic earned by a completed run: [kind => amount]. Only unassisted runs earn magic. */
function fa_magic_earned(bool $assisted, float $score): array
{
    if ($assisted) { return []; }
    $earn = ['hint' => 1];
    if ($score >= 0.8) { $earn['preview'] = 1; }
    return $earn;
}

const FA_MAGIC_CAP = 9;
