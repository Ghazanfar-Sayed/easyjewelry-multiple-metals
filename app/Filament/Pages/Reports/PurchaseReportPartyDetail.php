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
 * Filament replacement for purchasereportbypartydetail.php
 * (PurchasereportbypartydetailController) — every bill of one party in the date
 * range, opened from the "By Party" tab of the Purchase Report.
 */
class PurchaseReportPartyDetail extends ReportDetailPage
{
    protected static ?string $title = 'Purchase Report By Party Detail';

    protected static ?string $slug = 'reports/purchases/party';

    protected static string $detailTab = 'party';

    protected ?object $rowparty = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('purchasereportbypartydetail');
    }

    public static function tabsPage(): string
    {
        return PurchaseReport::class;
    }

    protected function loadRecord(): void
    {
        // legacy bug kept as is: the page compares the session branch with the PARTY id
        // (validatepermission($sessionbranch, $id)), not with the party's branch.
        validatepermission(Legacy::sessionBranch(), $this->recordId);

        $this->rowparty = DB::table('tbl_party')->where('id', $this->recordId)->first();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return fetchpartyname($this->rowparty->id ?? null);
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
                self::cell('currencypurchaseprimary', 'Currency Amount (Primary)')->alignEnd(),
                self::cell('totalpurchase', 'Total Amount')->alignEnd(),
                self::cell('totalpurchaseprimary', 'Total Amount (Primary)')->alignEnd(),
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
        $totalcurrencypurchaseprimary = 0;
        $totaltotalpurchase = 0;
        $totaltotalpurchaseprimary = 0;

        $bills = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('party', $this->recordId))
            ->get();

        foreach ($bills as $rowbill) {
            $metalpurchase = 0;
            $currencypurchase = 0;
            $currencypurchaseprimary = 0;

            if ((int) $rowbill->billtype === 1) {
                $metalpurchase = (float) $rowbill->totalpweight;
                $currencypurchase = (float) $rowbill->totalmaking;
                $currencypurchaseprimary = (float) $rowbill->totalmaking * (float) $rowbill->exchangerate;
            } elseif ((int) $rowbill->billtype === 2) {
                $currencypurchase = (float) $rowbill->total;
                $currencypurchaseprimary = (float) $rowbill->total * (float) $rowbill->exchangerate;
            }

            $totalpurchase = (float) $rowbill->total;
            $totalpurchaseprimary = (float) $rowbill->total * (float) $rowbill->exchangerate;

            $totalmetalpurchase += $metalpurchase;
            $totalcurrencypurchase += $currencypurchase;
            $totalcurrencypurchaseprimary += $currencypurchaseprimary;
            $totaltotalpurchase += $totalpurchase;
            $totaltotalpurchaseprimary += $totalpurchaseprimary;

            $rows[] = [
                '_bill' => (int) $rowbill->id,
                '_type' => (int) $rowbill->billtype,
                'date' => self::legacyDate($rowbill->date, $rowbill->created_at),
                'type' => self::typeLabel($rowbill->billtype),
                'bill' => self::bold(e((string) $rowbill->id)),
                'party' => e((string) fetchpartyname($rowbill->party)),
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::money($currencypurchase, $rowbill->currency),
                'currencypurchaseprimary' => self::baseMoney($currencypurchaseprimary),
                'totalpurchase' => self::money($totalpurchase, $rowbill->currency),
                'totalpurchaseprimary' => self::baseMoney($totalpurchaseprimary),
                'purchaser' => self::bold(e((string) fetchusername($rowbill->purchaser))),
                'creator' => e((string) fetchusername($rowbill->creator)),
                'branch' => self::bold(e((string) fetchbranchname($rowbill->branch))),
            ];
        }

        // legacy <tfoot> — the two non-primary totals carry the PARTY's currency
        $rows[] = [
            'metalpurchase' => self::bold(self::weight($totalmetalpurchase)),
            'currencypurchase' => self::bold(self::money($totalcurrencypurchase, $this->rowparty->currency ?? null)),
            'currencypurchaseprimary' => self::bold(self::baseMoney($totalcurrencypurchaseprimary)),
            'totalpurchase' => self::bold(self::money($totaltotalpurchase, $this->rowparty->currency ?? null)),
            'totalpurchaseprimary' => self::bold(self::baseMoney($totaltotalpurchaseprimary)),
        ];

        return $rows;
    }
}
