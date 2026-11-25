<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Support\DailyReportMetals;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\DB;

/**
 * dailyreport.php "Metal Transactions" section (tbl_transaction_metal_main with
 * the summed tbl_transaction_metal details). No total row in legacy.
 * The legacy type cell was <font color=red>Pay</font> /
 * <font color=green>Receive</font> — rendered here as a Filament badge.
 * The grams per metal when more than one metal has grams (DailyReportMetals), by the
 * metal of each line's item.
 */
class MetalTransactions extends ReportSection
{
    protected static ?string $heading = 'Metal Transactions';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];

        // the voucher has no created_at of its own: its time is that of its first line
        $payments = branch_scope(DB::table('tbl_transaction_metal_main')->whereBetween('date', $range), 'branch', $branch)
            ->orderBy('date')
            ->orderBy(DB::table('tbl_transaction_metal')->selectRaw('min(created_at)')->whereColumn('transaction_metal_id', 'tbl_transaction_metal_main.id'))
            ->orderBy('id')
            ->get();
        $lines = self::perMetal($branch, $metal) ? DailyReportMetals::lines('tbl_transaction_metal', 'transaction_metal_id', $payments->pluck('id'), ['gweight', 'pweight']) : [];
        $split = self::splitMetals($metal, $lines);

        foreach ($payments as $rowpayment) {
            $parts = DailyReportMetals::only($lines[(int) $rowpayment->id] ?? [], $metal);
            if ($metal !== null && $parts === []) {
                continue;
            }

            $detail = DB::table('tbl_transaction_metal')->where('transaction_metal_id', $rowpayment->id)
                ->selectRaw('sum(quantity) as tqty, sum(gweight) as tgweight, sum(pweight) as tpweight')->first();

            $rows[] = [
                '_id' => (int) $rowpayment->id,
                'type' => match ((int) $rowpayment->type) {
                    1 => 'Pay', 2 => 'Receive', default => null
                },
                'party' => self::bold(e((string) fetchpartyname($rowpayment->party))),
                'to_party' => self::bold(e((int) $rowpayment->to_party !== 0 ? (string) fetchpartyname($rowpayment->to_party) : '-')),
                'ref' => e((string) $rowpayment->transactionrefnumber),
                'gweight' => $split ? self::metalWeight(DailyReportMetals::column($parts, 'gweight')) : self::weight($detail->tgweight ?? 0),
                'pweight' => $split ? self::metalWeight(DailyReportMetals::column($parts, 'pweight')) : self::weight($detail->tpweight ?? 0),
            ];
        }

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            TextColumn::make('type')->label('Type')->badge()
                ->color(fn ($state) => $state === 'Pay' ? 'danger' : 'success'),
            self::cell('party', 'Party'),
            self::cell('to_party', 'To Party'),
            self::cell('ref', 'Transaction Ref'),
            self::cell('gweight', 'G.Weight(g)'),
            self::cell('pweight', 'P.Weight(g)'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => TransactionMetalResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => TransactionMetalResource::editUrl($record['_id'])),
        ];
    }
}
