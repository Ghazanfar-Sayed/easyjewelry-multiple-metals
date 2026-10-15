<?php

namespace App\Models;

use App\Support\Legacy;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_party` table.
 *
 * Branches: a party belongs to one or more branches, or to every branch. tbl_party.branch holds the
 * first one (ALL_BRANCHES = every branch, also those added later) and tbl_party_branch the others,
 * so a single-branch party (every legacy row) has no tbl_party_branch row. A party shows up in the
 * lists, pickers and reports of each of its branches (inBranch()) and keeps one balance. A branch
 * can be taken off a party only while the party has no records there (lockedBranchesRemoved()).
 */
class Party extends Model
{
    /** tbl_party.branch of a party that belongs to every branch (option value on the forms too). */
    public const ALL_BRANCHES = 0;

    /**
     * Documents that name a party and carry their own branch: [table, party column]. The tables of
     * validatedeleteparty() except tbl_loan / tbl_position (no branch) and tbl_scheme_details
     * (branch of its tbl_scheme, see branchesWithRecords()).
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

    /** party id => its other branch ids (tbl_party_branch), loaded once per request. */
    protected static ?array $otherBranches = null;

    protected static function booted(): void
    {
        static::deleted(fn (Party $party) => self::forgetBranches($party->id));
    }

    /** tbl_party.type -> tbl_party_type.id */
    public function partyType(): BelongsTo
    {
        return $this->belongsTo(PartyType::class, 'type');
    }

    /**
     * Limit a tbl_party query to the parties of $branch: those of every branch, of $branch first or
     * listed for it in tbl_party_branch. $branch follows the Legacy::scope() sentinels (0 / null /
     * '' / "branch" = no filter); $table qualifies the columns when the query joins other tables.
     */
    public static function inBranch(Builder $query, int|string|null $branch, string $table = 'tbl_party'): Builder
    {
        if ($branch === null || $branch === '' || $branch === 0 || $branch === '0' || ! is_numeric($branch)) {
            return $query;
        }
        $branch = (int) $branch;

        return $query->where(fn ($q) => $q
            ->whereIn($table.'.branch', [self::ALL_BRANCHES, $branch])
            ->orWhereIn($table.'.id', fn ($ids) => $ids->select('party_id')->from('tbl_party_branch')->where('branch_id', $branch)));
    }

    /** The party's branch ids (ascending), or null when it belongs to every branch. */
    public static function branchIds(object|int|string $party): ?array
    {
        if (! is_object($party)) {
            $party = DB::table('tbl_party')->where('id', (int) $party)->first(['id', 'branch']);
            if (! $party) {
                return [];
            }
        }

        if ((int) $party->branch === self::ALL_BRANCHES) {
            return null;
        }

        $ids = array_unique([(int) $party->branch, ...(self::otherBranches()[(int) $party->id] ?? [])]);
        sort($ids);

        return $ids;
    }

    /** "All Branches" or the party's branch names, comma separated. */
    public static function branchNames(object|int|string $party): string
    {
        $ids = self::branchIds($party);

        return $ids === null ? 'All Branches' : self::namesOf($ids);
    }

    /** Branch names of $ids, comma separated (validation messages). */
    public static function namesOf(array $ids): string
    {
        return implode(', ', array_filter(array_map(fn ($id) => fetchbranchname($id), $ids)));
    }

    /** Only users who see every branch choose a party's branches; the others get their own branch. */
    public static function canChooseBranches(): bool
    {
        return Legacy::branch() === 0;
    }

    /**
     * The branch selection of the add / edit forms ($input: branch ids, ALL_BRANCHES among them =
     * every branch): null for every branch, otherwise the existing branch ids ascending (empty when
     * none was chosen). A user tied to a branch adds parties to that branch and leaves the branches
     * of $partyId as they are.
     */
    public static function chosenBranches(mixed $input, ?int $partyId = null): ?array
    {
        if (! self::canChooseBranches()) {
            return $partyId ? self::branchIds($partyId) : [Legacy::branch()];
        }

        $ids = array_map('intval', array_filter((array) $input, fn ($id) => is_numeric($id)));
        if (in_array(self::ALL_BRANCHES, $ids, true)) {
            return null;
        }

        $ids = array_values(array_intersect(self::allBranchIds(), $ids));
        sort($ids);

        return $ids;
    }

    /** tbl_party.branch of a (non-empty) branch selection: its first branch, or ALL_BRANCHES. */
    public static function primaryBranch(?array $branches): int
    {
        return $branches === null ? self::ALL_BRANCHES : (int) min($branches);
    }

    /** Store the tbl_party_branch rows of a selection (tbl_party.branch = primaryBranch()). */
    public static function saveOtherBranches(int|string $partyId, ?array $branches): void
    {
        $partyId = (int) $partyId;
        $primary = self::primaryBranch($branches);

        self::forgetBranches($partyId);
        DB::table('tbl_party_branch')->insert(array_map(
            fn ($branch) => ['party_id' => $partyId, 'branch_id' => (int) $branch],
            array_values(array_filter($branches ?? [], fn ($branch) => (int) $branch !== $primary)),
        ));
    }

    /** Drop the tbl_party_branch rows of a party (deleted, or saved again). */
    public static function forgetBranches(int|string $partyId): void
    {
        DB::table('tbl_party_branch')->where('party_id', (int) $partyId)->delete();
        self::$otherBranches = null;
    }

    /**
     * Another party with this contact number + currency in one of $branches (null = every branch):
     * the legacy unique key (contact_number, currency, branch) -> "Duplicate Party".
     */
    public static function duplicateExists(string $contactNumber, int|string $currency, ?array $branches, ?int $ignoreId = null): bool
    {
        $query = DB::table('tbl_party')->where('contact_number', $contactNumber)->where('currency', (int) $currency);
        if ($ignoreId) {
            $query->where('id', '<>', $ignoreId);
        }

        if ($branches !== null) {
            $query->where(fn ($q) => $q
                ->whereIn('branch', [self::ALL_BRANCHES, ...$branches])
                ->orWhereIn('id', fn ($ids) => $ids->select('party_id')->from('tbl_party_branch')->whereIn('branch_id', $branches ?: [-1])));
        }

        return $query->exists();
    }

    /** Branch ids where the party has records (every document keeps its own branch). */
    public static function branchesWithRecords(int|string $partyId): array
    {
        $partyId = (int) $partyId;

        $branches = [];
        foreach (self::BRANCH_RECORDS as [$table, $column]) {
            array_push($branches, ...DB::table($table)->where($column, $partyId)->distinct()->pluck('branch')->all());
        }
        array_push($branches, ...DB::table('tbl_scheme_details')
            ->join('tbl_scheme', 'tbl_scheme.id', '=', 'tbl_scheme_details.scheme_id')
            ->where('tbl_scheme_details.party', $partyId)
            ->distinct()->pluck('tbl_scheme.branch')->all());

        $branches = array_values(array_unique(array_map('intval', $branches)));
        sort($branches);

        return $branches;
    }

    /** The party's branches it has records in: they cannot be taken off the party. */
    public static function lockedBranches(int|string $partyId): array
    {
        return array_values(array_intersect(self::branchesWithRecords($partyId), self::branchIds($partyId) ?? self::allBranchIds()));
    }

    /** Branches the selection $branches would take off the party although it has records there. */
    public static function lockedBranchesRemoved(int|string $partyId, ?array $branches): array
    {
        return $branches === null ? [] : array_values(array_diff(self::lockedBranches($partyId), $branches));
    }

    /** @return array<int, int> every tbl_branch id */
    protected static function allBranchIds(): array
    {
        return DB::table('tbl_branch')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, array<int, int>> */
    protected static function otherBranches(): array
    {
        if (self::$otherBranches === null) {
            self::$otherBranches = [];
            foreach (DB::table('tbl_party_branch')->get() as $row) {
                self::$otherBranches[(int) $row->party_id][] = (int) $row->branch_id;
            }
        }

        return self::$otherBranches;
    }
}
