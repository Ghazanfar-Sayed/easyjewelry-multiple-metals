<?php

namespace App\Models;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_party` table.
 *
 * Branches: a party row belongs to one branch (tbl_party.branch). Adding a party to several branches
 * or to "All Branches" creates one row per branch with the same details, each with its own id and
 * balance (createInBranches(), as the legacy modaladdparty1.php did for every branch). A party's
 * branch can be changed only while it has no records there (branchLocked()).
 */
class Party extends Model
{
    /** "All Branches" option value of the add forms' branch multi-select. */
    public const ALL_BRANCHES = 0;

    /**
     * Documents that name a party and carry their own branch: [table, party column]. The tables of
     * validatedeleteparty() except tbl_loan / tbl_position (no branch) and tbl_scheme_details
     * (branch of its tbl_scheme, see branchLocked()).
     */
    protected const BRANCH_RECORDS = [
        ['tbl_transaction_currency', 'party'], ['tbl_invoice', 'party'], ['tbl_bill', 'party'], ['tbl_order', 'party'],
        ['tbl_layaway', 'party'], ['tbl_sales_return', 'party'], ['tbl_purchase_return', 'party'],
        ['tbl_transaction_metal_main', 'party'], ['tbl_transaction_metal_main', 'to_party'],
        ['tbl_expense_main', 'party'], ['tbl_fix_metal', 'party'], ['tbl_journal', 'to_party'], ['tbl_journal', 'from_party'],
        ['tbl_sold_metal_fixing', 'party'],
    ];

    protected $table = 'tbl_party';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** A deleted party takes its metal opening balance out of the gold ledger's obligations (README "Gold ledger"). */
    protected static function booted(): void
    {
        static::deleted(fn (self $party) => GoldLedger::sync(SourceType::PARTY_OPENING, (int) $party->id));
    }

    /** tbl_party.type -> tbl_party_type.id */
    public function partyType(): BelongsTo
    {
        return $this->belongsTo(PartyType::class, 'type');
    }

    /** Only users who see every branch choose the branches; the others add parties to their own branch. */
    public static function canChooseBranches(): bool
    {
        return Legacy::branch() === 0;
    }

    /**
     * The branch ids chosen on the add forms ($input: branch ids, ALL_BRANCHES among them = every
     * branch), ascending; only existing branches. A user tied to a branch always gets that branch.
     */
    public static function chosenBranches(mixed $input): array
    {
        if (! self::canChooseBranches()) {
            return [Legacy::branch()];
        }

        $ids = array_map('intval', array_filter((array) $input, fn ($id) => is_numeric($id)));
        $all = DB::table('tbl_branch')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return in_array(self::ALL_BRANCHES, $ids, true) ? $all : array_values(array_intersect($all, $ids));
    }

    /**
     * The branches among $branches that already have a party with this contact number + currency
     * (legacy unique key contact_number, currency, branch -> "Duplicate Party").
     */
    public static function branchesWithParty(string $contactNumber, int|string $currency, array $branches, ?int $ignoreId = null): array
    {
        return DB::table('tbl_party')
            ->where('contact_number', $contactNumber)
            ->where('currency', (int) $currency)
            ->whereIn('branch', $branches ?: [-1])
            ->when($ignoreId, fn ($query) => $query->where('id', '<>', $ignoreId))
            ->distinct()->orderBy('branch')->pluck('branch')->map(fn ($branch) => (int) $branch)->all();
    }

    /**
     * Add the party to each of $branches: one tbl_party row per branch with the same $columns and
     * its own id. Branches that already have it (branchesWithParty()) are skipped.
     *
     * @return array<int, int> branch id => new party id
     */
    public static function createInBranches(array $columns, array $branches): array
    {
        $existing = self::branchesWithParty((string) $columns['contact_number'], $columns['currency'], $branches);

        return DB::transaction(function () use ($columns, $branches, $existing) {
            $ids = [];
            foreach (array_diff($branches, $existing) as $branch) {
                $ids[(int) $branch] = (int) DB::table('tbl_party')->insertGetId(['branch' => (int) $branch] + $columns);
            }

            return $ids;
        });
    }

    /** The party (row with id + branch) has records in its branch, so the branch cannot be changed. */
    public static function branchLocked(object $party): bool
    {
        $id = (int) $party->id;
        $branch = (int) $party->branch;

        foreach (self::BRANCH_RECORDS as [$table, $column]) {
            if (DB::table($table)->where($column, $id)->where('branch', $branch)->exists()) {
                return true;
            }
        }

        return DB::table('tbl_scheme_details')
            ->join('tbl_scheme', 'tbl_scheme.id', '=', 'tbl_scheme_details.scheme_id')
            ->where('tbl_scheme_details.party', $id)
            ->where('tbl_scheme.branch', $branch)
            ->exists();
    }

    /** Branch names of $ids, comma separated (messages). */
    public static function namesOf(array $ids): string
    {
        return implode(', ', array_filter(array_map(fn ($id) => fetchbranchname($id), $ids)));
    }
}
