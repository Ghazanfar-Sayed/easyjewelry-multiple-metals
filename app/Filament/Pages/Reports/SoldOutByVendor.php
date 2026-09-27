<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for soldoutreportbyvendor.php (SoldoutreportbyvendorController) —
 * "Reports > Sold Out": every invoiced barcode of the date range grouped by the vendor
 * (party) of the document the barcode came in with, plus the Shopify product link when
 * the barcode is a SKU of the shop.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - the query is the *second* one of the legacy file (the first COALESCE/CASE query was
 *    overwritten before it ever ran) and is NOT branch-scoped;
 *  - in_type 2 / 6 … match none of the if/elseif branches, so the row reuses the previous
 *    row's source table and "In Type" label;
 *  - tbl_opening has no "party" column: the legacy PDO call failed silently and the vendor
 *    stayed empty, which fetchpartyname() then resolved to " ";
 *  - the Shopify index is built from variants[0].sku of every product (shopifyapicall
 *    'products.json'); the link is the hard-coded https://sasjewels.com/products/<handle>
 *    of the legacy view;
 *  - the legacy list was grouped on the (hidden) vendor column and ordered by vendor
 *    descending; here the vendor column stays visible and the rows keep that order.
 */
class SoldOutByVendor extends ReportPage
{
    use PaginatesRowArrays;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Sold Out';

    protected static ?string $title = 'Sold Out Report By Vendor';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'reports/sold-out-by-vendor';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    /** Every row of the report, built once per request and then paged. */
    protected ?array $rows = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('soldoutreportbyvendor');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction()];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function rows(): array
    {
        return $this->rows ??= self::build(
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
        );
    }

    /**
     * SoldoutreportbyvendorController::index().
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?string $getfromdate, ?string $gettodate): array
    {
        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $sql = 'SELECT ib.barcode, ib.in_type, ib.in_ref_id'
            .' FROM tbl_invoice_details t2'
            .' INNER JOIN tbl_invoice t1 ON t1.id = t2.invoice_id'
            .' INNER JOIN tbl_item_barcode ib ON ib.id = t2.item_details_id'
            .' WHERE t2.item_details_id != 0 AND t1.date BETWEEN ? AND ?';

        $items = DB::select($sql, [$fromdate, $todate]);

        $sold_items = [];

        // Legacy only assigned $tablename / $name inside the if/elseif chain, so an
        // unknown in_type reused the previous row's values.
        $tablename = null;
        $name = null;

        // per-request cache of the document -> party lookups
        $parties = [];

        foreach ($items as $rowitem) {
            if ($rowitem->in_type == 1) {
                $tablename = 'tbl_bill';
                $name = 'Metal Purchase';
            } elseif ($rowitem->in_type == 3) {
                $tablename = 'tbl_exchange_metal';
                $name = 'Metal Exchange';
            } elseif ($rowitem->in_type == 4) {
                $tablename = 'tbl_opening';
                $name = 'Metal Opening';
            } elseif ($rowitem->in_type == 5) {
                $tablename = 'tbl_transfer_metal';
                $name = 'Metal Transfer';
            } elseif ($rowitem->in_type == 7) {
                $tablename = 'tbl_sales_return';
                $name = 'Metal Sales Return';
            }

            $party = null;
            if ($tablename !== null) {
                $key = $tablename.'#'.$rowitem->in_ref_id;
                if (! array_key_exists($key, $parties)) {
                    try {
                        $parties[$key] = DB::table($tablename)->where('id', $rowitem->in_ref_id)->value('party');
                    } catch (QueryException) {
                        // Legacy PDO silently returned false when the table had no "party" column.
                        $parties[$key] = null;
                    }
                }
                $party = $parties[$key];
            }

            $sold_items[$party ?? ''][] = [
                'barcode' => $rowitem->barcode,
                'in_type' => $name,
                'in_ref_id' => $rowitem->in_ref_id,
            ];
        }

        $skuIndex = [];

        $products = shopifyapicall('products.json');

        foreach ($products->products as $product) {
            $sku = trim((string) ($product->variants[0]->sku ?? '')); // Ensure no spaces
            if (! empty($sku)) {
                $skuIndex[$sku] = ['product_url' => $product->handle ?? ''];
            }
        }

        $names = [];
        $rows = [];

        foreach ($sold_items as $vendor => $vendoritems) {
            $vendorname = $names[$vendor] ??= (string) fetchpartyname($vendor);

            foreach ($vendoritems as $item) {
                $rows[] = [
                    'vendor' => $vendorname,
                    'barcode' => (string) $item['barcode'],
                    'in_type' => (string) $item['in_type'],
                    'in_ref_id' => $item['in_ref_id'],
                    'product_url' => isset($skuIndex[$item['barcode']])
                        ? 'https://sasjewels.com/products/'.$skuIndex[$item['barcode']]['product_url']
                        : null,
                ];
            }
        }

        // legacy DataTables rowGroup on the vendor column + "order": [0,'desc']
        // A paginated list needs a total order, otherwise a row could shift between pages when
        // MySQL returns the rows in a different order: the legacy sort key is kept first and a
        // unique column breaks the ties (which the legacy page left to the DB / DataTables).
        usort($rows, fn (array $a, array $b) => [(string) $b['vendor'], $a['barcode']]
            <=> [(string) $a['vendor'], $b['barcode']]);

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            // legacy "paging: false" is the "all" option; see Support\PaginatesRowArrays
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->rows(), $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->columns([
                TextColumn::make('vendor')->label('Vendor')->weight('bold')->wrap(),
                TextColumn::make('barcode')->label('Barcode'),
                TextColumn::make('in_type')->label('In Type')->weight('bold'),
                TextColumn::make('in_ref_id')->label('In Ref ID'),
            ])
            ->recordActions([
                Action::make('website')
                    ->label('Website')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => $record['product_url'], shouldOpenInNewTab: true)
                    ->visible(fn (array $record): bool => filled($record['product_url'])),
            ]);
    }
}
