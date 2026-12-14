<?php
declare(strict_types=1);
/**
 * Festive theme rule. Performance wins over time of day.
 *   last run score >= 0.70  -> golden      (performance_high)
 *   last run score <= 0.25  -> deepfreeze  (performance_low)
 *   otherwise by local hour: 06:00-17:59 -> daybreak, else midnight
 */
const FA_THEMES = ['daybreak', 'midnight', 'golden', 'deepfreeze'];
const FA_THEME_HIGH = 0.70;
const FA_THEME_LOW = 0.25;

function fa_festive_theme(int $hour, ?float $lastScore): array
{
    $hour = max(0, min(23, $hour));
    if ($lastScore !== null && $lastScore >= FA_THEME_HIGH) {
        return ['theme' => 'golden', 'rule' => 'performance_high'];
    }
    if ($lastScore !== null && $lastScore <= FA_THEME_LOW) {
        return ['theme' => 'deepfreeze', 'rule' => 'performance_low'];
    }
    return ($hour >= 6 && $hour < 18)
        ? ['theme' => 'daybreak', 'rule' => 'time_day']
        : ['theme' => 'midnight', 'rule' => 'time_night'];
}
