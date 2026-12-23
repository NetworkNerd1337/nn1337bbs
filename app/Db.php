<?php
declare(strict_types=1);
namespace NN;

use PDO;
use PDOStatement;

/** Thin PDO wrapper. Works on MySQL (production) and SQLite (tests / local dev). */
final class Db
{
    public PDO $pdo;
    public string $driver;

    public function __construct(array $c)
    {
        $this->pdo = new PDO($c['dsn'], $c['user'] ?? null, $c['pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $this->driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($this->driver === 'sqlite') $this->pdo->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    }

    public function q(string $sql, array $p = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        $i = 1;
        foreach ($p as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : (is_null($v) ? PDO::PARAM_NULL : (is_bool($v) ? PDO::PARAM_INT : PDO::PARAM_STR));
            $st->bindValue(is_int($k) ? $i++ : $k, is_bool($v) ? (int)$v : $v, $type);
        }
        $st->execute();
        return $st;
    }

    public function all(string $sql, array $p = []): array { return $this->q($sql, $p)->fetchAll(); }
    public function one(string $sql, array $p = []): ?array { $r = $this->q($sql, $p)->fetch(); return $r === false ? null : $r; }
    public function val(string $sql, array $p = []): mixed { $r = $this->q($sql, $p)->fetch(PDO::FETCH_NUM); return $r === false ? null : $r[0]; }

    public function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $this->q("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
        return (int)$this->pdo->lastInsertId();
    }

    public function update(string $table, array $row, string $where, array $p = []): void
    {
        $set = implode(',', array_map(static fn($c) => "$c=?", array_keys($row)));
        $this->q("UPDATE $table SET $set WHERE $where", array_merge(array_values($row), $p));
    }
}
