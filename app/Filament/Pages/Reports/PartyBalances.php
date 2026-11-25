<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Models\PartyType;
use App\Services\PartyBalanceService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTabs;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for partybalances.php ("Reports > Party Balances"):
 * the metal and currency balance of every customer / supplier party (every party type that
 * is not a Partners & Equities type — legacy: retail 1, business 2, online 5) of the visible
 * branch(es), computed with fetchpartbal(), with a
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
 *
 * Deviation: a party type with no party listed prints no TOTAL row; legacy printed one of zeros.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, Support\HasMetalTabs), "All
 * metals" first. "All metals" shows the currency balance and one gram column per metal the branch trades
 * ("Gold Balance (g)", "Silver Balance (g)" …, keys metal_<metal type id>, PartyBalanceService::metalBalances()),
 * each with its own type and grand totals — never one figure adding grams of different metals; "Show zero"
 * off hides a party with no money and no grams of any metal. A metal tab shows that metal's pure-gram
 * balance beside the currency balance, its totals of that metal only, and hides a party whose two figures
 * are both zero. A branch trading one metal has no tab bar and the
 * report as before. Twin: PartybalancesController.
 */
class PartyBalances extends ReportPage
{
    use HasMetalTabs;

    protected static ?string $navigationLabel = 'Party Balances';

    protected static ?string $title = 'Party Balances';

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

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

    /** Money is the point: "All metals" (currency balances only) comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The metal tabs above the filter bar and the list. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.pages.reports.report-tabs')
                    ->viewData(fn (): array => ['tabs' => $this->metalTabLinks()])
                    ->visible(fn (): bool => $this->metalTabs()->show()),
                EmbeddedSchema::make('filtersForm'),
                EmbeddedTable::make(),
            ]);
    }

    /** Party type name (tbl_party_type). */
    public static function typeName(int|string|null $type): string
    {
        return PartyType::name($type);
    }

