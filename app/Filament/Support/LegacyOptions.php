<?php

namespace App\Filament\Support;

use App\Models\Account;
use App\Support\AccountCodes;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * Option lists that the legacy modals built with fetchselectparty(),
 * fetchselectaccount(), fetchselectoption() and getavailableitems(), returned as
 * id => label arrays for Filament Selects (same rows, same label text).
 */
class LegacyOptions
{
    /** The payment "Method" select used by every legacy payment modal. */
    public const METHODS = [
        1 => 'Cash',
        2 => 'Credit/Debit Card',
        3 => 'Zelle',
        4 => 'Cheque',
        5 => 'Bank Wire',
    ];

    /** The name of a stored method; PDC (6) is a currency transaction's only (App\Support\PostDatedCheque). */
    public static function methodName(int|string|null $method): string
    {
        return (self::METHODS + [6 => 'PDC'])[(int) $method] ?? '';
    }

    /**
     * fetchselectparty($branch, $addbranchname, $currency): "name contact (CUR)[ (Branch)]".
     * $branch null/0/"branch" = every branch.
     */
    public static function parties(int|string|null $branch, int|string|null $currency = 0, int $addbranchname = 0): array
    {
        $allBranches = ($branch === 0 || $branch === '0' || $branch === null || $branch === '' || ! is_numeric($branch));

        $query = DB::table('tbl_party');
        Legacy::scope($query, 'branch', $branch);
        Legacy::scope($query, 'currency', $currency);

        $out = [];
        foreach ($query->orderBy('id')->get() as $row) {
            $label = $row->party_name.' '.$row->contact_number.' ('.fetchcurrencyabb($row->currency).')';
            if ($addbranchname == 1 && $allBranches) {
                $label .= ' ('.fetchbranchname($row->branch).')';
            }
            $out[$row->id] = $label;
        }

        return $out;
    }

    /** fetchselectaccount($branch, 1): bank/cash accounts (type not in 2,3,4) with their balance. */
    public static function bankAccounts(int|string|null $branch, int $addbranchname = 0): array
    {
        $allBranches = ($branch === 0 || $branch === '0' || $branch === null || $branch === '' || ! is_numeric($branch));

        $query = DB::table('tbl_account')->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS]);
        Legacy::scope($query, 'branch', $branch);

        $out = [];
        foreach ($query->orderBy('id')->get() as $row) {
            $typeacc = accounttypename($row->type);
            $path = ($row->type == $row->parentcategory)
                ? $typeacc.' > '.AccountCodes::label($row->code ?? null, $row->name)
                : $typeacc.' > '.fetchsubaccountname($row->parentcategory).' > '.AccountCodes::label($row->code ?? null, $row->name);
            $label = $path.' ('.number_format((float) fetchaccountbal($row->id)[1], 2).' '.fetchcurrencyabb($row->currency).')';
            if ($addbranchname == 1 && $allBranches) {
                $label .= ' ('.fetchbranchname($row->branch).')';
            }
            $out[$row->id] = $label;
        }

        return $out;
    }

    /** fetchselectoption('tbl_branch','id','name') */
    public static function branches(): array
    {
        return DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
    }

    /** Branches the current user may pick: all when Legacy::branch() === 0, else only their own. */
    public static function userBranches(): array
    {
        return Legacy::visibleBranches()->pluck('name', 'id')->all();
    }

    /** fetchselectoption('tbl_location','id','code') */
    public static function locations(): array
    {
        return DB::table('tbl_location')->orderBy('id')->pluck('code', 'id')->all();
    }

    /**
     * Base query of getavailableitems(): barcodes in stock that are not on layaway / Shopify; $metal (added):
     * only the barcodes of that metal's items (App\Support\DocumentMetal; null = no filter).
     */
    public static function availableBarcodeQuery(int|string|null $branch, ?int $metal = null)
    {
        $query = DB::table('tbl_item_barcode')
            ->where('gweight', '!=', 0)->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0);
        Legacy::scope($query, 'branch', $branch);
        // added after the port: only the metals the branch trades (App\Support\Metal)
        if (($traded = Metal::tradedItemIds($branch)) !== null) {
            $query->whereIn('item_id', $traded);
        }

        return DocumentMetal::whereLineItems($query, $metal);
    }

    /** getavailableitems($branch, 2): id => barcode ($metal: see availableBarcodeQuery()). */
    public static function availableBarcodes(int|string|null $branch, ?int $metal = null): array
    {
        return self::availableBarcodeQuery($branch, $metal)->orderBy('id')->pluck('barcode', 'id')->all();
    }

    /** Search helper for a searchable barcode Select (first 50 matches; $metal: see availableBarcodeQuery()). */
    public static function searchAvailableBarcodes(int|string|null $branch, ?string $search, ?int $metal = null): array
    {
        return self::availableBarcodeQuery($branch, $metal)
            ->when(filled($search), fn ($q) => $q->where('barcode', 'like', '%'.$search.'%')
                // the exact barcode first: the limit must not leave it out
                ->orderByRaw('barcode = ? desc', [$search]))
            ->orderBy('id')->limit(50)->pluck('barcode', 'id')->all();
    }

    /**
     * Non-barcodeable items as the legacy "00<id>" => "*code*" options (getavailableitems tail / getavailableitemsforloan);
     * $metal (added): only that metal's items (App\Support\DocumentMetal; null = no filter).
     */
    public static function nonBarcodeItems(string $prefix = '00', int|string|null $branch = null, ?int $metal = null): array
    {
        $out = [];
        foreach (DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch), $metal)->orderBy('id')->get() as $row) {
            $out[$prefix.$row->id] = '*'.$row->item_code.'*';
        }

        return $out;
    }

    /** Legacy: date inputs were readonly for role 2 (salesman). */
    public static function dateReadOnly(): bool
    {
        return Legacy::role() === 2;
    }
}
