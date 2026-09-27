<?php

namespace App\Filament\Resources\SoldMetalFixings\Tables;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * The summary blocks of salesfixings.php (SalesfixingsController::index) for a
 * date range: net sales / purchases of branches 2 & 4 (unfixed invoices and
 * bills), the manually fixed amount / weight (tbl_fix_metal) and the making
 * cost / sold totals of every barcode invoiced in the range.
 */
class SalesFixingStats
{
    public static function compute(?string $from, ?string $to): array
    {
        $fromdate = todbdate($from, '1970-01-01');
        $todate = todbdate($to, date('Y-m-d'));

        $rownetsales = DB::table('tbl_invoice')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('invoicetype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $rownetpurchase = DB::table('tbl_bill')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('billtype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $rowamountfixed = DB::table('tbl_fix_metal')
            ->selectRaw('sum(amount) as amountfixed, sum(pweight) as quantityrebought')
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        // The legacy per-row loop, as one aggregate (rows whose barcode no longer exists were skipped).
        $making = DB::selectOne(
            'SELECT coalesce(sum(t1.totalmaking), 0) as totalout, coalesce(sum(b.unitmaking * b.gweight), 0) as totalin
             FROM tbl_invoice_details t1
             JOIN tbl_invoice t2 ON t1.invoice_id = t2.id
             JOIN tbl_item_barcode b ON b.id = t1.item_details_id
             WHERE t2.date BETWEEN ? AND ? AND t1.item_details_id != 0',
            [$fromdate, $todate]
        );

        $netsales = (float) ($rownetsales->netsales ?? 0);
        $netsalesm = (float) ($rownetsales->netsalesm ?? 0);
        $netpurchase = (float) ($rownetpurchase->netsales ?? 0);
        $netpurchasem = (float) ($rownetpurchase->netsalesm ?? 0);
        $amountfixed = (float) ($rowamountfixed->amountfixed ?? 0);
        $quantityrebought = (float) ($rowamountfixed->quantityrebought ?? 0);
        $totalin = (float) ($making->totalin ?? 0);
        $totalout = (float) ($making->totalout ?? 0);

        return [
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

    public static function html(?string $from, ?string $to): HtmlString
    {
        $s = self::compute($from, $to);
        $a = (int) cfg('amount_accuracy');
        $w = (int) cfg('weight_accuracy');
        $cur = e((string) fetchcurrencyabb(1));

        $cell = fn (string $label, string $value) => '<div style="padding:.25rem .75rem .25rem 0"><div style="font-size:.75rem;opacity:.7">'.$label.'</div><div style="font-weight:700">'.$value.'</div></div>';

        $html = '<div style="display:flex;flex-wrap:wrap;gap:0 1rem">'
            .$cell('Period', e(date('d/M/Y', strtotime($s['from']))).' - '.e(date('d/M/Y', strtotime($s['to']))))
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
