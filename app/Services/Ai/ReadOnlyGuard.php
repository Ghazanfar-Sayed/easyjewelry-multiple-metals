<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The AI agent never changes the books. Every tool runs inside run():
 *
 *  - a read-only tool: any statement that would write (INSERT / UPDATE / DELETE / DDL ...) is refused
 *    before it reaches the database, and the transaction around the tool is always rolled back, so
 *    not even a cache row a report might write survives;
 *  - a tool that records the assistant's own output (a report, a draft for a person to approve):
 *    writes are allowed to the assistant's own tbl_ai_* tables only; any other write is refused.
 *
 * Temporary tables stay allowed (they are not data).
 */
class ReadOnlyGuard
{
    /** null = not guarding, false = no writes at all, true = own tbl_ai_* tables only */
    private static ?bool $ownTables = null;

    private static bool $registered = false;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback, bool $ownTablesOnly = false): mixed
    {
        self::register();

        if ($ownTablesOnly) {
            self::$ownTables = true;
            try {
                return $callback();
            } finally {
                self::$ownTables = null;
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

    private static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        DB::connection()->beforeExecuting(function (string $query) {
            if (self::$ownTables === null || ! self::isWrite($query) || (self::$ownTables && self::isOwnTableWrite($query))) {
                return;
            }

            throw new RuntimeException('Refused: the AI assistant is read-only and may not change data ('.strtok(trim($query), ' ').' statement blocked).');
        });
    }
}
