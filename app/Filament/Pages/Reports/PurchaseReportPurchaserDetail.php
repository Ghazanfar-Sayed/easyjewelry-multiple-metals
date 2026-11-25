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
 * Filament replacement for purchasereportbypurchaserdetail.php
 * (PurchasereportbypurchaserdetailController) — every bill of one purchaser in
 * the date range, opened from the "By Purchaser" tab of the Purchase Report.
 */
class PurchaseReportPurchaserDetail extends ReportDetailPage
{
    protected static ?string $title = 'Purchase Report By Purchaser Detail';

    protected static ?string $slug = 'reports/purchases/purchaser';

    protected static string $detailTab = 'purchaser';

    protected ?object $rowpurchaser = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('purchasereportbypurchaserdetail');
    }

    public static function tabsPage(): string
    {
        return PurchaseReport::class;
    }

    protected function loadRecord(): void
    {
        $this->rowpurchaser = DB::table('tbl_user')->where('userid', $this->recordId)->first();

        // legacy validatepermission($sessionbranch, $rowuser->branch)
        validatepermission(Legacy::sessionBranch(), $this->rowpurchaser->branch ?? null);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->rowpurchaser->username ?? '';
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
            ->where('purchaser', $this->recordId))
            ->get();

        foreach ($bills as $rowbill) {
            $metalpurchase = 0;
            $currencypurchase = 0;

            if ((int) $rowbill->billtype === 1) {
                $metalpurchase = (float) $rowbill->totalpweight;
                // the unfix row shows subtotalmaking here, not totalmaking
                $currencypurchase = (float) $rowbill->subtotalmaking;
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
