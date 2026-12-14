<?php
declare(strict_types=1);
/**
 * TEST DOUBLE ONLY. Same public API as Db (api/lib/db.php) on top of in-memory SQLite so the
 * service layer can be unit/integration tested without a MySQL server. It translates the three
 * MySQL-isms the app uses (FOR UPDATE, NOW(), INSERT IGNORE). It is never loaded by the app.
 * Real persistence is verified against Codd MySQL (see docs/EVIDENCE.md).
 */
require_once __DIR__ . '/../../api/lib/db.php';

final class SqliteDb
{
    public PDO $pdo;
    public function __construct(string $path = ':memory:')
    {
        $this->pdo = new PDO('sqlite:' . $path);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    public static function fresh(): SqliteDb
    {
        $db = new SqliteDb();
        $db->pdo->exec(file_get_contents(__DIR__ . '/schema_sqlite.sql'));
        $seed = str_replace('INSERT IGNORE', 'INSERT OR IGNORE', file_get_contents(__DIR__ . '/../../sql/seed.sql'));
        $db->pdo->exec($seed);
        return $db;
    }

    private function translate(string $sql): string
    {
        $sql = str_replace(' FOR UPDATE', '', $sql);
        $sql = str_replace('NOW()', 'CURRENT_TIMESTAMP', $sql);
        return str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql);
    }

    private function run(string $sql, array $params): PDOStatement
    {
        try {
            $st = $this->pdo->prepare($this->translate($sql));
            foreach (array_values($params) as $i => $v) {
                $type = $v === null ? PDO::PARAM_NULL : (is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
                $st->bindValue($i + 1, $v, $type);
            }
            $st->execute();
            return $st;
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) { throw new DbConstraintException('Duplicate key'); }
            throw $e;
        }
    }

    public function rows(string $sql, array $params = []): array { return $this->run($sql, $params)->fetchAll(PDO::FETCH_ASSOC); }
    public function row(string $sql, array $params = []): ?array { $r = $this->rows($sql, $params); return $r[0] ?? null; }
    public function value(string $sql, array $params = []) { $r = $this->row($sql, $params); return $r === null ? null : array_values($r)[0]; }
    public function exec(string $sql, array $params = []): int { return $this->run($sql, $params)->rowCount(); }
    public function insert(string $sql, array $params = []): int { $this->run($sql, $params); return (int)$this->pdo->lastInsertId(); }
    public function begin(): void { $this->pdo->beginTransaction(); }
    public function commit(): void { $this->pdo->commit(); }
    public function rollback(): void { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } }
    public function tx(callable $fn)
    {
        $this->begin();
        try { $r = $fn($this); $this->commit(); return $r; }
        catch (Throwable $e) { $this->rollback(); throw $e; }
    }
}
