<?php

namespace App\Filament\Support;

use App\Models\Account;
use App\Support\AccountCodes;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;

/**
 * Option lists and the item select used by the purchase-bill forms.
 *
 * Legacy enterbill / enterbillwholesale built the line-item <select> with
 * fetchselectoption('tbl_item', 'id', 'item_code') (purchases create stock, so
 * no barcode options) and filled description / purity / taxable / barcodeable
 * through ajaxedit type 7 when an item was picked.
 */
final class BillItemPicker
{
    public const PAYMENT_METHODS = [1 => 'Cash', 2 => 'Credit/Debit Card', 3 => 'Zelle', 4 => 'Cheque', 5 => 'Bank Wire'];

    /** @var array<int, object> */
    private static array $items = [];

    /** @var array<int, array> */
    private static array $partyBalances = [];

    /**
     * @return array<int, string> id => item_code — the items of the metals $branch trades (App\Support\Metal,
     *                             every item for a user who sees all branches), only those of $metal on a bill of
     *                             one metal (App\Support\DocumentMetal; null = Mixed or not chosen yet: no filter),
     *                             plus the line's own item
     */
    public static function itemOptions(int|string|null $branch = null, mixed $current = null, ?int $metal = null): array
    {
        $query = Metal::whereTraded(DB::table('tbl_item'), $branch);
        DocumentMetal::whereItems($query, $metal);

        return $query
            ->when((int) $current > 0, fn ($q) => $q->orWhere('id', (int) $current))
            ->orderBy('item_code')->pluck('item_code', 'id')->all();
    }

    /** The metal of the bill on the page (CreateBill / EditBill $billMetal); null for a Mixed bill or another page. */
    public static function documentMetal(mixed $livewire): ?int
    {
        return is_object($livewire) && property_exists($livewire, 'billMetal') ? $livewire->billMetal : null;
    }

    public static function item(int|string|null $id): ?object
    {
        $id = (int) $id;
        if ($id === 0) {
            return null;
        }

        return self::$items[$id] ??= DB::table('tbl_item')->where('id', $id)->first();
    }

    /**
     * The item column of a line. $afterFill runs after description / purity /
     * taxable / barcodeable were copied from the item (legacy ajaxedit type 7).
     */
    public static function itemSelect(?Closure $afterFill = null, string $name = 'item_id'): Select
    {
        return Select::make($name)
            ->label('Item')
            ->options(fn (Get $get, $state, $livewire) => self::itemOptions($get('../../branch'), $state, self::documentMetal($livewire)))
            ->searchable()
            ->required()
            ->live()
            ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($afterFill) {
                $item = self::item($state);
                if ($item) {
                    $set('description', (string) $item->description);
                    $set('purity', (float) $item->actual_purity);
                    $set('taxable', (int) $item->taxable);
                    $set('barcodeable', (int) $item->barcodeable);
                    // the line's own karat rate is looked up from this (KaratPricing)
                    $set('karat', (string) $item->karat);
                } else {
                    $set('taxable', null);
                    $set('barcodeable', null);
                    $set('karat', null);
                }
                if ($afterFill) {
                    $afterFill($get, $set, $operation);
                }
            });
    }

    /** fetchpartbal() cached per request (several placeholders read it). */
    public static function partyBalance(int|string|null $partyId): ?array
    {
        $partyId = (int) $partyId;
        if ($partyId === 0) {
            return null;
        }

        return self::$partyBalances[$partyId] ??= fetchpartbal($partyId);
    }

    /** fetchselectparty($branch) label: "name contact (CUR)". */
    public static function partyLabel(object $row): string
    {
        return $row->party_name.' '.$row->contact_number.' ('.fetchcurrencyabb($row->currency).')';
    }

    /** @return array<int, string> */
    public static function partySearch(?string $search, int|string|null $branch, int $limit = 50): array
    {
        $query = DB::table('tbl_party');
        Legacy::scope($query, 'branch', $branch);
        if (filled($search)) {
            $query->where(fn ($q) => $q->where('party_name', 'like', '%'.$search.'%')->orWhere('contact_number', 'like', '%'.$search.'%'));
        }

        return $query->orderBy('party_name')->limit($limit)->get()
            ->mapWithKeys(fn ($row) => [(int) $row->id => self::partyLabel($row)])->all();
    }

    public static function partyOptionLabel(int|string|null $id): ?string
    {
        $row = DB::table('tbl_party')->where('id', (int) $id)->first();

        return $row ? self::partyLabel($row) : null;
    }

    /** fetchselectaccount($branch, 1): non bank/cash-excluded account types, branch scoped. */
    public static function bankAccountOptions(int|string|null $branch): array
    {
        $query = DB::table('tbl_account')->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS]);
        Legacy::scope($query, 'branch', $branch);

        $out = [];
        foreach ($query->get() as $row) {
            $typeacc = accounttypename($row->type);
            $abb = fetchcurrencyabb($row->currency);
            $bal = number_format((float) fetchaccountbal($row->id)[1], 2);
            $path = ($row->type == $row->parentcategory)
                ? $typeacc.' > '.AccountCodes::label($row->code ?? null, $row->name)
                : $typeacc.' > '.fetchsubaccountname($row->parentcategory).' > '.AccountCodes::label($row->code ?? null, $row->name);
            $out[(int) $row->id] = $path.' ('.$bal.' '.$abb.')';
        }

        return $out;
    }

    /** fetchselectoption('tbl_location', 'id', 'code') behind the "Select Location" (0) entry. */
    public static function locationOptions(): array
    {
        return [0 => 'Select Location'] + DB::table('tbl_location')->orderBy('code')->pluck('code', 'id')->all();
    }

    /** Purchaser select: role 1 → fetchselectuser(sessionbranch); role 2 → only itself. */
    public static function purchaserOptions(): array
    {
        if (Legacy::role() === 2) {
            return [Legacy::userId() => (string) fetchusername(Legacy::userId())];
        }

        $query = DB::table('tbl_user')->where('deleted', 0);
        Legacy::scope($query, 'branch', Legacy::sessionBranch());

        return $query->pluck('username', 'userid')->all();
    }

    /** Branches the user may enter a bill for (all when the user's branch is 0). */
    public static function branchOptions(): array
    {
        return Legacy::visibleBranches()->pluck('name', 'id')->all();
    }
}
