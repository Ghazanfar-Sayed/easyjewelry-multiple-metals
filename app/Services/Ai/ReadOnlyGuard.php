<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The AI agent never changes the books: every data tool runs inside run(), where a statement that
 * would write (INSERT / UPDATE / DELETE / DDL ...) is refused before it reaches the database, and the
 * transaction around the tool is always rolled back, so not even a cache row a report might write
 * survives. Temporary tables stay allowed (they are not data).
 */
class ReadOnlyGuard
{
    private static bool $active = false;

    private static bool $registered = false;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        self::register();
        $connection = DB::connection();
        $connection->beginTransaction();
        self::$active = true;

        try {
            return $callback();
        } finally {
            self::$active = false;
            $connection->rollBack();
        }
    }

    public static function isWrite(string $sql): bool
    {
        $sql = ltrim($sql, " \t\n\r(");

        return (bool) preg_match('/^(insert|update|delete|replace|alter|drop|truncate|rename|grant|revoke|lock|unlock|call|load|handler|create(?!\s+temporary))\b/i', $sql);
    }

    private static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        DB::connection()->beforeExecuting(function (string $query) {
            if (self::$active && self::isWrite($query)) {
                throw new RuntimeException('Refused: the AI assistant is read-only and may not change data ('.strtok(trim($query), ' ').' statement blocked).');
            }
        });
    }
}
