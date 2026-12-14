<?php
declare(strict_types=1);
/**
 * Database settings. Credentials are NEVER stored in source:
 *   1. environment variables PUZZLE_DB_HOST / PUZZLE_DB_PORT / PUZZLE_DB_NAME / PUZZLE_DB_USER / PUZZLE_DB_PASS, or
 *   2. api/config.local.php (git-ignored; copy api/config.sample.php).
 * Environment variables win over the file.
 */
function puzzle_config(): array
{
    static $cfg = null;
    if ($cfg !== null) { return $cfg; }
    $cfg = ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''];
    $local = __DIR__ . '/../config.local.php';
    if (is_file($local)) {
        $l = require $local;
        if (is_array($l)) { $cfg = array_merge($cfg, $l); }
    }
    $map = ['host' => 'PUZZLE_DB_HOST', 'port' => 'PUZZLE_DB_PORT', 'name' => 'PUZZLE_DB_NAME', 'user' => 'PUZZLE_DB_USER', 'pass' => 'PUZZLE_DB_PASS'];
    foreach ($map as $key => $env) {
        $v = getenv($env);
        if ($v !== false && $v !== '') { $cfg[$key] = $v; }
    }
    $cfg['port'] = (int)$cfg['port'];
    return $cfg;
}
