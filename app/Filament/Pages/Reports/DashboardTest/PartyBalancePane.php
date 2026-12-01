<?php

namespace App\Filament\Pages\Reports\DashboardTest;

use App\Filament\Pages\Reports\PartyStatement;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * dashboardtest.php "Wholesale" (tbl_party.type 2) / "Retail" (type 1) panes:
 * fetchpartbal() with no date limit, plus the pane totals (the currency total
 * converted with number_format(fetchcurrencyexchangerate(), amount_accuracy)).
 */
abstract class PartyBalancePane extends Pane
{
    protected static int $partyType;

    public static function rows(): array
    {
        $amountAccuracy = self::amountAccuracy();
        // every balance of this pane in a few grouped queries
        BalanceCache::warmParties(null);

        $rows = [];
        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        foreach (branch_scope(DB::table('tbl_party')->where('type', static::$partyType), 'branch', Legacy::sessionBranch())->get() as $rowparty) {
            $bal = fetchpartbal($rowparty->id);
            $metalbalance = $bal[1];
            $currencybalance = $bal[2];

            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amountAccuracy));

            $rows[] = [
                '_id' => (int) $rowparty->id,
                'name' => self::bold(e((string) fetchbranchname($rowparty->branch))).' : '
                    .e((string) $rowparty->party_name).' ('.e((string) fetchcurrencyabb($rowparty->currency)).')',
                'metal' => self::weight($metalbalance),
                'currency' => self::money($currencybalance, $rowparty->currency),
            ];
        }

        // legacy <tfoot>
        $rows[] = [
            'name' => self::bold('TOTAL'),
            'metal' => self::bold(self::weight($totalmetalbalance)),
            'currency' => self::bold(self::baseMoney($totalcurrencybalance)),
        ];

        return $rows;
    }

    public function paneColumns(): array
    {
        return [
            self::cell('name', 'Name')->wrap(),
            self::cell('metal', 'Metal Balance'),
            self::cell('currency', 'Currency Balance'),
        ];
    }

    protected function paneRowActions(): array
    {
        return [
            Action::make('statement')
                ->label('Statement')
                ->icon(Heroicon::OutlinedEye)
                ->color('info')
                ->url(fn (array $record) => PartyStatement::getUrl(['party' => $record['_id']]))
                ->visible(fn (array $record) => ($record['_id'] ?? null) !== null),
        ];
    }
}
