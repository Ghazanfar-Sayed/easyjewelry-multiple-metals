<?php

namespace App\Filament\Pages\Reports\DashboardTest;

use App\Filament\Pages\Reports\AccountStatement;
use App\Models\Account;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/** dashboardtest.php bank-account pane: fetchaccountbal() of every type 1 account. */
class BankAccounts extends Pane
{
    protected static ?string $heading = 'Bank Accounts';

    public static function rows(): array
    {
        $amountAccuracy = self::amountAccuracy();
        // every balance of this pane in a few grouped queries
        BalanceCache::warmAccounts(null, null);

        $rows = [];
        $totalbalance = 0;

        foreach (branch_scope(DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES), 'branch', Legacy::sessionBranch())->get() as $rowacc) {
            $balance = fetchaccountbal($rowacc->id)[1];
            $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowacc->currency), $amountAccuracy));

            $rows[] = [
                '_id' => (int) $rowacc->id,
                'name' => self::bold(e((string) fetchbranchname($rowacc->branch))).' : '
                    .e((string) $rowacc->name).' ('.e((string) fetchcurrencyabb($rowacc->currency)).')',
                'balance' => self::money($balance, $rowacc->currency),
            ];
        }

        // legacy <tfoot>
        $rows[] = [
            'name' => self::bold('TOTAL'),
            'balance' => self::bold(self::baseMoney($totalbalance)),
        ];

        return $rows;
    }

    public function paneColumns(): array
    {
        return [
            self::cell('name', 'Name')->wrap(),
            self::cell('balance', 'Balance'),
        ];
    }

    protected function paneRowActions(): array
    {
        return [
            Action::make('statement')
                ->label('Statement')
                ->icon(Heroicon::OutlinedEye)
                ->color('info')
                ->url(fn (array $record) => AccountStatement::getUrl(['account' => $record['_id']]))
                ->visible(fn (array $record) => ($record['_id'] ?? null) !== null),
        ];
    }
}
