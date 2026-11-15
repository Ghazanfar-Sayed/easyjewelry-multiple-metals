<?php

namespace App\Services;

use App\Support\Legacy;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The system audit log (FTA plan F17; the FTA's "audit trail: who, when, before and after"): every change
 * to the company settings, parties (TRN, country, tax details), branches, users, roles and permissions,
 * VAT codes, currencies and rates, accounts and VAT returns, plus logins, logouts, failed logins and the
 * FTA files handed out — kept in tbl_change_log.
 *
 * Changes are caught at the database connection, not in each save path: an INSERT / UPDATE / DELETE on a
 * watched table, from the classic pages, the panel, the console or anywhere else, reads the rows it
 * touches before it runs (DB::beforeExecuting) and again after (DB::listen), and the difference is
 * written in the same connection — inside the save's transaction when there is one, so a log that
 * cannot be written rolls the change back. Secrets (passwords, keys, 2FA secrets) are never written:
 * only "changed". Columns that move by themselves (the live gold rate, a user's last activity) are left
 * out, and an update that changes nothing else leaves no row.
 *
 * The documents (invoices, bills, journals, ...) keep their own audit logs (App\Services\AuditTrail).
 */
class ChangeLog
{
    /** table => [area, primary key, label column(s)] */
    public const WATCHED = [
        'tbl_config' => ['Settings', 'id', ['company_name']],
        'tbl_party' => ['Party', 'id', ['party_name']],
        'tbl_branch' => ['Branch', 'id', ['name', 'branch_name']],
        'tbl_user' => ['User', 'userid', ['username', 'useremail']],
        'tbl_role' => ['Role', 'id', ['name']],
        'tbl_vat_code' => ['VAT code', 'id', ['code', 'name']],
        'tbl_currency' => ['Currency', 'id', ['currency_abbreviation']],
        'tbl_account' => ['Account', 'id', ['name']],
        'tbl_vat_return' => ['VAT return', 'id', ['period_from']],
    ];

    /** Columns that change by themselves and are not logged (table => columns). */
    public const IGNORED = [
        'tbl_config' => ['metal_rate', 'actual_metal_rate'],
        'tbl_user' => ['last_activity', 'ipv4', 'remember_token', 'color', 'notes', 'info', 'dppicid', 'password_changed_at'],
        'tbl_vat_return' => ['updated_at', 'created_at'],
    ];

    /** A column whose value is a secret: only "changed" is logged. */
    public const SECRET = '/password|secret|token|recovery_codes|api_key|_key$/i';

    /** The areas of the log that are not table changes. */
    public const EVENTS = ['Login', 'File', 'Backup'];

    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Login', 'Logout', 'Failed login', 'Exported', 'Uploaded', 'Restored'];

    /** @var list<array{sql: string, table: string, op: string, before: array<string, array>, connection: Connection}> */
    private static array $pending = [];

    /** @var list<array<string, mixed>> statements that ran and wait for flush() */
    private static array $queue = [];

    private static bool $busy = false;

    private static ?bool $ready = null;

    /** Hook the connection (AppServiceProvider::boot). */
    public static function register(): void
    {
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection) {
            self::before($sql, $bindings, $connection);
        });
        DB::listen(function (QueryExecuted $event) {
            self::after($event);
        });
        Event::listen(TransactionCommitting::class, fn () => self::flush());
        Event::listen(TransactionRolledBack::class, fn () => self::discard());
        app()->terminating(fn () => self::flush());
    }

    /**
     * Run without logging row changes (FTA plan F20: a restore replays every row of a backup — the restore
     * itself is logged once, by BackupService).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function quietly(callable $callback): mixed
    {
        self::flush();
        $busy = self::$busy;
        self::$busy = true;
        try {
            return $callback();
        } finally {
            self::$busy = $busy;
            self::$pending = [];
        }
    }

    /** Forget whether the log table exists (tests, migrations). */
    public static function reset(): void
    {
        self::$ready = null;
        self::$pending = [];
        self::$queue = [];
        self::$busy = false;
    }

    // ------------------------------------------------------------------ catching changes

    private static function before(string $sql, array $bindings, Connection $connection): void
    {
        self::flush(); // what ran before this statement is logged before it runs
        if (self::$busy || ! preg_match('/^\s*(insert|update|delete)\b/i', $sql)) {
            return;
        }
        if (! preg_match('/^\s*(insert(?:\s+ignore)?\s+into|update|delete\s+from)\s+`?(tbl_\w+)`?/i', $sql, $m)) {
            return;
        }
        $table = strtolower($m[2]);
        if (! isset(self::WATCHED[$table]) || ! self::ready($connection)) {
            return;
        }
        $op = strtolower(substr(ltrim($sql), 0, 6));

        self::$busy = true;
        try {
            $before = [];
            if ($op === 'update' || $op === 'delete') {
                $where = self::whereOf($sql, $op, $bindings);
                if ($where === null) {
                    return; // only columns that move by themselves
                }
                [$clause, $whereBindings] = $where;
                $before = self::keyed($table, $connection->select('select * from `'.$table.'`'.$clause, $whereBindings));
            }
            self::$pending = array_slice(self::$pending, -20); // a statement that failed never comes back
            self::$pending[] = ['sql' => $sql, 'table' => $table, 'op' => $op, 'before' => $before, 'connection' => $connection, 'bindings' => $bindings,
                'lastId' => $op === 'insert' ? (string) $connection->getPdo()->lastInsertId() : null];
        } catch (Throwable $e) {
            Log::warning('Change log could not read '.$table.' before a change: '.$e->getMessage());
        } finally {
            self::$busy = false;
        }
    }

    /**
     * The WHERE (and ORDER BY / LIMIT) of an update / delete with its bindings, or null for an update
     * that only sets ignored columns.
     *
     * @return array{0: string, 1: array}|null
     */
    private static function whereOf(string $sql, string $op, array $bindings): ?array
    {
        $at = stripos($sql, ' where ');
        $head = $at === false ? $sql : substr($sql, 0, $at);
        $clause = $at === false ? '' : substr($sql, $at);

        if ($op === 'update' && preg_match('/^\s*update\s+`?(tbl_\w+)`?/i', $sql, $t)) {
            $table = strtolower($t[1]);
            preg_match_all('/`(\w+)`\s*=/', substr($head, (int) stripos($head, ' set ')), $set);
            $columns = $set[1] ?? [];
            if ($columns !== [] && array_diff($columns, self::IGNORED[$table] ?? []) === []) {
                return null;
            }

            return [$clause, array_slice(array_values($bindings), substr_count($head, '?'))];
        }

        return [$clause, array_values($bindings)];
    }

    /**
     * A watched statement ran: note it. No query may run here — the caller may still read the
     * connection's lastInsertId() (insertGetId()), which any statement would reset — so the rows are
     * read and the log written by flush(), just before the next statement, before a commit, or at
     * the end of the request.
     */
    private static function after(QueryExecuted $event): void
    {
        if (self::$busy || self::$pending === []) {
            return;
        }
        foreach (self::$pending as $i => $pending) {
            if ($pending['sql'] === $event->sql) {
                array_splice(self::$pending, $i, 1);
                $pending['insertId'] = $pending['op'] === 'insert' ? (string) $event->connection->getPdo()->lastInsertId() : null;
                self::$queue[] = $pending;

                return;
            }
        }
    }

    /** Write the log of the statements that ran (see after()). */
    public static function flush(): void
    {
        if (self::$busy || self::$queue === []) {
            return;
        }
        self::$busy = true;
        try {
            while (($done = array_shift(self::$queue)) !== null) {
                self::log($done);
            }
        } finally {
            self::$busy = false;
        }
    }

    /** Forget what was noted but not yet written: the transaction it ran in was rolled back. */
    public static function discard(): void
    {
        self::$queue = [];
        self::$pending = [];
    }

    private static function log(array $done): void
    {
        [$table, $op, $before, $connection] = [$done['table'], $done['op'], $done['before'], $done['connection']];
        $key = self::WATCHED[$table][1];

        $after = [];
        if ($op === 'insert') {
            $rows = self::insertedRows($done['sql'], $done['bindings']);
            // an explicit key (legacy tables that number their own rows) wins; otherwise the id the
            // insert generated, when it generated one
            $given = $rows === 1 ? self::insertedKey($done['sql'], $done['bindings'], $key) : null;
            if ($given !== null) {
                $after = self::keyed($table, $connection->table($table)->where($key, $given)->get()->all());
            } elseif (($id = (int) $done['insertId']) > 0 && (string) $id !== $done['lastId']) {
                $after = self::keyed($table, $connection->table($table)->whereBetween($key, [$id, $id + max(1, $rows) - 1])->get()->all());
            }
        } elseif ($op === 'update' && $before !== []) {
            $after = self::keyed($table, $connection->table($table)->whereIn($key, array_keys($before))->get()->all());
        }

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            self::write($connection, $table, (string) $id, $before[$id] ?? null, $after[$id] ?? null);
        }
    }

    /** How many rows an INSERT carries (its bindings / its columns). */
    private static function insertedRows(string $sql, array $bindings): int
    {
        if (! preg_match('/\(([^)]*)\)\s*values/i', $sql, $m)) {
            return 1;
        }
        $columns = max(1, substr_count($m[1], ',') + 1);

        return max(1, intdiv(count($bindings), $columns));
    }

    /** The key value an explicit-id INSERT gives, or null. */
    private static function insertedKey(string $sql, array $bindings, string $key): mixed
    {
        if (! preg_match('/\(([^)]*)\)\s*values/i', $sql, $m)) {
            return null;
        }
        $columns = array_map(fn ($c) => trim($c, ' `'), explode(',', $m[1]));
        $at = array_search($key, $columns, true);

        return $at === false ? null : (array_values($bindings)[$at] ?? null);
    }

    /** @return array<string, array<string, mixed>> rows by primary key */
    private static function keyed(string $table, array $rows): array
    {
        $key = self::WATCHED[$table][1];
        $out = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            if (isset($row[$key])) {
                $out[(string) $row[$key]] = $row;
            }
        }

        return $out;
    }

    /** One row's change: Added / Edited / Deleted with its field changes (nothing when nothing changed). */
    private static function write(Connection $connection, string $table, string $id, ?array $before, ?array $after): void
    {
        [$area, , $labels] = self::WATCHED[$table];
        $action = $before === null ? 'Added' : ($after === null ? 'Deleted' : 'Edited');
        $ignored = self::IGNORED[$table] ?? [];

        $changes = [];
        foreach (array_keys(($after ?? []) + ($before ?? [])) as $column) {
            if (in_array($column, $ignored, true)) {
                continue;
            }
            $old = $before[$column] ?? null;
            $new = $after[$column] ?? null;
            if ($action === 'Edited' && (string) $old === (string) $new) {
                continue;
            }
            if ($action !== 'Edited' && ($action === 'Added' ? $new : $old) === null) {
                continue;
            }
            $secret = (bool) preg_match(self::SECRET, $column);
            if ($column === 'allowedurls' && $action === 'Edited') {
                // a role's pages: what was added and removed, not two long lists
                $was = array_filter(explode(',', (string) $old));
                $now = array_filter(explode(',', (string) $new));
                $changes[] = ['field' => 'pages', 'before' => implode(' ', array_map(fn ($p) => '−'.$p, array_diff($was, $now))), 'after' => implode(' ', array_map(fn ($p) => '+'.$p, array_diff($now, $was)))];

                continue;
            }
            $changes[] = [
                'field' => $column,
                'before' => $action === 'Added' ? null : ($secret ? '•••' : self::text($old)),
                'after' => $action === 'Deleted' ? null : ($secret ? ($action === 'Edited' ? 'changed' : '•••') : self::text($new)),
            ];
        }
        if ($action === 'Edited' && $changes === []) {
            return;
        }

        $row = $after ?? $before;
        $label = '';
        foreach ($labels as $column) {
            if (trim((string) ($row[$column] ?? '')) !== '') {
                $label = trim((string) $row[$column]);
                break;
            }
        }
        if ($table === 'tbl_vat_return') {
            $label = ($row['period_from'] ?? '').' – '.($row['period_to'] ?? '').' ('.($row['status'] ?? '').')';
        }

        $connection->table('tbl_change_log')->insert(self::row($area, $action, $table, $id, $label, $changes));
    }

    // ------------------------------------------------------------------ other events

    /** A login, logout or failed login (Login / Logout / Failed login). */
    public static function login(string $action, ?int $userId, string $who): void
    {
        // a console command signing in (php artisan ej:smoke renders every page as a user) is not a
        // person signing in: it would fill the log with one Login per page
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        self::event('Login', $action, $userId ? (string) $userId : '', $who, [], $userId);
    }

    /** A file handed out (the FTA Audit File, the VAT return file). */
    public static function exported(string $what, string $name, string $hash = ''): void
    {
        self::event('File', 'Exported', '', $what.': '.$name, $hash !== '' ? [['field' => 'sha256', 'before' => null, 'after' => $hash]] : []);
    }

    /**
     * A backup uploaded or restored (BackupService::import() / restore()): who, when, which file. The
     * details are shown as they are — a backup key is never among them.
     *
     * @param  array<string, scalar>  $details
     */
    public static function backup(string $action, string $file, array $details = []): void
    {
        $changes = [];
        foreach ($details as $field => $value) {
            $changes[] = ['field' => $field, 'before' => null, 'after' => (string) $value];
        }
        self::event('Backup', $action, '', $file, $changes);
    }

    private static function event(string $area, string $action, string $id, string $label, array $changes, ?int $userId = null): void
    {
        try {
            if (! self::ready(DB::connection())) {
                return;
            }
            self::$busy = true;
            DB::table('tbl_change_log')->insert(self::row($area, $action, null, $id, $label, $changes, $userId));
        } catch (Throwable $e) {
            Log::error('Change log failed: '.$e->getMessage());
        } finally {
            self::$busy = false;
        }
    }

    /** @return array<string, mixed> */
    private static function row(string $area, string $action, ?string $table, string $id, string $label, array $changes, ?int $userId = null): array
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return [
            'event_at' => date('Y-m-d H:i:s'),
            'user_id' => $userId ?? self::userId(),
            'ip' => $request?->ip(),
            'area' => $area,
            'action' => $action,
            'table_name' => $table,
            'record_id' => mb_substr($id, 0, 50),
            'label' => mb_substr($label, 0, 255),
            'summary' => mb_substr(self::summary($action, $changes), 0, 1000),
            'changes_json' => json_encode($changes, JSON_UNESCAPED_UNICODE),
            'via' => app()->runningInConsole() && ! app()->runningUnitTests() ? 'console' : (str_contains((string) $request?->path(), 'livewire') || str_starts_with((string) $request?->path(), 'admin') ? 'panel' : 'classic'),
        ];
    }

    private static function userId(): int
    {
        try {
            return (int) (Auth::id() ?? Legacy::userId());
        } catch (Throwable) {
            return 0;
        }
    }

    public static function summary(string $action, array $changes): string
    {
        if ($changes === []) {
            return $action;
        }
        $parts = [];
        foreach ($changes as $c) {
            $parts[] = match (true) {
                $c['before'] === null => $c['field'].': '.$c['after'],
                $c['after'] === null => $c['field'].': '.$c['before'],
                default => $c['field'].': '.($c['before'] === '' ? '(blank)' : $c['before']).' → '.($c['after'] === '' ? '(blank)' : $c['after']),
            };
        }

        return implode('; ', $parts);
    }

    private static function text(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : json_encode($value);

        return mb_strlen($text) > 200 ? mb_substr($text, 0, 200).'…' : $text;
    }

    private static function ready(Connection $connection): bool
    {
        if (self::$ready === null) {
            $busy = self::$busy;
            self::$busy = true;
            try {
                self::$ready = $connection->getSchemaBuilder()->hasTable('tbl_change_log');
            } catch (Throwable) {
                self::$ready = false;
            } finally {
                self::$busy = $busy;
            }
        }

        return self::$ready;
    }

    // ------------------------------------------------------------------ reading the log

    /**
     * The log of a period, newest first.
     *
     * @param  array{area?: ?string, action?: ?string, user?: int|string|null, search?: ?string}  $filters
     */
    public static function query(string $from, string $to, array $filters = []): Builder
    {
        $area = (string) ($filters['area'] ?? '');
        $action = in_array($filters['action'] ?? null, self::ACTIONS, true) ? $filters['action'] : null;
        $user = (int) ($filters['user'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));

        return DB::table('tbl_change_log as c')
            ->leftJoin('tbl_user as u', 'u.userid', '=', 'c.user_id')
            ->whereBetween('c.event_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($area !== '', fn ($q) => $q->where('c.area', $area))
            ->when($action, fn ($q) => $q->where('c.action', $action))
            ->when($user > 0, fn ($q) => $q->where('c.user_id', $user))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('c.label', 'like', '%'.$search.'%')->orWhere('c.summary', 'like', '%'.$search.'%')))
            ->orderByDesc('c.event_at')->orderByDesc('c.id')
            ->select(['c.*', 'u.username']);
    }

    /** @return list<string> the areas, for the filter */
    public static function areas(): array
    {
        return [...array_values(array_unique(array_map(fn ($w) => $w[0], self::WATCHED))), ...self::EVENTS];
    }

    /** The log as CSV text (for auditors). */
    public static function csv(iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Time', 'User', 'IP', 'Via', 'Area', 'Action', 'Record', 'Changes']);
        foreach ($rows as $r) {
            fputcsv($out, [$r->event_at, $r->username ?? ($r->user_id ?: 'system'), $r->ip, $r->via, $r->area, $r->action, trim($r->label.($r->record_id !== '' && $r->record_id !== null ? ' #'.$r->record_id : '')), $r->summary]);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
