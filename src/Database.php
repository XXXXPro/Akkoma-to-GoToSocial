<?php

declare(strict_types=1);

namespace Akkoma2Gts;

use PDO;
use PDOException;

/**
 * Thin PDO wrapper with a few conveniences used all over the converter.
 */
final class Database
{
    public PDO $pdo;
    public string $label;

    /** @var array<string,\PDOStatement> cached native prepared statements keyed by SQL */
    private array $statementCache = [];

    public function __construct(string $dsn, string $label)
    {
        $this->label = $label;
        $this->pdo = self::connect($dsn);
    }

    public static function connect(string $dsn): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        // Accept a PostgreSQL URI (postgres://user:pass@host:port/db), PDO-style
        // DSN (pgsql:host=...;dbname=...) or libpq keyword string
        // (host=... dbname=... user=... password=...).
        if (preg_match('#^postgres(?:ql)?://#i', $dsn)) {
            $parts = parse_url($dsn);
            if ($parts === false) {
                throw new \RuntimeException("Unparseable database DSN: $dsn");
            }
            $pdoDsn = sprintf(
                'pgsql:host=%s;port=%s;dbname=%s',
                $parts['host'] ?? 'localhost',
                $parts['port'] ?? 5432,
                ltrim($parts['path'] ?? '', '/')
            );
            $pdo = new PDO($pdoDsn, urldecode($parts['user'] ?? ''), urldecode($parts['pass'] ?? ''), $options);
        } elseif (preg_match('#^[a-z]+:#i', $dsn)) {
            // Full PDO DSN such as pgsql:host=...;dbname=...
            $pdo = new PDO($dsn, null, null, $options);
        } elseif (str_contains($dsn, '=')) {
            // libpq keyword format: "host=127.0.0.1 dbname=gts user=gts password=x"
            $pdo = new PDO('pgsql:' . str_replace(' ', ';', $dsn), null, null, $options);
        } else {
            $pdo = new PDO($dsn, null, null, $options);
        }
        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }

    /** Return a reusable prepared statement for repeated row/query shapes. */
    private function statement(string $sql): \PDOStatement
    {
        if (!isset($this->statementCache[$sql])) {
            $this->statementCache[$sql] = $this->pdo->prepare($sql);
        }

        return $this->statementCache[$sql];
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $stmt = $this->statement($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        $stmt->closeCursor();

        return $row === false ? null : $row;
    }

    /** @return list<array> */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->statement($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();

        return $rows === false ? [] : $rows;
    }

    /** @return list<mixed> the first column of every row */
    public function fetchCol(string $sql, array $params = []): array
    {
        $stmt = $this->statement($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt->closeCursor();

        return $rows === false ? [] : $rows;
    }

    public function exec(string $sql, array $params = []): int
    {
        $stmt = $this->statement($sql);
        $stmt->execute($params);
        $affected = $stmt->rowCount();
        $stmt->closeCursor();

        return $affected;
    }

    public function count(string $sql, array $params = []): int
    {
        $stmt = $this->statement($sql);
        $stmt->execute($params);
        $value = (int)$stmt->fetchColumn();
        $stmt->closeCursor();

        return $value;
    }

    public function tableExists(string $table): bool
    {
        $row = $this->fetch('SELECT to_regclass(?) AS t', ['public.' . $table]);

        return ($row['t'] ?? null) !== null;
    }

    public function columnExists(string $table, string $column): bool
    {
        $row = $this->fetch(
            'SELECT 1 AS x FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
            [$table, $column]
        );

        return $row !== null;
    }

    public function begin(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** Insert a row, returning the row count. */
    public function insert(string $table, array $row): int
    {
        // Adapt the row to the target schema (GoToSocial's columns drift between
        // releases, e.g. follows.show_reblogs/notify -> follows.flags in v0.23).
        $row = $this->fitRow($table, $this->fillDefaults($table, $row));
        $columns = array_keys($row);
        $quoted = array_map(static fn (string $c): string => '"' . $c . '"', $columns);
        $params = array_map(static fn (string $c): string => ':' . $c, $columns);
        $sql = sprintf(
            'INSERT INTO "%s" (%s) VALUES (%s)',
            $table,
            implode(', ', $quoted),
            implode(', ', $params)
        );
        $values = [];
        foreach ($row as $k => $v) {
            $values[':' . $k] = self::normalizeValue($v);
        }
        $stmt = $this->statement($sql);
        $stmt->execute($values);
        $affected = $stmt->rowCount();
        $stmt->closeCursor();

        return $affected;
    }

    /** Simple single-column lookup helper: select <col> from <table> where <key> = <value> */
    public function value(string $table, string $selectCol, string $keyCol, mixed $key): mixed
    {
        $stmt = $this->statement(sprintf('SELECT "%s" FROM "%s" WHERE "%s" = ? LIMIT 1', $selectCol, $table, $keyCol));
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        $stmt->closeCursor();

        return $value;
    }

    /** Values PDO can bind directly, converted to their string/array representations. */
    public static function normalizeValue(mixed $v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i:s.uP');
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_array($v)) {
            // Postgres array literal (text[]). Null elements allowed.
            $out = [];
            foreach ($v as $item) {
                if ($item === null) {
                    $out[] = 'NULL';
                } elseif (is_bool($item)) {
                    $out[] = $item ? 'true' : 'false';
                } else {
                    $out[] = '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string)$item) . '"';
                }
            }
            $str = '{' . implode(',', $out) . '}';

            return $str;
        }

        return $v;
    }

    public function serverVersion(): string
    {
        return (string)$this->pdo->query('SHOW server_version')->fetchColumn();
    }

    /** True when value is a PostgreSQL array literal, parse it into a PHP array. */
    public static function parsePgArray(?string $literal): array
    {
        if ($literal === null || $literal === '') {
            return [];
        }
        $literal = trim($literal);
        if (str_starts_with($literal, '{') && str_ends_with($literal, '}')) {
            $literal = substr($literal, 1, -1);
        }
        if ($literal === '') {
            return [];
        }
        $out = [];
        $len = strlen($literal);
        $cur = '';
        $inQuotes = false;
        $wasQuoted = false;
        for ($i = 0; $i < $len; $i++) {
            $ch = $literal[$i];
            if ($inQuotes) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $cur .= $literal[++$i];
                } elseif ($ch === '"') {
                    $inQuotes = false;
                    $wasQuoted = true;
                } else {
                    $cur .= $ch;
                }
                continue;
            }
            if ($ch === '"') {
                $inQuotes = true;
                $wasQuoted = true;
            } elseif ($ch === ',') {
                $out[] = self::arrayValue($cur, $wasQuoted);
                $cur = '';
                $wasQuoted = false;
            } else {
                $cur .= $ch;
            }
        }
        $out[] = self::arrayValue($cur, $wasQuoted);

        return $out;
    }

    private static function arrayValue(string $cur, bool $wasQuoted): ?string
    {
        if (!$wasQuoted && strcasecmp($cur, 'NULL') === 0) {
            return null;
        }

        return $cur;
    }

    /** @var array<string,array<string,bool>> cache of table => column => true */
    private array $columnCache = [];

    /** Forget cached schema and statements after DDL. */
    public function forgetSchema(): void
    {
        $this->columnCache = [];
        $this->statementCache = [];
    }

    /** @return list<string> real column names of a table (cached, empty when table is missing) */
    public function columns(string $table): array
    {
        if (!isset($this->columnCache[$table])) {
            $rows = $this->fetchCol(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?',
                [$table]
            );
            $map = [];
            foreach ($rows as $name) {
                $map[(string)$name] = true;
            }
            $this->columnCache[$table] = $map;
        }

        return array_keys($this->columnCache[$table]);
    }

    public function hasColumn(string $table, string $column): bool
    {
        $this->columns($table);

        return isset($this->columnCache[$table][$column]);
    }

    /**
     * Drop keys that the target table doesn't have, and add required columns that do
     * exist but were not supplied (when their default is not usable). This is what
     * lets one converter target several GoToSocial versions, whose schemas drift
     * (eg. follows.show_reblogs+notify were replaced by follows.flags in v0.23).
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function fitRow(string $table, array $row): array
    {
        $existing = $this->columnCache[$table] ?? array_flip($this->columns($table));
        $existing = $this->columnCache[$table];
        $out = [];
        foreach ($row as $col => $value) {
            if (isset($existing[$col])) {
                $out[$col] = $value;
            }
        }

        return $out;
    }

    /**
     * Columns that exist in the table and are NOT NULL without a usable default
     * must always be supplied; we provide neutral values for known ones.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function fillDefaults(string $table, array $row): array
    {
        $this->columns($table);

        // Known NOT NULL columns without defaults in some GoToSocial versions.
        $defaults = [
            // follows / follow_requests: old schema uses these booleans, new one uses flags
            'updated_at' => $row['created_at'] ?? gmdate('Y-m-d H:i:s.uP'),
        ];

        if ($table === 'follows' || $table === 'follow_requests') {
            if (isset($this->columnCache[$table]['show_reblogs']) && !isset($row['show_reblogs'])) {
                $row['show_reblogs'] = true;
            }
            if (isset($this->columnCache[$table]['notify']) && !isset($row['notify'])) {
                $row['notify'] = false;
            }
            if (isset($this->columnCache[$table]['flags'])) {
                $flags = 0;
                if (($row['show_reblogs'] ?? true) !== false) {
                    $flags |= 2; // FollowFlagShowReblogs
                }
                if (!empty($row['notify'])) {
                    $flags |= 4; // FollowFlagNotify
                }
                $row['flags'] = $flags;
            }
        }

        foreach ($defaults as $col => $value) {
            if (isset($this->columnCache[$table][$col]) && !array_key_exists($col, $row)) {
                $row[$col] = $value;
            }
        }

        return $row;
    }
}
