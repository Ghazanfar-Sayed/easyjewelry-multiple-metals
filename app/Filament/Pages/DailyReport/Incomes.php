<?php

namespace App\Filament\Pages\DailyReport;

use App\Support\IncomeDocument;
use App\Support\IncomeLedger;
use Illuminate\Support\Facades\DB;

/**
 * "Income Debit / Credit" section (tbl_income_main, App\Support\IncomeDocument; port-era, after Cheques):
 * each document of the day with its party, direction and total. The section total is in the base
 * currency, signed as the party moves: a Credit party document (income given back) counts minus.
 */
class Incomes extends ReportSection
{
    protected static ?string $heading = 'Income Debit / Credit';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $totalamount = 0;

        $documents = chronological_order(branch_scope(DB::table(IncomeDocument::MAIN_TABLE)->whereBetween('date', $range), 'branch', $branch))->get();

        foreach ($documents as $rowincome) {
            $totalamount += IncomeDocument::partySign($rowincome->direction) * (float) $rowincome->total * (float) $rowincome->exchangerate;

            $rows[] = [
                '_id' => (int) $rowincome->id,
                'id' => self::bold(IncomeDocument::number($rowincome->id)),
                'party' => self::bold(e(trim((string) fetchpartyname($rowincome->party)))),
                'direction' => e(IncomeLedger::typeLabel($rowincome->direction)),
                'memo' => e(IncomeLedger::reference($rowincome)),
                'amount' => self::money($rowincome->total, $rowincome->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'amount' => self::bold(self::baseMoney($totalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Number'),
            self::cell('party', 'Party'),
            self::cell('direction', 'Type'),
            self::cell('memo', 'Reference / Memo')->wrap(),
            self::cell('amount', 'Amount'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => IncomeLedger::panelUrl($record['_id'])),
        ];
    }
}
