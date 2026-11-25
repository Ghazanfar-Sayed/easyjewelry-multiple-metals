<?php

namespace App\Filament\Pages\Reports;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for purchasereportbybranchdetail.php
 * (PurchasereportbybranchdetailController) — every bill of one branch in the
 * date range, opened from the "By Branch" tab of the Purchase Report.
 */
class PurchaseReportBranchDetail extends ReportDetailPage
{
    protected static ?string $title = 'Purchase Report By Branch Detail';

    protected static ?string $slug = 'reports/purchases/branch';

    protected static string $detailTab = 'branch';

    protected ?object $rowbranch = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('purchasereportbybranchdetail');
    }

    public static function tabsPage(): string
    {
        return PurchaseReport::class;
    }

    /** The metal tabs are the metals of the branch shown. */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->recordId;
    }

    protected function loadRecord(): void
    {
        // legacy validatepermission($sessionbranch, $id)
        validatepermission(Legacy::sessionBranch(), $this->recordId);

        $this->rowbranch = DB::table('tbl_branch')->where('id', $this->recordId)->first();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->rowbranch->name ?? '';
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
                self::cell('party', 'Party Name')->wrap(),
                self::cell('metalpurchase', 'Metal Amount')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('currencypurchase', 'Currency Amount')->alignEnd(),
                self::cell('totalpurchase', 'Total Amount')->alignEnd(),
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

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        $bills = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('branch', $this->recordId))
            ->get();

        foreach ($bills as $rowbill) {
            $metalpurchase = 0;
            $currencypurchase = 0;

            if ((int) $rowbill->billtype === 1) {
                $metalpurchase = (float) $rowbill->totalpweight;
                $currencypurchase = (float) $rowbill->totalmaking;
            } elseif ((int) $rowbill->billtype === 2) {
                $currencypurchase = (float) $rowbill->total;
            }

            $totalpurchase = (float) $rowbill->total;

            $totalmetalpurchase += $metalpurchase;
            $totalcurrencypurchase += $currencypurchase;
            $totaltotalpurchase += $totalpurchase;

            $rows[] = [
                '_bill' => (int) $rowbill->id,
                '_type' => (int) $rowbill->billtype,
                'date' => self::legacyDate($rowbill->date, $rowbill->created_at),
                'type' => self::typeLabel($rowbill->billtype),
                'bill' => self::bold(e((string) $rowbill->id)),
                'party' => e((string) fetchpartyname($rowbill->party)),
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::money($currencypurchase, $rowbill->currency),
                'totalpurchase' => self::money($totalpurchase, $rowbill->currency),
                'purchaser' => self::bold(e((string) fetchusername($rowbill->purchaser))),
                'creator' => e((string) fetchusername($rowbill->creator)),
                'branch' => self::bold(e((string) fetchbranchname($rowbill->branch))),
            ];
        }

        // legacy <tfoot> — the totals are labelled with the base currency even though
        // each row's figures are in that bill's own currency.
        $rows[] = [
            'metalpurchase' => self::bold(self::weight($totalmetalpurchase)),
            'currencypurchase' => self::bold(self::baseMoney($totalcurrencypurchase)),
            'totalpurchase' => self::bold(self::baseMoney($totaltotalpurchase)),
        ];

        return $rows;
    }
}
