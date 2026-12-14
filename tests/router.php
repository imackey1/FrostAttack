<?php
declare(strict_types=1);
/**
 * Local browser-test router (NOT used on Codd):
 *   PHP_CLI_SERVER_WORKERS=1 php -S 127.0.0.1:8080 -t . tests/router.php
 * Serves the real api/*.php endpoints against a throw-away SQLite file instead of MySQL so the
 * whole front end can be exercised offline. Delete /tmp/frostattack_test.sqlite to start clean.
 */
require_once __DIR__ . '/support/sqlite_db.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$root = dirname(__DIR__);
$file = realpath($root . $path);

if ($file !== false && str_starts_with($file, $root . '/api/') && substr($file, -4) === '.php' && !str_contains($file, '/lib/')) {
    $dbFile = getenv('FA_TEST_DB') ?: '/tmp/frostattack_test.sqlite';
    $fresh = !is_file($dbFile);
    $db = new SqliteDb($dbFile);
    if ($fresh) {
        $db->pdo->exec(file_get_contents(__DIR__ . '/support/schema_sqlite.sql'));
        $db->pdo->exec(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', file_get_contents($root . '/sql/seed.sql')));
    }
    $GLOBALS['PUZZLE_DB_OVERRIDE'] = $db;
    chdir(dirname($file));
    require $file;
    return true;
}
return false; // static files
