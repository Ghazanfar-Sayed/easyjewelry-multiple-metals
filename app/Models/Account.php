<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_account` table.
 *
 * Shareholders: every branch has one account of type SHAREHOLDERS. It holds nothing itself: its
 * balance is the total of the partner parties of its branch (fetchshareholdersbal()), the way a
 * receivables account is the total of its customers. So it takes no opening and no postings, it
 * stays out of the account pickers, and its name and description can be edited but it cannot be
 * deleted. The partner parties keep their metal, money, statements and openings.
 */
class Account extends Model
{
    /** tbl_account.type of a Shareholders' Equity account (accounttypename()). */
    public const SHAREHOLDERS = 11;

    /** Name a new Shareholders account gets, and the reports' label when a branch has none. */
    public const SHAREHOLDERS_NAME = 'Shareholders';

    protected $table = 'tbl_account';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        // false cancels the delete: a Shareholders account can never go
        static::deleting(fn (Account $account) => ! $account->isShareholders());
    }

    public function isShareholders(): bool
    {
        return (int) $this->type === self::SHAREHOLDERS;
    }

    /**
     * What a report prints for a partner's or Shareholders balance: what the company owes its owners
     * is positive, a shortfall negative. Statements and the Trial Balance keep the ledger's sign.
     */
    public static function capital(float $balance): float
    {
        return 0.0 - $balance; // not -$balance: number_format() prints a negative zero as -0.00
    }

    /** Give every branch without one a Shareholders account. Safe to run again. */
    public static function ensureShareholders(): void
    {
        foreach (DB::table('tbl_branch')->orderBy('id')->pluck('id') as $branch) {
            if (DB::table('tbl_account')->where('branch', $branch)->where('type', self::SHAREHOLDERS)->exists()) {
                continue;
            }

            DB::table('tbl_account')->insert([
                'name' => self::SHAREHOLDERS_NAME,
                'type' => self::SHAREHOLDERS,
                'parentcategory' => self::SHAREHOLDERS,
                'description' => 'The total of the partner parties of this branch.',
                'currency' => 1,
                'branch' => $branch,
                'opening_edit_date' => date('Y-m-d'),
                'opening_editor' => 0,
                'currency_opening_balance' => 0,
            ]);
        }
    }

    /** What a report calls the one Shareholders line: the account's own name, as it may be renamed. */
    public static function shareholdersLabel(int|string|null $branch = null): string
    {
        return (string) (branch_scope(DB::table('tbl_account')->where('type', self::SHAREHOLDERS), 'branch', $branch)
            ->orderBy('id')->value('name') ?? self::SHAREHOLDERS_NAME);
    }
}
