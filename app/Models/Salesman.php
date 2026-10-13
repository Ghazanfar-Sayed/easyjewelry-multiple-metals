<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for `tbl_salesman` (not in the legacy app): the people an invoice is made out to
 * (tbl_invoice.salesman holds the id). Same details as a user — name, e-mail, branch (0 = all) —
 * plus an Active / Inactive status, but no role or password: a salesman does not log in.
 *
 * Only active salesmen are offered on new invoices. A salesman that any document refers to (every
 * table with a `salesman` column, see usedIds()) cannot be deleted: "delete" makes it inactive
 * instead (both UIs and ajaxdelete), so the old documents keep their salesman's name.
 *
 * The legacy app stored a user id in tbl_invoice.salesman; seedFromUsers() copied those users here
 * under the same id, so old invoices still resolve. Who may see an invoice now follows its creator
 * (the logged-in user who entered it), not its salesman.
 */
class Salesman extends Model
{
    protected $table = 'tbl_salesman';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['active' => 'boolean'];

    /** @var array<int, string>|null id => name, cached for the request */
    protected static ?array $names = null;

    /** @var array<int, true>|null ids some document refers to, cached for the request */
    protected static ?array $used = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    public static function flush(): void
    {
        self::$names = null;
        self::$used = null;
    }

    /** The salesman's name, null for 0 / an id without a row (like fetchusername()). */
    public static function name(int|string|null $id): ?string
    {
        self::$names ??= DB::table('tbl_salesman')->pluck('name', 'id')->map(fn ($name) => (string) $name)->all();

        return self::$names[(int) $id] ?? null;
    }

    /**
     * Ids referred to by a document: the distinct values of every integer `salesman` column of the
     * schema (today tbl_invoice only), so a table that gains one is covered too.
     *
     * @return array<int, true>
     */
    public static function usedIds(): array
    {
        if (self::$used !== null) {
            return self::$used;
        }

        $tables = DB::table('INFORMATION_SCHEMA.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('COLUMN_NAME', 'salesman')
            ->whereIn('DATA_TYPE', ['int', 'bigint', 'mediumint', 'smallint', 'tinyint'])
            ->pluck('TABLE_NAME');

        $used = [];
        foreach ($tables as $table) {
            foreach (DB::table((string) $table)->where('salesman', '>', 0)->distinct()->pluck('salesman') as $id) {
                $used[(int) $id] = true;
            }
        }

        return self::$used = $used;
    }

    public static function isUsed(int|string|null $id): bool
    {
        return isset(self::usedIds()[(int) $id]);
    }

    /** Number of invoices made out to the salesman. */
    public static function invoiceCount(int|string|null $id): int
    {
        return DB::table('tbl_invoice')->where('salesman', (int) $id)->count();
    }

    /**
     * The "delete" of both UIs: a salesman some document refers to is made inactive, any other one
     * is deleted. Returns "inactivated" or "deleted".
     */
    public static function deleteOrDeactivate(int|string $id): string
    {
        $id = (int) $id;
        self::$used = null; // decide on the current data, not on what the list was drawn from

        if (self::isUsed($id)) {
            DB::table('tbl_salesman')->where('id', $id)->update(['active' => 0]);
            $result = 'inactivated';
        } else {
            DB::table('tbl_salesman')->where('id', $id)->delete();
            $result = 'deleted';
        }
        self::flush();

        return $result;
    }

    /**
     * Invoice "Salesman" choices as [id => name]: the active salesmen of the branch plus the
     * all-branch ones (every salesman when $branch is 0 / a sentinel). $current (the saved salesman
     * of an invoice) is always kept, even when inactive.
     *
     * @return array<int, string>
     */
    public static function options(int|string|null $branch, int|string|null $current = null): array
    {
        $query = DB::table('tbl_salesman')->where('active', 1);
        if (is_numeric($branch) && (int) $branch !== 0) {
            $query->whereIn('branch', [(int) $branch, 0]);
        }
        $options = $query->orderBy('name')->pluck('name', 'id')->map(fn ($name) => (string) $name)->all();

        if ($current && ! isset($options[(int) $current])) {
            $options[(int) $current] = self::name($current) ?? 'Salesman #'.(int) $current;
        }

        return $options;
    }

    /**
     * Pre-selected salesman of a new invoice: the active salesman of the branch whose e-mail is the
     * logged-in user's (a Salesman-role user keeps finding themself selected), otherwise none.
     */
    public static function defaultFor(int|string|null $branch): ?int
    {
        $email = strtolower(trim((string) (auth()->user()->useremail ?? '')));
        if ($email === '') {
            return null;
        }

        $id = DB::table('tbl_salesman')->where('active', 1)->where('email', $email)
            ->when(is_numeric($branch) && (int) $branch !== 0, fn ($query) => $query->whereIn('branch', [(int) $branch, 0]))
            ->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Copy the legacy salesmen out of tbl_user, keeping their ids so tbl_invoice.salesman still points
     * at the same person: every active Salesman-role (2) user, active here, and every other user an
     * invoice names as its salesman (admins, deleted users), inactive so they only label old
     * invoices. A user whose id, name or e-mail is already taken here is skipped. Returns the number
     * of rows added.
     */
    public static function seedFromUsers(): int
    {
        $referenced = DB::table('tbl_invoice')->where('salesman', '>', 0)->distinct()->pluck('salesman')->map(fn ($id) => (int) $id)->all();

        $users = DB::table('tbl_user')
            ->where(fn ($query) => $query->where(fn ($q) => $q->where('role', 2)->where('deleted', 0))->orWhereIn('userid', $referenced ?: [0]))
            ->orderBy('userid')
            ->get();

        $rows = [];
        foreach ($users as $user) {
            $email = strtolower(trim((string) $user->useremail));
            $rows[] = [
                'id' => (int) $user->userid,
                'name' => mb_substr((string) $user->username, 0, 100),
                'email' => $email === '' ? null : mb_substr($email, 0, 100),
                'branch' => (int) $user->branch,
                'active' => ((int) $user->role === 2 && (int) $user->deleted === 0) ? 1 : 0,
            ];
        }

        $added = 0;
        foreach (array_chunk($rows, 200) as $chunk) {
            $added += DB::table('tbl_salesman')->insertOrIgnore($chunk);
        }
        self::flush();

        return $added;
    }
}