    /**
     * The rows of the report; $tabs is the open metal tab (null, or a single metal without a tab bar:
     * the lumped metal balance, as before the metal types).
     *
     * @return array<array<string, mixed>>
     */
    public static function rows(?string $todate, bool $showzero, ?MetalTabs $tabs = null): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())
            // legacy: types 1, 2, 5 — now every type that is not a partner type
            ->whereIn('type', PartyType::regularIds())
            ->orderBy('type', 'asc')
            ->get();

        // one grouped query per table for every party, instead of fetchpartbal() per party
        $allbalances = fetchpartbals($parties->pluck('id'), $todate);
        // a metal tab: that metal's grams; "All metals": a gram column per metal (metal_<id>)
        $all = $tabs !== null && $tabs->show() && $tabs->isAll();
        $metal = $tabs !== null && $tabs->show() ? $tabs->metal() : null;
        $metalcolumns = $all ? $tabs->metals() : [];
        $nometals = array_fill_keys(array_keys($metalcolumns), 0.0);
        // (on "All metals" too: a party still holding grams of any metal is no zero party)
        $metalbalances = $metal !== null || $all ? PartyBalanceService::metalBalances($parties->pluck('id'), $todate) : [];
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');
        $branchnames = DB::table('tbl_branch')->pluck('name', 'id');

        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;
        $totalmetals = $nometals;

        $nextpartytype = '';
        $rowpartytotalg = 0;
        $rowpartytotalc = 0;
        $rowpartytotalm = $nometals;
        $rowpartylisted = false;

        foreach ($parties as $rowparty) {
            $totaltr = ($nextpartytype != $rowparty->type && $nextpartytype !== '');

            $balances = $allbalances[(int) $rowparty->id];
            $metalbalance = match (true) {
                $all => 0.0,
                $metal !== null => (float) ($metalbalances[(int) $rowparty->id][$metal] ?? 0.0),
                default => $balances[1],
            };
            $currencybalance = $balances[2];
            $partymetals = [];
            foreach ($metalcolumns as $id => $label) {
                $partymetals[$id] = (float) ($metalbalances[(int) $rowparty->id][$id] ?? 0.0);
                $totalmetals[$id] += $partymetals[$id];
            }

            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) ($currencies[(int) $rowparty->currency]->exchange_rate ?? 0), $amountAccuracy));

            if ($totaltr) {
                if ($rowpartylisted) {
                    $rows[] = self::totalRow(self::typeName($nextpartytype), $rowpartytotalg, $rowpartytotalc, $rowpartytotalm);
                }
                $rowpartytotalg = 0;
                $rowpartytotalc = 0;
                $rowpartytotalm = $nometals;
                $rowpartylisted = false;
            }

            $nextpartytype = $rowparty->type;

            $rowpartytotalg += $metalbalance;
            $rowpartytotalc += $currencybalance;
            foreach ($partymetals as $id => $grams) {
                $rowpartytotalm[$id] += $grams;
            }

            $nometal = $all
                ? collect($metalbalances[(int) $rowparty->id] ?? [])->every(fn (float $grams) => (float) number_format($grams, $weightAccuracy) == 0)
                : (float) number_format($metalbalance, $weightAccuracy) == 0;

            if (! $showzero
                && (float) number_format($currencybalance, $amountAccuracy) == 0
                && $nometal) {
                continue;
            }

            $rowpartylisted = true;

            $currencyabb = $currencies[(int) $rowparty->currency]->currency_abbreviation ?? null;

            $rows[] = [
                '_id' => (int) $rowparty->id,
                'type' => self::bold(e(self::typeName($rowparty->type))),
                'name' => self::bold(e((string) ($branchnames[(int) $rowparty->branch] ?? ''))).' : '
                    .e($rowparty->party_name.' '.$rowparty->contact_number).' ('.e((string) $currencyabb).')',
                'metal' => self::weight($metalbalance),
                ...self::metalCells($partymetals),
                'currency' => self::amount($currencybalance, $amountAccuracy, $currencyabb),
            ];
        }

        // legacy printed the last type's TOTAL only when one of its sums was > 0 ("All metals": any metal's)
        if ($rowpartylisted && ($rowpartytotalg > 0 || $rowpartytotalc > 0 || max([0, ...array_values($rowpartytotalm)]) > 0)) {
            $rows[] = self::totalRow(self::typeName($nextpartytype), $rowpartytotalg, $rowpartytotalc, $rowpartytotalm);
        }

        // legacy <tfoot>
        $rows[] = [
            'type' => '',
            'name' => self::bold('GRAND TOTAL'),
            'metal' => self::bold(self::weight($totalmetalbalance)),
            ...self::metalCells($totalmetals, true),
            'currency' => self::bold(self::baseMoney($totalcurrencybalance)),
        ];

        // "All metals": the metal_<id> columns instead of the one Metal Balance
        return $all ? array_map(fn (array $row): array => array_diff_key($row, ['metal' => true]), $rows) : $rows;
    }

    /**
     * @param  array<int, float>  $metals  metal type id => pure grams ("All metals"; empty elsewhere)
     * @return array<string, mixed>
     */
    protected static function totalRow(string $type, float $metal, float $currency, array $metals = []): array
    {
        return [
            'type' => self::bold(e($type)),
            'name' => self::bold('TOTAL'),
            'metal' => self::bold(self::weight($metal)),
            ...self::metalCells($metals, true),
            'currency' => self::bold(self::baseMoney($currency)),
        ];
    }

    /**
     * The "All metals" gram cells: metal_<metal type id> => that metal's grams.
     *
     * @param  array<int, float>  $metals
     * @return array<string, string>
     */
    public static function metalCells(array $metals, bool $bold = false): array
    {
        $cells = [];
        foreach ($metals as $id => $grams) {
            $cells['metal_'.$id] = $bold ? self::bold(self::weight($grams)) : self::weight($grams);
        }

        return $cells;
    }

    /**
     * The gram columns of the open tab: one per metal on "All metals" ("Gold Balance (g)" …), else the
     * one metal column ("<Metal> Balance", or "Metal Balance" without a tab bar).
     *
     * @return list<TextColumn>
     */
    public static function metalColumns(MetalTabs $tabs): array
    {
        if ($tabs->show() && $tabs->isAll()) {
            $columns = [];
            foreach ($tabs->metals() as $id => $label) {
                $columns[] = self::cell('metal_'.$id, $label.' Balance (g)');
            }

            return $columns;
        }

        return [self::cell('metal', $tabs->show() ? $tabs->label().' Balance' : 'Metal Balance')];
    }

    public function table(Table $table): Table
    {
        $tabs = $this->metalTabs();

        return $table
            ->records(fn (): array => self::rows(
                is_string($this->filter('todate')) ? $this->filter('todate') : null,
                (bool) $this->filter('showzero'),
                $tabs,
            ))
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('type', 'Type'),
                self::cell('name', 'Name')->wrap(),
                // "All metals": a gram column per metal; a metal tab names its metal
                ...self::metalColumns($tabs),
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
