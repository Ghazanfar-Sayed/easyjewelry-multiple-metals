<?php

namespace App\Models;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\OpeningPricing;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_party` table.
 *
 * Branches: a party row belongs to one branch (tbl_party.branch). Adding a party to several branches
 * or to "All Branches" creates one row per branch with the same details, each with its own id and
 * balance (createInBranches(), as the legacy modaladdparty1.php did for every branch). A party's
 * branch can be changed only while it has no records there (branchLocked()).
 *
 * Shareholders: a shareholder is a party of a partner type, because a party holds metal and money
 * and an account only money; the branch's Shareholders account (App\Models\Account) is their total.
 * Every branch has a default one (is_system, ensureShareholders()): it can be edited but not deleted,
 * and it stays in its branch and its partner type.
 */
class Party extends Model
{
    /** "All Branches" option value of the add forms' branch multi-select. */
    public const ALL_BRANCHES = 0;

    /** Start of the name of the default shareholder added to a branch that has no partner party. */
    public const DEFAULT_SHAREHOLDER_NAME = 'Shareholders';

    /**
     * Documents that name a party and carry their own branch: [table, party column]. The tables of
     * validatedeleteparty() except tbl_loan / tbl_position (no branch) and tbl_scheme_details
     * (branch of its tbl_scheme, see branchLocked()).
     */
    protected const BRANCH_RECORDS = [
        ['tbl_transaction_currency', 'party'], ['tbl_transaction_currency', 'to_party'], ['tbl_invoice', 'party'], ['tbl_bill', 'party'], ['tbl_order', 'party'],
        ['tbl_layaway', 'party'], ['tbl_sales_return', 'party'], ['tbl_purchase_return', 'party'],
        ['tbl_transaction_metal_main', 'party'], ['tbl_transaction_metal_main', 'to_party'],
        ['tbl_expense_main', 'party'], ['tbl_fix_metal', 'party'], ['tbl_journal', 'to_party'], ['tbl_journal', 'from_party'],
        ['tbl_sold_metal_fixing', 'party'], ['tbl_opening', 'from_party'],
        ['tbl_party', 'opening_from_party'], ['tbl_account', 'opening_from_party'],
    ];

    protected $table = 'tbl_party';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['is_system' => 'boolean'];

    protected static function booted(): void
    {
        // false cancels the delete: a default shareholder can never go
        static::deleting(fn (Party $party) => ! $party->is_system);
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
            // the same number with or without its dialling code (App\Support\PhoneNumber)
            ->where(fn ($query) => PhoneNumber::whereSame($query, 'contact_number', $contactNumber))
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

    /**
     * Give every branch without one a default shareholder (its first partner party, or a new one)
     * and a Shareholders account. Safe to run again; called by the migrations, the seeder and both
     * "add branch" forms.
     */
    public static function ensureShareholders(): void
    {
        $partnerTypes = DB::table('tbl_party_type')->where('is_partner', 1)->pluck('id')->all();

        foreach (DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id') as $branch => $branchName) {
            $branch = (int) $branch;

            if (DB::table('tbl_party')->where('branch', $branch)->where('is_system', 1)->exists()) {
                continue;
            }

            $partner = DB::table('tbl_party')->where('branch', $branch)->whereIn('type', $partnerTypes)->orderBy('id')->value('id');

            if ($partner) {
                DB::table('tbl_party')->where('id', $partner)->update(['is_system' => 1]);

                continue;
            }

            DB::table('tbl_party')->insert([
                'type' => PartyType::PARTNERS,
                'party_name' => self::DEFAULT_SHAREHOLDER_NAME.' - '.$branchName,
                'description' => '',
                'contact_number' => self::freeContactNumber($branch),
                'email' => '',
                'trn' => '',
                'currency' => 1,
                'branch' => $branch,
                'opening_edit_date' => date('Y-m-d'),
                'opening_editor' => 0,
                'metal_opening_balance' => 0,
                'currency_opening_balance' => 0,
                'currency_opening_creditdebit' => 0,
                'metal_opening_creditdebit' => 0,
                'placeofbirth' => '',
                'birthday' => '0000-00-00',
                'pid' => '',
                'nationality' => '',
                'resedentialstatus' => '',
                'address' => '',
                'sourceoffund' => '',
                'politicalconnection' => '',
                'employmentstatus' => '',
                'employmentdetails' => '',
                'is_system' => 1,
            ]);
        }

        Account::ensureShareholders();
    }

    /** A placeholder number for the unique key (contact_number, currency, branch); the form's tel rule accepts it. */
    protected static function freeContactNumber(int $branch): string
    {
        $number = 0;
        do {
            $contact = sprintf('%010d', $number++);
        } while (self::branchesWithParty($contact, 1, [$branch]) !== []);

        return $contact;
    }

    /** The branch's default shareholder, if it has one. */
    public static function defaultShareholder(int|string|null $branch): ?int
    {
        $id = DB::table('tbl_party')->where('branch', (int) $branch)->where('is_system', 1)->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * The "From" list of a metal opening: the partner parties of its branch, default shareholder first.
     *
     * @return array<int, string> party id => name
     */
    public static function shareholderOptions(int|string|null $branch): array
    {
        return DB::table('tbl_party')
            ->where('branch', (int) $branch)
            ->whereIn('type', PartyType::partnerIds())
            ->orderByDesc('is_system')->orderBy('party_name')
            ->pluck('party_name', 'id')
            ->all();
    }

    public static function isShareholderOf(int|string|null $party, int|string|null $branch): bool
    {
        return array_key_exists((int) $party, self::shareholderOptions($branch));
    }

    /** The party name alone (fetchpartyname() adds the contact number), "-" for none. */
    public static function nameOf(int|string|null $party): string
    {
        return (string) (DB::table('tbl_party')->where('id', (int) $party)->value('party_name') ?? '-');
    }

    /**
     * What metal openings credited to a shareholder in a date range, one row per opening: an Unfix
     * opening its grams and making, a Fix one (App\Support\OpeningPricing) no grams and its metal value
     * + making as money (making). fix says which; amount_column is the line amount the statement's
     * metal split adds up for it (PartyStatementMetals::lineParts()).
     *
     * @return Collection<int, object{id: int, date: string, pweight: float, gweight: float, making: float, fix: int, amount_column: string}>
     */
    public static function openingCredits(int $party, array $range)
    {
        return DB::table('tbl_opening as o')
            ->join('tbl_opening_details as d', 'd.opening_id', '=', 'o.id')
            ->where('o.from_party', $party)
            ->whereBetween('o.date', $range)
            ->groupBy('o.id', 'o.date', 'o.openingtype')
            ->orderBy('o.date')->orderBy('o.id')
            ->get(['o.id', 'o.date',
                DB::raw('sum('.OpeningPricing::unfixWeightSql('d.pweight').') as pweight'),
                DB::raw('sum('.OpeningPricing::unfixWeightSql('d.gweight').') as gweight'),
                DB::raw('sum(d.totalmaking + '.OpeningPricing::fixValueSql('o', 'd').') as making'),
                DB::raw('(case when o.openingtype = '.OpeningPricing::FIX.' then 1 else 0 end) as fix')])
            ->each(function (object $row) {
                $row->amount_column = (int) $row->fix === 1 ? 'totalmaking + d.metalvalue' : 'totalmaking';
            });
    }

    /**
     * The party and account openings that name these shareholders in their "From", one row each.
     * The shareholder takes the other side, so a debit opening credits them and a credit opening
     * debits them. An opening has no date: like the shareholder's own, it counts on every date.
     *
     * metal and money are signed the way the opening itself is, positive a debit; money is already
     * in the shareholder's currency, at today's rates (the way the Trial Balance values an opening).
     * creator is the user who recorded the opening (opening_editor, 0 when nobody did); metal_type is the
     * metal of a party opening's metal (tbl_party.metal_opening_metal_type_id, Metal::normalise(): Gold
     * when not set), Gold for an account's (it has no metal).
     *
     * @param  iterable<int|string>  $shareholders
     * @return Collection<int, object{shareholder: int, source: string, id: int, name: string, metal: float, money: float, creator: int, metal_type: int}>
     */
    public static function openingsFrom(iterable $shareholders)
    {
        $ids = array_map('intval', [...$shareholders]);
        $rates = DB::table('tbl_currency')->pluck('exchange_rate', 'id');
        $rate = fn ($currency): float => (float) ($rates[(int) $currency] ?? 0) ?: 1.0;
        $rows = collect();

        foreach (array_chunk($ids, 1000) as $chunk) {
            $parties = DB::table('tbl_party as t')
                ->join('tbl_party as s', 's.id', '=', 't.opening_from_party')
                ->whereIn('t.opening_from_party', $chunk)
                ->orderBy('t.id')
                ->get(['t.id', 't.party_name', 't.currency', 't.metal_opening_balance', 't.metal_opening_creditdebit', 't.metal_opening_metal_type_id', 't.currency_opening_balance', 't.currency_opening_creditdebit', 't.opening_from_party', 't.opening_editor', 's.currency as shareholder_currency']);

            foreach ($parties as $party) {
                // fetchpartbals(): creditdebit 0 is a credit opening
                $metal = ((int) $party->metal_opening_creditdebit === 0 ? -1 : 1) * (float) $party->metal_opening_balance;
                $money = ((int) $party->currency_opening_creditdebit === 0 ? -1 : 1) * (float) $party->currency_opening_balance;

                $rows->push((object) [
                    'shareholder' => (int) $party->opening_from_party, 'source' => 'party', 'id' => (int) $party->id, 'name' => (string) $party->party_name,
                    'metal' => $metal, 'money' => $money * $rate($party->currency) / $rate($party->shareholder_currency),
                    'creator' => (int) $party->opening_editor,
                    'metal_type' => Metal::normalise($party->metal_opening_metal_type_id),
                ]);
            }

            $accounts = DB::table('tbl_account as t')
                ->join('tbl_party as s', 's.id', '=', 't.opening_from_party')
                ->whereIn('t.opening_from_party', $chunk)
                ->orderBy('t.id')
                ->get(['t.id', 't.name', 't.currency', 't.currency_opening_balance', 't.opening_from_party', 't.opening_editor', 's.currency as shareholder_currency']);

            foreach ($accounts as $account) {
                $rows->push((object) [
                    'shareholder' => (int) $account->opening_from_party, 'source' => 'account', 'id' => (int) $account->id, 'name' => (string) $account->name,
                    'metal' => 0.0, 'money' => (float) $account->currency_opening_balance * $rate($account->currency) / $rate($account->shareholder_currency),
                    'creator' => (int) $account->opening_editor,
                    'metal_type' => Metal::GOLD,
                ]);
            }
        }

        return $rows;
    }

    /** A partner party's own opening is already Shareholders, so it names no other shareholder. */
    public static function takesOpeningFrom(object $party): bool
    {
        return ! in_array((int) $party->type, PartyType::partnerIds(), true);
    }

    /**
     * Whether saving this party or account opening needs a "From": always, so every opening goes into
     * Shareholders (an older one without a From too, once it is edited); only a branch without a
     * shareholder has none to give. The openings saved before this rule got the branch's default
     * shareholder (migration 2026_11_09_000100_every_opening_from_a_shareholder).
     */
    public static function openingNeedsFrom(object $row): bool
    {
        return self::shareholderOptions($row->branch) !== [];
    }

    /** What the "From" of an opening form starts on: its own, or the default shareholder when one has to be chosen. */
    public static function openingFromDefault(object $row): int
    {
        return (int) ($row->opening_from_party ?? 0) ?: (self::openingNeedsFrom($row) ? (int) self::defaultShareholder($row->branch) : 0);
    }

    /** Why this "From" cannot be saved on the opening of $row, null when it can. $hasAmount: the opening is not zero. */
    public static function openingFromError(int $from, object $row, bool $hasAmount): ?string
    {
        if (! $hasAmount) {
            return null;
        }

        if ($from !== 0) {
            return self::isShareholderOf($from, $row->branch) ? null : 'From must be a shareholder of this branch.';
        }

        return self::openingNeedsFrom($row) ? 'Please choose the shareholder on the other side of this opening.' : null;
    }

    /**
     * The branch's default shareholder while nothing has been posted to it (no opening, no record):
     * such a row does not keep the branch in use (validatedeletebranch()) and goes with it.
     */
    public static function untouchedShareholder(int|string $branch): ?int
    {
        $party = DB::table('tbl_party')->where('branch', (int) $branch)->where('is_system', 1)->first();

        if (! $party
            || (float) $party->metal_opening_balance != 0
            || (float) $party->currency_opening_balance != 0
            || partyhasrecords($party->id)) {
            return null;
        }

        return (int) $party->id;
    }

    /** Deleting a branch: its Shareholders account, untouched default shareholder and empty non-barcode stock rows go too (the only way the first two are ever deleted). */
    public static function removeUntouchedShareholder(int|string $branch): void
    {
        DB::table('tbl_account')->where('branch', (int) $branch)->where('type', Account::SHAREHOLDERS)->delete();

        // the empty non-barcode stock rows a deleted invoice or bill left behind (validatedeletebranch() skips them)
        DB::table('tbl_item_nonbarcode')->where('branch', (int) $branch)
            ->where('rem_qty', 0)->where('rem_gweight', 0)->where('rem_pweight', 0)->delete();

        if ($id = self::untouchedShareholder($branch)) {
            DB::table('tbl_party')->where('id', $id)->delete();
        }
    }

    /** The party (row with id + branch) has records in its branch, so the branch cannot be changed. */
    public static function branchLocked(object $party): bool
    {
        // a default shareholder stays where it is, records or not
        if (! empty($party->is_system)) {
            return true;
        }

        // the shareholder in the "From" of its opening belongs to this branch
        if (! empty($party->opening_from_party)) {
            return true;
        }

        $id = (int) $party->id;
        $branch = (int) $party->branch;

        foreach (self::BRANCH_RECORDS as [$table, $column]) {
            if (DB::table($table)->where($column, $id)->where('branch', $branch)->exists()) {
                return true;
            }
        }

        // a cheque line pays the party; the branch is the cheque's
        if (DB::table('tbl_expense')->join('tbl_expense_main', 'tbl_expense_main.id', '=', 'tbl_expense.expense_id')
            ->where('tbl_expense.line_party', $id)->where('tbl_expense_main.branch', $branch)->exists()) {
            return true;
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
