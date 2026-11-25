<?php

namespace App\Filament\Resources\SoldMetalFixings\Tables;

use App\Support\Metal;
use App\Support\SalesFixingMetal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * The summary blocks of salesfixings.php (SalesfixingsController::index) for a
 * date range: net sales / purchases of branches 2 & 4 (unfixed invoices and
 * bills), the manually fixed amount / weight (tbl_fix_metal) and the making
 * cost / sold totals of every barcode invoiced in the range.
 *
 * Added with the metal types: the figures are of one metal (the list's Metal filter, Gold by
 * default, no "all": grams of different metals are never added up) — invoices / bills by their
 * lines' item metal, fixings by their metal_type_id, the making block by the lines' item metal
 * (App\Support\SalesFixingMetal). With one metal they are the legacy figures.
 */
class SalesFixingStats
{
    public static function compute(?string $from, ?string $to, int $metal = Metal::GOLD): array
    {
        $fromdate = todbdate($from, '1970-01-01');
        $todate = todbdate($to, date('Y-m-d'));

        $rownetsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]));

        $rownetpurchase = SalesFixingMetal::net('tbl_bill', $metal, fn ($q) => $q
            ->where('billtype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]));

        // the fixings of the metal (an old fixing of a mixed document: that metal's part)
        $fixings = SalesFixingMetal::fixings(DB::table('tbl_fix_metal')
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]), $metal);
        $rowamountfixed = (object) [
            'amountfixed' => $fixings->sum(fn ($f) => (float) $f->amount),
            'quantityrebought' => $fixings->sum(fn ($f) => (float) $f->pweight),
        ];

        // The legacy per-row loop, as one aggregate (rows whose barcode no longer exists were skipped);
        // the lines whose item is of the metal.
        $making = SalesFixingMetal::makingLines(DB::table('tbl_invoice_details as t1')
            ->join('tbl_invoice as t2', 't1.invoice_id', '=', 't2.id')
            ->join('tbl_item_barcode as b', 'b.id', '=', 't1.item_details_id')
            ->whereBetween('t2.date', [$fromdate, $todate])
            ->where('t1.item_details_id', '!=', 0), $metal)
            ->selectRaw('coalesce(sum(t1.totalmaking), 0) as totalout, coalesce(sum(b.unitmaking * b.gweight), 0) as totalin')
            ->first();

        $netsales = (float) ($rownetsales->netsales ?? 0);
        $netsalesm = (float) ($rownetsales->netsalesm ?? 0);
        $netpurchase = (float) ($rownetpurchase->netsales ?? 0);
        $netpurchasem = (float) ($rownetpurchase->netsalesm ?? 0);
        $amountfixed = (float) ($rowamountfixed->amountfixed ?? 0);
        $quantityrebought = (float) ($rowamountfixed->quantityrebought ?? 0);
        $totalin = (float) ($making->totalin ?? 0);
        $totalout = (float) ($making->totalout ?? 0);

        return [
            'metal' => $metal,
            'from' => $fromdate,
            'to' => $todate,
            'net_sales_unfixed' => $netsales - $netpurchase - $amountfixed,
            'net_sales' => $netsales,
            'net_sales_g' => $netsalesm,
            'net_purchase' => $netpurchase,
            'net_purchase_g' => $netpurchasem,
            'rebought_g' => $quantityrebought,
            'pnl_g' => ($quantityrebought + $netpurchasem) - $netsalesm,
            'making_cost' => $totalin,
            'making_sold' => $totalout,
            'making_pnl' => $totalout - $totalin,
        ];
    }

    public static function html(?string $from, ?string $to, int $metal = Metal::GOLD): HtmlString
    {
        $s = self::compute($from, $to, $metal);
        $a = (int) cfg('amount_accuracy');
        $w = (int) cfg('weight_accuracy');
        $cur = e((string) fetchcurrencyabb(1));

        $cell = fn (string $label, string $value) => '<div style="padding:.25rem .75rem .25rem 0"><div style="font-size:.75rem;opacity:.7">'.$label.'</div><div style="font-weight:700">'.$value.'</div></div>';

        $html = '<div style="display:flex;flex-wrap:wrap;gap:0 1rem">'
            .$cell('Period', e(date('d/M/Y', strtotime($s['from']))).' - '.e(date('d/M/Y', strtotime($s['to']))))
            // the metal of the figures, only when there is a choice
            .(count(Metal::options()) > 1 ? $cell('Metal', e(Metal::label($metal))) : '')
            .$cell('Net Sales Unfixed ('.$cur.')', number_format($s['net_sales_unfixed'], $a).' '.$cur)
            .$cell('Net Sales ('.$cur.')', number_format($s['net_sales'], $a).' '.$cur)
            .$cell('Net Sales (g)', number_format($s['net_sales_g'], $w).' g')
            .$cell('Net Purchase ('.$cur.')', number_format($s['net_purchase'], $a).' '.$cur)
            .$cell('Net Purchase (g)', number_format($s['net_purchase_g'], $w).' g')
            .$cell('Manual Metal Rebought (g)', number_format($s['rebought_g'], $w).' g')
            .$cell('PnL (g)', number_format($s['pnl_g'], $w).' g')
            .$cell('Net Making Cost ('.$cur.')', number_format($s['making_cost'], $a).' '.$cur)
            .$cell('Net Making Sold ('.$cur.')', number_format($s['making_sold'], $a).' '.$cur)
            .$cell('Net Making PnL ('.$cur.')', number_format($s['making_pnl'], $a).' '.$cur)
            .'</div>';

        return new HtmlString($html);
    }
}
