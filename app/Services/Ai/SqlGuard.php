<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * The AI agent's read-only SQL. check() refuses anything but one SELECT / WITH statement that names
 * only allowed tables and columns; run() executes it on the ai_readonly connection inside a READ ONLY
 * transaction that is always rolled back, with a time limit and a row limit. A SELECT-only MySQL user
 * (AI_DB_USERNAME) is still the protection that does not depend on this parser.
 */
class SqlGuard
{
    // REPLACE() / INSERT() stay allowed: they are string functions here, a statement cannot follow the SELECT
    private const FORBIDDEN = [
        'update', 'delete', 'drop', 'alter', 'create', 'truncate', 'grant', 'revoke',
        'rename', 'call', 'do', 'handler', 'load', 'lock', 'unlock', 'set', 'prepare', 'execute', 'deallocate',
        'into', 'outfile', 'dumpfile', 'load_file', 'sleep', 'benchmark', 'get_lock', 'release_lock',
        'is_free_lock', 'is_used_lock', 'master_pos_wait', 'source_pos_wait', 'sys_exec', 'sys_eval',
        'information_schema', 'performance_schema', 'mysql', 'sys', 'database', 'schema', 'user', 'current_user',
        'session_user', 'system_user', 'version', 'connection_id', 'found_rows', 'last_insert_id', 'shutdown', 'kill',
    ];

    /** Throws RuntimeException with a message the model can act on. Returns the SQL to run. */
    public function check(string $sql, int $maxRows): string
    {
        $sql = trim($sql);
        if ($sql === '') {
            throw new RuntimeException('Empty query.');
        }
        if (str_contains($sql, '/*') || str_contains($sql, '#') || preg_match('/--(\s|$)/', $sql)) {
            throw new RuntimeException('Comments are not allowed in the query.');
        }

        $sql = rtrim($sql, "; \n\r\t");
        if (str_contains($sql, ';')) {
            throw new RuntimeException('Only one statement is allowed.');
        }
        if (! preg_match('/^\s*(select|with)\b/i', $sql)) {
            throw new RuntimeException('Only SELECT (or WITH ... SELECT) queries are allowed.');
        }

        $words = $this->identifiers($sql);
        foreach (self::FORBIDDEN as $word) {
            if (isset($words[$word])) {
                throw new RuntimeException("The keyword / function \"$word\" is not allowed.");
            }
        }
        $database = strtolower((string) DB::connection($this->connection())->getDatabaseName());
        if ($database !== '' && isset($words[$database])) {
            throw new RuntimeException('Do not name the database; use the table names only.');
        }
        // "SELECT *", "SELECT t.*", ", t.*" — but not COUNT(*) or a multiplication
        if (preg_match('/(\bselect\s+(distinct\s+)?|,\s*)`?(\w+`?\.)?\*\s*(,|\bfrom\b|$)/i', str_replace('`', '', $this->withoutStrings($sql)))) {
            throw new RuntimeException('SELECT * is not allowed: name the columns you need.');
        }

        // tables: every word that is a table of this database must be an allowed one
        $blocked = Blocklist::make();
        $referenced = [];
        foreach ($this->allTables() as $table) {
            if (isset($words[$table])) {
                if ($blocked->tableBlocked($table)) {
                    throw new RuntimeException("The table $table is not available to the assistant.");
                }
                $referenced[] = $table;
            }
        }
        if ($referenced === []) {
            throw new RuntimeException('The query reads no known table.');
        }

        // columns: no blocked column of a referenced table may appear anywhere
        foreach ($referenced as $table) {
            foreach ($this->columnsOf($table) as $column) {
                if (isset($words[$column]) && $blocked->columnBlocked($table, $column)) {
                    throw new RuntimeException("The column $table.$column is not available to the assistant (privacy policy).");
                }
            }
        }

        return $this->limited($sql, $maxRows + 1);
    }

    /**
     * @return array{columns: array<string>, rows: array<int, array<int, mixed>>, truncated: bool}
     */
    public function run(string $sql, int $maxRows): array
    {
        $sql = $this->check($sql, $maxRows);
        $connection = DB::connection($this->connection());
        $mysql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);

        try {
            if ($mysql) {
                $timeout = (int) config('ai.limits.query_timeout_ms');
                $connection->unprepared($connection->getDriverName() === 'mariadb'
                    ? 'SET SESSION max_statement_time = '.max(1, intdiv($timeout, 1000))
                    : 'SET SESSION max_execution_time = '.$timeout);
                $connection->unprepared('START TRANSACTION READ ONLY');
            }

            $rows = $connection->select($sql);
        } catch (Throwable $e) {
            throw new RuntimeException('The query failed: '.$this->shortError($e->getMessage()));
        } finally {
            if ($mysql) {
                try {
                    $connection->unprepared('ROLLBACK');
                } catch (Throwable) {
                }
            }
        }

        $columns = $rows !== [] ? array_keys((array) $rows[0]) : [];
        $truncated = count($rows) > $maxRows;
        $out = [];
        foreach (array_slice($rows, 0, $maxRows) as $row) {
            $out[] = array_values((array) $row);
        }

        return ['columns' => $columns, 'rows' => $out, 'truncated' => $truncated];
    }

    public function connection(): string
    {
        $name = (string) config('ai.readonly_connection');

        return config("database.connections.$name") !== null ? $name : (string) config('database.default');
    }

    /** Lower-case words of the query outside quoted strings, backticks removed. @return array<string, true> */
    private function identifiers(string $sql): array
    {
        $plain = str_replace('`', '', $this->withoutStrings($sql));
        preg_match_all('/[a-z_][a-z0-9_$]*/i', $plain, $m);

        return array_fill_keys(array_map('strtolower', $m[0]), true);
    }

    private function withoutStrings(string $sql): string
    {
        return preg_replace(["/'(?:[^'\\\\]|\\\\.|'')*'/s", '/"(?:[^"\\\\]|\\\\.|"")*"/s'], "''", $sql) ?? $sql;
    }

    /** Keep the query's own trailing LIMIT when smaller, else end it with LIMIT $rows. */
    private function limited(string $sql, int $rows): string
    {
        if (preg_match('/\blimit\s+(\d+)(?:\s*,\s*(\d+))?(?:\s+offset\s+(\d+))?\s*$/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            $count = isset($m[2]) && $m[2][0] !== '' ? (int) $m[2][0] : (int) $m[1][0];
            $offset = isset($m[2]) && $m[2][0] !== '' ? (int) $m[1][0] : (isset($m[3]) ? (int) $m[3][0] : 0);

            return substr($sql, 0, $m[0][1]).'LIMIT '.min($count, $rows).($offset > 0 ? ' OFFSET '.$offset : '');
        }

        return $sql.' LIMIT '.$rows;
    }

    /** @return array<string> */
    private function allTables(): array
    {
        static $tables = null;

        return $tables ??= array_map('strtolower', array_column(
            DB::connection($this->connection())->select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'),
            't',
        ));
    }

    /** @return array<string> */
    private function columnsOf(string $table): array
    {
        static $columns = [];

        return $columns[$table] ??= array_map('strtolower', array_column(
            DB::connection($this->connection())->select('SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]),
            'c',
        ));
    }

    /** MySQL errors without the connection / SQL dump Laravel appends. */
    private function shortError(string $message): string
    {
        $message = preg_replace('/\s*\(Connection: .*$/s', '', $message) ?? $message;
        $message = preg_replace('/^SQLSTATE\[\w+\]:\s*/', '', $message) ?? $message;

        return mb_substr($message, 0, 400);
    }
}
