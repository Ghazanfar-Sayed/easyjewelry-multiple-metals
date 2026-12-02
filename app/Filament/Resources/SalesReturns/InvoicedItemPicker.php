<?php

namespace App\Filament\Resources\SalesReturns;

use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Support\DocumentMetal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The "Select Item" list of legacy entersalesreturn1.php (Classic /entersalesreturn1?party=&branch=):
 * the barcodeable items invoiced to the party at the branch, and the line each one adds to the return.
 *
 * A picked line is what the classic page ends up with once its scripts have run: the item, its
 * description and actual purity, quantity 1, the invoiced gross weight, pure weight = gross weight ×
 * purity, no making (blank = 0), and the subtotal worked out from the making (ReturnMath::
 * recomputeSalesLineFromMaking) — so at today's metal value. The invoiced total is only shown in the
 * list: the classic page set it, then replaced it when the item's purity arrived.
 *
 * tbl_item_barcode.previousbarcode / previousinvoiceid exist only in some deployments; where they do,
 * an invoice line already returned is left out and the new barcode remembers where it came from.
 */
final class InvoicedItemPicker
{
    private static ?bool $hasPrevious = null;

    public static function hasPreviousColumns(): bool
    {
        return self::$hasPrevious ??= Schema::hasColumn('tbl_item_barcode', 'previousbarcode')
            && Schema::hasColumn('tbl_item_barcode', 'previousinvoiceid');
    }

    /**
     * The party's invoiced barcodeable lines at the branch (oldest first, like the classic query). $metal (added, one
     * metal per return, App\Support\ReturnMetal): only the lines of that metal's items (null = every metal).
     *
     * @return list<object> id (invoice line), item_details_id, item_id, gweight, pweight, total, invoice_id, date, currency, item_code
     */
    public static function rows(int|string|null $party, int|string|null $branch, ?int $metal = null): array
    {
        if ((int) $party <= 0) {
            return [];
        }

        $rows = DB::table('tbl_invoice_details as d')
            ->join('tbl_invoice as i', 'i.id', '=', 'd.invoice_id')
            ->join('tbl_item as it', 'it.id', '=', 'd.item_id')
            ->where('i.party', (int) $party)
            ->where('i.branch', (int) $branch)
            ->where('it.barcodeable', 1)
            ->when($metal !== null, fn ($q) => DocumentMetal::whereItems($q, $metal, 'it.metal_type_id'))
            ->when(self::hasPreviousColumns(), fn ($q) => $q->whereNotExists(fn ($s) => $s->from('tbl_item_barcode as b')
                ->whereColumn('b.previousbarcode', 'd.item_details_id')))
            ->orderBy('d.id')
            ->select('d.id', 'd.item_details_id', 'd.item_id', 'd.gweight', 'd.pweight', 'd.total', 'i.id as invoice_id', 'i.date', 'i.currency', 'it.item_code')
            ->get();

        return $rows->all();
    }

    /** @return array<int, string> invoice line id => "Invoice #12 · 05/Nov/2026 · RING22" */
    public static function options(int|string|null $party, int|string|null $branch, array $exclude = [], ?int $metal = null): array
    {
        $out = [];
        foreach (self::rows($party, $branch, $metal) as $row) {
            if (in_array((int) $row->item_details_id, $exclude, true)) {
                continue;
            }
            $out[(int) $row->id] = 'Invoice #'.$row->invoice_id.' · '.date('d/M/Y', strtotime((string) $row->date)).' · '.$row->item_code;
        }

        return $out;
    }

    /** @return array<int, string> invoice line id => "G.Wt 10.000 g · P.Wt 9.160 g · Total 2,500.00 AED" */
    public static function descriptions(int|string|null $party, int|string|null $branch, ?int $metal = null): array
    {
        $wa = ReturnMath::weightAccuracy();
        $aa = ReturnMath::amountAccuracy();
        $out = [];
        foreach (self::rows($party, $branch, $metal) as $row) {
            $out[(int) $row->id] = 'G.Wt '.number_format((float) $row->gweight, $wa).' g · P.Wt '.number_format((float) $row->pweight, $wa)
                .' g · Total '.number_format((float) $row->total, $aa).' '.(fetchcurrencyabb($row->currency) ?? '');
        }

        return $out;
    }

    /**
     * The return lines for the picked invoice lines (ids from options()), worked out with the header.
     *
     * @param  list<int|string>  $ids
     * @param  array<string, mixed>  $header  tax, metalozrate, exchangerate, metalrate (a non-gold return's own metal rate)
     * @return array<string, array<string, mixed>> keyed like repeater items
     */
    public static function lines(array $ids, int|string|null $party, int|string|null $branch, array $header, ?int $metal = null): array
    {
        $ids = array_map('intval', $ids);
        $lines = [];

        foreach (self::rows($party, $branch, $metal) as $row) {
            if (! in_array((int) $row->id, $ids, true)) {
                continue;
            }
            $item = ReturnItemPicker::item($row->item_id);
            $gweight = ReturnMath::w((float) $row->gweight);

            $line = ReturnMath::recomputeSalesLineFromMaking([
                'indetailsid' => null,
                'item_id' => (int) $row->item_id,
                'description' => (string) ($item->description ?? ''),
                'purity' => (float) ($item->actual_purity ?? 0),
                'quantity' => 1,
                'gweight' => $gweight,
                'unitmaking' => null,
                'totalmaking' => null,
                'taxable' => (int) ($item->taxable ?? 0),
                'karat' => (string) ($item->karat ?? ''),
                'tax_code' => null,
                'tax_code_reason' => null,
                'barcodeable' => (int) ($item->barcodeable ?? 0),
                'previousbarcode' => (int) $row->item_details_id,
                'previousinvoiceid' => (int) $row->invoice_id,
            ], $header);

            // one piece (quantity 1), its weight the invoiced gross weight
            $line['pieces'] = [(string) Str::uuid() => ['dgweight' => $gweight, 'dgweighttag' => $gweight] + SalesReturnForm::blankPiece()];

            $lines[(string) Str::uuid()] = $line;
        }

        return $lines;
    }
}
