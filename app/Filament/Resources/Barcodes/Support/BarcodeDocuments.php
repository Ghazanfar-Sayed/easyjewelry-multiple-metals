<?php

namespace App\Filament\Resources\Barcodes\Support;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\DB;

/**
 * The tbl_item_barcode.in_type / out_type maps every legacy barcode list
 * repeated inline (viewbarcodes.php, viewitemsbylocation.php,
 * barcodeitemsshow.php, makingpnlbybarcode.php): the document table the
 * barcode came in / went out with, the label the legacy printed and — new in
 * the Filament UI — a link to that document.
 *
 * Legacy quirk NOT reproduced: viewbarcodes.php never reset $tablename / $name /
 * $nameout / $idout between rows, so an unknown in_type kept the *previous*
 * row's label. tbl_item_barcode only ever holds in_type 1/3/4/5/7 and
 * out_type 0/2/3/5/6, so the carry-over can never be observed; here an unknown
 * type simply prints nothing.
 */
class BarcodeDocuments
{
    /** in_type => [document table, legacy label] */
    public const IN_TYPES = [
        1 => ['tbl_bill', 'Metal Purchase'],
        3 => ['tbl_exchange_metal', 'Metal Exchange'],
        4 => ['tbl_opening', 'Metal Opening'],
        5 => ['tbl_transfer_metal', 'Metal Transfer'],
        7 => ['tbl_sales_return', 'Metal Sales Return'],
    ];

    /** out_type => [document table, legacy label] (0 = still in stock) */
    public const OUT_TYPES = [
        2 => ['tbl_invoice', 'Metal Invoice'],
        3 => ['tbl_exchange_metal', 'Metal Exchange'],
        5 => ['tbl_transfer_metal', 'Metal Transfer'],
        6 => ['tbl_purchase_return', 'Metal Purchase Return'],
    ];

    public static function inLabel(int|string|null $type): string
    {
        return self::IN_TYPES[(int) $type][1] ?? '';
    }

    /** Legacy printed "-" for a barcode that never left. */
    public static function outLabel(int|string|null $type): string
    {
        if ((int) $type === 0) {
            return '-';
        }

        return self::OUT_TYPES[(int) $type][1] ?? '';
    }

    /** select date from <table> where id = <id>, cached per request. */
    public static function documentDate(?string $table, int|string|null $id): ?string
    {
        if ($table === null || ! $id) {
            return null;
        }

        static $cache = [];

        $key = $table.'#'.$id;

        return $cache[$key] ??= DB::table($table)->where('id', (int) $id)->value('date');
    }

    public static function inDate(int|string|null $type, int|string|null $id): ?string
    {
        return self::documentDate(self::IN_TYPES[(int) $type][0] ?? null, $id);
    }

    public static function outDate(int|string|null $type, int|string|null $id): ?string
    {
        if ((int) $type === 0) {
            return null;
        }

        return self::documentDate(self::OUT_TYPES[(int) $type][0] ?? null, $id);
    }

    /**
     * The Filament document page of a resource when it already exists, the
     * classic (ported AdminLTE) page otherwise — same guard as
     * Reports\TabbedReportPage::invoiceUrl().
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    protected static function resourceUrl(string $resource, string $page, int|string $id, string $classic): string
    {
        return array_key_exists($page, $resource::getPages())
            ? $resource::getUrl($page, ['record' => $id])
            : url($classic.'?id='.$id);
    }

    /** "In ID" link. Metal Transfer (5) has no single-document page, legacy had none either. */
    public static function inUrl(int|string|null $type, int|string|null $id): ?string
    {
        if (! $id) {
            return null;
        }

        return match ((int) $type) {
            // retail (enterbill / enterbill1 / Create Bill) and wholesale bills both create
            // in_type 1 barcodes, and tbl_bill keeps no retail / wholesale flag (billtype is
            // Unfix 1 / Fix 2): the wholesale view opens any bill and adds the per-line unit
            // making and the count of pieces that can no longer be touched
            1 => array_key_exists('view-wholesale', BillResource::getPages())
                ? BillResource::getUrl('view-wholesale', ['record' => $id])
                : url('/viewbillwholesale?id='.$id),
            3 => self::resourceUrl(ExchangeMetalResource::class, 'view', $id, '/viewexchangemetal'),
            4 => self::resourceUrl(OpeningResource::class, 'view', $id, '/viewopening'),
            7 => self::resourceUrl(SalesReturnResource::class, 'view', $id, '/viewsalesreturn'),
            default => null,
        };
    }

    /** "Out ID" link. */
    public static function outUrl(int|string|null $type, int|string|null $id): ?string
    {
        if (! $id) {
            return null;
        }

        return match ((int) $type) {
            2 => self::resourceUrl(InvoiceResource::class, 'view', $id, '/viewinvoice'),
            3 => self::resourceUrl(ExchangeMetalResource::class, 'view', $id, '/viewexchangemetal'),
            6 => self::resourceUrl(PurchaseReturnResource::class, 'view', $id, '/viewpurchasereturn'),
            default => null,
        };
    }

    /** The legacy barcodeitemsshow.php ?type= mapping (used by the print-batch page). */
    public const BATCH_TYPES = [
        1 => ['tbl_bill', 'Bill'],
        11 => ['tbl_bill', 'Bill'],
        3 => ['tbl_exchange_metal', 'Exchange'],
        33 => ['tbl_exchange_metal', 'Exchange'],
        4 => ['tbl_opening', 'Opening'],
        44 => ['tbl_opening', 'Opening'],
        7 => ['tbl_sales_return', 'Sales Return'],
        77 => ['tbl_sales_return', 'Sales Return'],
    ];
}
