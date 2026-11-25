<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\Journals\JournalResource;
use Illuminate\Support\Facades\DB;

/** dailyreport.php "Journals" section (tbl_journal). */
class Journals extends ReportSection
{
    protected static ?string $heading = 'Journals';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $journaltotalamount = 0;

        $journals = chronological_order(branch_scope(DB::table('tbl_journal')->whereBetween('date', $range), 'branch', $branch))->get();

        foreach ($journals as $rowjournal) {
            $journaltotalamount += (float) $rowjournal->amount * (float) $rowjournal->exchangerate;

            $rows[] = [
                '_id' => (int) $rowjournal->id,
                'id' => self::bold((string) $rowjournal->id),
                'from' => self::accountLabel($rowjournal->from_account, (int) $rowjournal->from_party),
                'to' => self::accountLabel($rowjournal->to_account, (int) $rowjournal->to_party),
                'memo' => e((string) $rowjournal->memo),
                'amount' => self::money($rowjournal->amount, $rowjournal->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'amount' => self::bold(self::baseMoney($journaltotalamount)),
        ];

        return $rows;
    }

    /**
     * "Type > [Sub-account >] Name (Branch)" label of a journal leg, exactly as
     * DailyreportController::journalAccountLabel() builds it — including the
     * legacy quirk of passing the party's *currency* id to fetchbranchname().
     */
    public static function accountLabel(int|string|null $accountid, int $isparty): string
    {
        if ($isparty == 0) {
            $rowaccount = DB::table('tbl_account')->where('id', $accountid)->first();
            $typeacc = accounttypename($rowaccount->type ?? 0);

            if ((int) ($rowaccount->type ?? 0) === (int) ($rowaccount->parentcategory ?? 0)) {
                return '<b>'.e($typeacc).' > </b>'.e((string) fetchaccountname($accountid)).' ('.e((string) fetchbranchname($rowaccount->branch ?? 0)).')';
            }

            return '<b>'.e($typeacc).' > '.e((string) fetchsubaccountname($rowaccount->parentcategory ?? 0)).' > </b>'
                .e((string) fetchaccountname($accountid)).' ('.e((string) fetchbranchname($rowaccount->branch ?? 0)).')';
        }

        return '<b>Party > </b>'.e((string) fetchpartyname($accountid)).' ('.e((string) fetchbranchname(fetchpartycurrency($accountid))).')';
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Journal #'),
            self::cell('from', 'From')->wrap(),
            self::cell('to', 'To')->wrap(),
            self::cell('memo', 'Memo')->wrap(),
            self::cell('amount', 'Amount'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => JournalResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => JournalResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
