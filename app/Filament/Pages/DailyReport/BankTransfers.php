<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use Illuminate\Support\Facades\DB;

/**
 * dailyreport.php "Bank Transfer" section (tbl_bank_transfer).
 *
 * The legacy query was NOT branch filtered in SQL; instead each row was skipped
 * when neither the "from" nor the "to" account belongs to the selected branch
 * (`if($branch != 0 && to.branch != $branch && from.branch != $branch) continue;`).
 * The "branch" sentinel of DailyreportController (every branch) skips nothing.
 * Both amounts are printed with the *to* account's currency, as in legacy.
 * The section has no total row.
 */
class BankTransfers extends ReportSection
{
    protected static ?string $heading = 'Bank Transfer';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];

        foreach (chronological_order(DB::table('tbl_bank_transfer')->whereBetween('date', $range))->get() as $rowtransfer) {
            $from = DB::table('tbl_account')->select('currency', 'branch')->where('id', $rowtransfer->from_bank_account)->first();
            $to = DB::table('tbl_account')->select('currency', 'branch')->where('id', $rowtransfer->to_bank_account)->first();

            if ($branch !== 'branch' && (int) $branch != 0
                && (int) ($to->branch ?? 0) != (int) $branch
                && (int) ($from->branch ?? 0) != (int) $branch) {
                continue;
            }

            $currency = $to->currency ?? 0;

            $rows[] = [
                '_id' => (int) $rowtransfer->id,
                'id' => self::bold((string) $rowtransfer->id),
                'from' => e((string) fetchaccountname($rowtransfer->from_bank_account)),
                'from_amount' => self::money($rowtransfer->amount, $currency),
                'to' => e((string) fetchaccountname($rowtransfer->to_bank_account)),
                'to_amount' => self::money($rowtransfer->to_amount, $currency),
                'memo' => e((string) $rowtransfer->memo),
            ];
        }

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Transfer #'),
            self::cell('from', 'From'),
            self::cell('from_amount', 'Amount'),
            self::cell('to', 'To'),
            self::cell('to_amount', 'Amount'),
            self::cell('memo', 'Memo')->wrap(),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => BankTransferResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => BankTransferResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
