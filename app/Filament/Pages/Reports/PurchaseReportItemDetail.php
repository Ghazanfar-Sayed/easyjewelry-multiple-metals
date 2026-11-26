<?php

namespace App\Filament\Pages\Reports;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for purchasereportbyitemdetail.php
 * (PurchasereportbyitemdetailController) — every bill line of one item in the
 * date range, opened from the "By Item" tab of the Purchase Report.
 *
 * Like the legacy page it runs no validatepermission(); the branch sentinel of
 * the join ("t1.branch = t1.branch" for an all-branches user) is the only scope.
 */
class PurchaseReportItemDetail extends ReportDetailPage
{
    protected static ?string $title = 'Purchase Report By Item Detail';

    protected static ?string $slug = 'reports/purchases/item';

    protected static string $detailTab = 'item';

    protected ?object $rowitem = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('purchasereportbyitemdetail');
    }

    public static function tabsPage(): string
    {
        return PurchaseReport::class;
    }

    protected function loadRecord(): void
    {
        $this->rowitem = DB::table('tbl_item')->where('id', $this->recordId)->first();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->rowitem->item_code ?? '';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('date', 'Date & Time')->color('danger'),
                self::typeColumn(),
                self::cell('bill', 'Bill ID'),
                self::cell('item_code', 'Item Code'),
                self::cell('qty', 'Quantity')->alignEnd(),
                self::cell('gweight', 'G.Weight')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('pweight', 'P.Weight')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('amount', 'Amount')->alignEnd(),
                self::cell('purchaser', 'Purchaser'),
                self::cell('creator', 'Creator'),
                self::cell('branch', 'Branch'),
            ])
            ->recordActions([
                Action::make('bill')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => filled($record['_bill'] ?? null)
                        ? self::billUrl($record['_bill'])
                        : null)
                    ->visible(fn (array $record): bool => filled($record['_bill'] ?? null)),
            ]);
    }

    /** @return array<array<string, mixed>> */
    public function rows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        // Legacy: the "branch" sentinel became "t1.branch" (i.e. "t1.branch = t1.branch").
        $branchsql = branch_sql('t1.branch', Legacy::sessionBranch());

        $rows = [];
        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        // Legacy did not reset $type per row: it carries over between rows.
        $type = 0;

        // a metal tab: the item only when it is of that metal, with its line's own quantity and weights
        $lines = $this->metalId() !== null;

        foreach (Metal::whereMetal(DB::table('tbl_item')->where('id', $this->recordId), $this->metalId())->get() as $rowitem) {
            // Same "select *" join as the legacy page: the columns of tbl_bill (t1) shadow
            // those of tbl_bill_details (t2) with the same name, exactly as PDO did.
            $purchases = DB::select(
                'select *, t2.total as totalitem, t2.quantity as linequantity, t2.gweight as linegweight, t2.pweight as linepweight from tbl_bill_details t2 INNER JOIN tbl_bill t1 where (t1.date between ? and ?) AND '.VoidedDocument::notVoidedSql('t1')." AND t1.id = t2.bill_id AND item_id=? AND {$branchsql} ORDER BY t1.date, t1.created_at, t1.id, t2.id",
                [$fromdate, $todate, $rowitem->id]
            );

            foreach ($purchases as $rowpurchase) {
                $qty = (float) ($lines ? $rowpurchase->linequantity : $rowpurchase->quantity);
                $pweight = (float) ($lines ? $rowpurchase->linepweight : $rowpurchase->pweight);
                $gweight = (float) ($lines ? $rowpurchase->linegweight : $rowpurchase->gweight);

                $totalqty += $qty;
                $totalpweight += $pweight;
                $totalgweight += $gweight;
                $totalamount += ((float) $rowpurchase->totalitem * (float) $rowpurchase->exchangerate);

                if ((int) $rowpurchase->billtype === 1 || (int) $rowpurchase->billtype === 2) {
                    $type = (int) $rowpurchase->billtype;
                }

                $rows[] = [
                    '_bill' => (int) $rowpurchase->id,
                    '_type' => $type,
                    'date' => self::legacyDate($rowpurchase->date, $rowpurchase->created_at),
                    'type' => self::typeLabel($type),
                    'bill' => self::bold(e((string) $rowpurchase->id)),
                    'item_code' => self::bold(e((string) $rowitem->item_code)),
                    'qty' => number_format($qty, 0).' <b>PC(s)</b>',
                    'gweight' => self::weight($gweight),
                    'pweight' => self::weight($pweight),
                    // the legacy cell printed t2.total WITHOUT the exchange rate, in the
                    // bill's own currency, while the footer adds the converted amounts up
                    'amount' => self::money($rowpurchase->totalitem, $rowpurchase->currency),
                    'purchaser' => self::bold(e((string) fetchusername($rowpurchase->purchaser))),
                    'creator' => e((string) fetchusername($rowpurchase->creator)),
                    'branch' => self::bold(e((string) fetchbranchname($rowpurchase->branch))),
                ];
            }
        }

        // legacy <tfoot>
        $rows[] = [
            'qty' => self::bold(number_format($totalqty, 0).' <b>PC(s)</b>'),
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'amount' => self::bold(self::baseMoney($totalamount)),
        ];

        return $rows;
    }
}
