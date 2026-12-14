<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

/** Raised for unique-key violations so callers can turn them into a 409. */
class DbConstraintException extends RuntimeException {}
/** Raised when the database cannot be reached (real outage or the app-scoped simulation). */
class DbUnavailableException extends RuntimeException {}

/**
 * Thin prepared-statement wrapper around mysqli. Every query goes through
 * prepare()/bind_param()/execute(); values are never concatenated into SQL.
 */
final class Db
{
    public function __construct(private mysqli $m) {}

    public static function connect(): Db
    {
        $c = puzzle_config();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $m = mysqli_init();
            $m->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);
            if (defined('MYSQLI_OPT_READ_TIMEOUT')) { $m->options(MYSQLI_OPT_READ_TIMEOUT, 8); }
            $m->real_connect($c['host'], $c['user'], $c['pass'], $c['name'], $c['port']);
            $m->set_charset('utf8mb4');
        } catch (mysqli_sql_exception $e) {
            error_log('DB connect failed: ' . $e->getCode());
            throw new DbUnavailableException('Database connection failed');
        }
        return new Db($m);
    }

    private function run(string $sql, array $params): mysqli_stmt
    {
        try {
            $st = $this->m->prepare($sql);
            if ($params) {
                $st->bind_param(str_repeat('s', count($params)), ...$params);
            }
            $st->execute();
            return $st;
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) { throw new DbConstraintException('Duplicate key'); }
            if (in_array($e->getCode(), [2006, 2013, 2002, 2003], true)) {
                throw new DbUnavailableException('Database connection lost');
            }
            throw $e;
        }
    }

    public function rows(string $sql, array $params = []): array
    {
        $st = $this->run($sql, $params);
        $res = $st->get_result();
        $out = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $st->close();
        return $out;
    }

    public function row(string $sql, array $params = []): ?array
    {
        $r = $this->rows($sql, $params);
        return $r[0] ?? null;
    }

    public function value(string $sql, array $params = [])
    {
        $r = $this->row($sql, $params);
        return $r === null ? null : array_values($r)[0];
    }

    /** Returns affected rows. */
    public function exec(string $sql, array $params = []): int
    {
        $st = $this->run($sql, $params);
        $n = $st->affected_rows;
        $st->close();
        return (int)$n;
    }

    /** Returns the auto-increment id of the inserted row. */
    public function insert(string $sql, array $params = []): int
    {
        $st = $this->run($sql, $params);
        $id = $st->insert_id;
        $st->close();
        return (int)$id;
    }

    public function begin(): void { $this->m->begin_transaction(); }
    public function commit(): void { $this->m->commit(); }
    public function rollback(): void { try { $this->m->rollback(); } catch (Throwable $e) {} }

    /** Run $fn inside a transaction; roll back on any exception. */
    public function tx(callable $fn)
    {
        $this->begin();
        try {
            $r = $fn($this);
            $this->commit();
            return $r;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }
}

/** Shared connection. Tests may set $GLOBALS['PUZZLE_DB_OVERRIDE'] to a test double. */
function db()
{
    static $db = null;
    // App-scoped failure drill: `touch api/.simulate_db_failure` makes every database call fail with a
    // 503 db_unavailable JSON error (the shared Codd server is never touched); delete the file to recover.
    if (is_file(__DIR__ . '/../.simulate_db_failure')) {
        throw new DbUnavailableException('Simulated database outage');
    }
    if (isset($GLOBALS['PUZZLE_DB_OVERRIDE'])) { return $GLOBALS['PUZZLE_DB_OVERRIDE']; }
    if ($db === null) { $db = Db::connect(); }
    return $db;
}
