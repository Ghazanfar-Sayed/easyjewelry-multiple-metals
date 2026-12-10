<?php

namespace App\Filament\Pages\Reports;

use App\Models\Account;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for accountbalances.php ("Account Balances"): the
 * fetchaccountbal() balance of every account of the visible branch(es) over the
 * chosen date range, with the grand total converted to the base currency.
 *
 * Legacy rules reproduced:
 *  - Opening Balance Equities (type 10) are skipped;
 *  - an account whose type is not 1..10 keeps the *previous* row's type label
 *    (the legacy if/elseif chain never reset $type);
 *  - the grand total multiplies each balance by
 *    number_format(fetchcurrencyexchangerate(), amount_accuracy).
 *
 * The legacy markup printed the ID and the name twice (7 <td> against 6 <th>);
 * only one Type / Subtype / ID / Name set is rendered here.
 */
class AccountBalances extends ReportPage
{
    protected static ?string $navigationLabel = 'Account Balances';

    protected static ?string $title = 'Account Balances';

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'account-balances';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('accountbalances');
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
            // accountbalances.php had no such toggle; on (= every account, as in
            // legacy) is the default so the page opens with the legacy rows.
            Toggle::make('showzero')
                ->label('Show zero balances')
                ->default(true),
        ];
    }

    /** @return array<array<string, mixed>> */
    public static function rows(?string $fromdate, ?string $todate, bool $showzero): array
    {
        // every party / account balance of this report in a few grouped queries
        BalanceCache::warmAccounts($fromdate, $todate);

        $amountAccuracy = self::amountAccuracy();

        $accounts = branch_scope(DB::table('tbl_account'), 'branch', Legacy::sessionBranch())->get();

        $rows = [];
        $totalbalance = 0;
        $type = ''; // legacy: carried over from the previous iteration for unknown types

        foreach ($accounts as $rowaccount) {
            if ((int) $rowaccount->type == 10) {
                continue; // Opening Balance Equities are skipped
            }
            if (accounttypename($rowaccount->type) !== '') {
                $type = accounttypename($rowaccount->type);
            }

            $balance = fetchaccountbal($rowaccount->id, $fromdate, $todate)[1];

            // capital prints as capital, and the total of what the company has and owes leaves it out
            if ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                $balance = Account::capital((float) $balance);
            } else {
                $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amountAccuracy));
                // Premium & Discount prints sell − buy (the total above keeps the ledger's sign)
                $balance = Account::shownBalance($rowaccount, (float) $balance);
            }

            if (! $showzero && (float) number_format((float) $balance, $amountAccuracy) == 0) {
                continue;
            }

            $issub = (int) $rowaccount->type != (int) $rowaccount->parentcategory;

            $rows[] = [
                '_id' => (int) $rowaccount->id,
                'type' => self::bold(e($type)),
                'subtype' => $issub ? self::bold(e((string) fetchsubaccountname($rowaccount->parentcategory))) : '-',
                'account' => self::bold((string) $rowaccount->id),
                'name' => self::bold(e((string) fetchbranchname($rowaccount->branch))).' : '
                    .e((string) $rowaccount->name).' ('.e((string) fetchcurrencyabb($rowaccount->currency)).')',
                'balance' => self::money($balance, $rowaccount->currency),
            ];
        }

        // legacy <tfoot>
        $rows[] = [
            'type' => '',
            'subtype' => '',
            'account' => '',
            'name' => self::bold('GRAND TOTAL (without capital)'),
            'balance' => self::bold(self::baseMoney($totalbalance)),
        ];

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => self::rows(
                is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
                is_string($this->filter('todate')) ? $this->filter('todate') : null,
                (bool) $this->filter('showzero'),
            ))
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('type', 'Type'),
                self::cell('subtype', 'Subtype'),
                self::cell('account', 'ID'),
                self::cell('name', 'Name')->wrap(),
                self::cell('balance', 'Balance'),
            ])
            ->recordActions([
                Action::make('statement')
                    ->label('Statement')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (array $record) => AccountStatement::getUrl(['account' => $record['_id']]))
                    ->visible(fn (array $record) => ($record['_id'] ?? null) !== null),
            ]);
    }
}
