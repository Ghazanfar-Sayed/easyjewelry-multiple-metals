<?php

namespace App\Services\Ai;

use App\Services\ChangeLog;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The AI agent never changes the books. Every tool runs inside run():
 *
 *  - a read-only tool: any statement that would write (INSERT / UPDATE / DELETE / DDL ...) is refused
 *    before it reaches the database, and the transaction around the tool is always rolled back, so
 *    not even a cache row a report might write survives;
 *  - a tool that records the assistant's own output (a report, a draft for a person to approve):
 *    writes are allowed to the assistant's own tbl_ai_* tables only; any other write is refused;
 *  - a tool that does something that is not money (create_reminder) may also INSERT into the tables it
 *    names ($insertInto) — a plain insert only, never an update or delete of company data.
 *
 * Temporary tables stay allowed (they are not data).
 */
class ReadOnlyGuard
{
    /** null = not guarding, false = no writes at all, true = own tbl_ai_* tables only */
    private static ?bool $ownTables = null;

    /** @var array<int, string> tables the running tool may also insert into */
    private static array $insertInto = [];

    /** spl_object_id of the connection the check is attached to */
    private static ?int $registered = null;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  array<int, string>  $insertInto  (own-tables mode) other tables the tool may insert into
     * @return T
     */
    public static function run(callable $callback, bool $ownTablesOnly = false, array $insertInto = []): mixed
    {
        self::register();
        // FTA plan F17: what was changed before the tool runs is logged now — not refused as the tool's
        // write, nor lost with the tool's rolled-back transaction
        ChangeLog::flush();

        if ($ownTablesOnly) {
            self::$ownTables = true;
            self::$insertInto = $insertInto;
            try {
                return $callback();
            } finally {
                self::$ownTables = null;
                self::$insertInto = [];
            }
        }

        $connection = DB::connection();
        $connection->beginTransaction();
        self::$ownTables = false;

        try {
            return $callback();
        } finally {
            self::$ownTables = null;
            $connection->rollBack();
        }
    }

    public static function isWrite(string $sql): bool
    {
        $sql = ltrim($sql, " \t\n\r(");

        return (bool) preg_match('/^(insert|update|delete|replace|alter|drop|truncate|rename|grant|revoke|lock|unlock|call|load|handler|create(?!\s+temporary))\b/i', $sql);
    }

    /** A plain INSERT / UPDATE / DELETE of one of the assistant's own tables (tbl_ai_draft, tbl_ai_report, tbl_ai_audit ...). */
    public static function isOwnTableWrite(string $sql): bool
    {
        return (bool) preg_match('/^\s*(insert\s+(ignore\s+)?into|update|delete\s+from|replace\s+into)\s+`?tbl_ai_\w+`?(\s|\(|$)/i', $sql);
    }

    /** A plain INSERT into one of the named tables (no UPDATE / DELETE / REPLACE). */
    public static function isInsertInto(string $sql, array $tables): bool
    {
        return $tables !== [] && preg_match('/^\s*insert\s+into\s+`?(\w+)`?(\s|\(|$)/i', $sql, $m) === 1 && in_array(strtolower($m[1]), array_map('strtolower', $tables), true);
    }

    private static function register(): void
    {
        // once per connection object: a new connection (a reconnect, a new application in a test)
        // must get the check again, or a tool would run unguarded
        $connection = DB::connection();
        if (self::$registered === spl_object_id($connection)) {
            return;
        }
        self::$registered = spl_object_id($connection);

        $connection->beforeExecuting(function (string $query) {
            if (self::$ownTables === null || ! self::isWrite($query)
                || (self::$ownTables && (self::isOwnTableWrite($query) || self::isInsertInto($query, self::$insertInto)))) {
                return;
            }

            throw new RuntimeException('Refused: the AI assistant is read-only and may not change data ('.strtok(trim($query), ' ').' statement blocked).');
        });
    }
}
