<?php

namespace App\Filament\Pages\Reports;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for partybalances.php ("Reports > Party Balances"):
 * the metal and currency balance of every retail (1), business (2) and online
 * (5) party of the visible branch(es), computed with fetchpartbal(), with a
 * TOTAL row whenever the party type changes and a grand total at the end.
 *
 * Legacy rules reproduced:
 *  - only the *To* date reaches fetchpartbal(); the From input of the legacy
 *    filter bar was echoed back but never used;
 *  - "Show Zero" off (the default) hides a party whose two balances both
 *    round to zero — but such a party still counts towards the totals;
 *  - the grand currency total converts every balance with
 *    number_format(fetchcurrencyexchangerate(), amount_accuracy), while the
 *    per-type TOTAL row adds the raw currency balances up.
 */
class PartyBalances extends ReportPage
{
    protected static ?string $navigationLabel = 'Party Balances';

    protected static ?string $title = 'Party Balances';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'party-balances';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('partybalances');
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker()
                ->helperText('Legacy quirk: only the To date changes the balances.'),
            self::toDatePicker(),
            Toggle::make('showzero')
                ->label('Show zero balances')
                ->default(false),
        ];
    }

    /** Legacy party type names (tbl_party.type). */
    public static function typeName(int|string|null $type): string
    {
        return match ((int) $type) {
            2 => 'Business',
            3 => 'Partners',
            4 => 'Equities',
            5 => 'Online',
            default => 'Retail',
        };
    }

    /** @return array<array<string, mixed>> */
    public static function rows(?string $todate, bool $showzero): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())
            ->where(function ($q) {
                $q->where('type', 1)->orWhere('type', 2)->orWhere('type', 5);
            })
            ->orderBy('type', 'asc')
            ->get();

        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        $nextpartytype = '';
        $rowpartytotalg = 0;
        $rowpartytotalc = 0;

        foreach ($parties as $rowparty) {
            $totaltr = ($nextpartytype != $rowparty->type && $nextpartytype !== '');

            $balances = fetchpartbal($rowparty->id, $todate);
            $metalbalance = $balances[1];
            $currencybalance = $balances[2];

            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amountAccuracy));

            if ($totaltr) {
                $rows[] = self::totalRow(self::typeName($nextpartytype), $rowpartytotalg, $rowpartytotalc);
                $rowpartytotalg = 0;
                $rowpartytotalc = 0;
            }

            $nextpartytype = $rowparty->type;

            $rowpartytotalg += $metalbalance;
            $rowpartytotalc += $currencybalance;

            if (! $showzero
                && (float) number_format($currencybalance, $amountAccuracy) == 0
                && (float) number_format($metalbalance, $weightAccuracy) == 0) {
                continue;
            }

            $rows[] = [
                '_id' => (int) $rowparty->id,
                'type' => self::bold(e(self::typeName($rowparty->type))),
                'name' => self::bold(e((string) fetchbranchname($rowparty->branch))).' : '
                    .e((string) fetchpartyname($rowparty->id)).' ('.e((string) fetchcurrencyabb($rowparty->currency)).')',
                'metal' => self::weight($metalbalance),
                'currency' => self::money($currencybalance, $rowparty->currency),
            ];
        }

        // legacy printed the last type's TOTAL only when one of its sums was > 0
        if ($rowpartytotalg > 0 || $rowpartytotalc > 0) {
            $rows[] = self::totalRow(self::typeName($nextpartytype), $rowpartytotalg, $rowpartytotalc);
        }

        // legacy <tfoot>
        $rows[] = [
            'type' => '',
            'name' => self::bold('GRAND TOTAL'),
            'metal' => self::bold(self::weight($totalmetalbalance)),
            'currency' => self::bold(self::baseMoney($totalcurrencybalance)),
        ];

        return $rows;
    }

    /** @return array<string, mixed> */
    protected static function totalRow(string $type, float $metal, float $currency): array
    {
        return [
            'type' => self::bold(e($type)),
            'name' => self::bold('TOTAL'),
            'metal' => self::bold(self::weight($metal)),
            'currency' => self::bold(self::baseMoney($currency)),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => self::rows(
                is_string($this->filter('todate')) ? $this->filter('todate') : null,
                (bool) $this->filter('showzero'),
            ))
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('type', 'Type'),
                self::cell('name', 'Name')->wrap(),
                self::cell('metal', 'Metal Balance'),
                self::cell('currency', 'Currency Balance'),
            ])
            ->recordActions([
                Action::make('statement')
                    ->label('Statement')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (array $record) => url('/partystatement?id='.$record['_id']))
                    ->visible(fn (array $record) => ($record['_id'] ?? null) !== null),
            ]);
    }
}
