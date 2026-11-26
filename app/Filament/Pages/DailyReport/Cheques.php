<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Support\ChequePayment;
use Illuminate\Support\Facades\DB;

/** dailyreport.php "Cheques" section (tbl_expense_main). */
class Cheques extends ReportSection
{
    protected static ?string $heading = 'Cheques';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $chequetotalamount = 0;

        $expenses = chronological_order(branch_scope(DB::table('tbl_expense_main')->whereBetween('date', $range), 'branch', $branch))->get();

        foreach ($expenses as $rowexpense) {
            $chequetotalamount += ((float) $rowexpense->total * (float) $rowexpense->exchangerate);

            $rows[] = [
                '_id' => (int) $rowexpense->id,
                'id' => self::bold((string) $rowexpense->id),
                // a Credit Party cheque has no bank: it names the party it is owed to
                'bank' => self::bold(e((string) (ChequePayment::isCredit($rowexpense->payment_mode ?? null)
                    ? ChequePayment::creditText($rowexpense->party)
                    : fetchaccountname($rowexpense->expense_account)))),
                'memo' => e((string) $rowexpense->memo),
                'amount' => self::money($rowexpense->total, $rowexpense->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'amount' => self::bold(self::baseMoney($chequetotalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Cheque #'),
            self::cell('bank', 'Bank'),
            self::cell('memo', 'Memo')->wrap(),
            self::cell('amount', 'Amount'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => ExpenseResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => ExpenseResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
