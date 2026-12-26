<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Support\LegacyOptions;
use App\Services\PartyBalancesBySalesman as Report;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Added after the port: Party Balances split by the user who created each movement (the
 * creator of the document, not the invoice's Salesman). The figures come from
 * App\Services\PartyBalancesBySalesman, shared with the Classic page /partybalancesbysalesman:
 * per party the users add up to its Party Balances figure ("Party total"), and with Salesman
 * All the grand total equals the Party Balances grand total for the same date and branch.
 *
 * Opened with the Party Balances permission. A branch user always sees their own branch.
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, Support\HasMetalTabs), as
 * on Party Balances: "All metals" (first) shows the money and one gram column per metal ("Gold Balance (g)"
 * …, never one total of different metals; Party total names each metal), a metal tab that metal's grams per user.
 */
class PartyBalancesBySalesman extends ReportPage
{
    use HasMetalTabs;

    protected static ?string $navigationLabel = 'Party Balances by Salesman';

    protected static ?string $title = 'Party Balances by Salesman';

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    // the same sort as Party Balances: listed right after it (discovery order)
    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'party-balances-by-salesman';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('partybalances');
    }

    public function getSubheading(): ?string
    {
        return 'Each party\'s balance split by the user who created each movement. Movements with no creator, positions and cheques paid from or to a party are under "'.Report::SYSTEM_LABEL.'"; openings count under the user who recorded them.';
    }

    public function mount(): void
    {
        // hide zeros and today unless the URL says otherwise
        $this->filters = array_merge(['todate' => date('Y-m-d'), 'hidezero' => true], $this->filters ?? []);

        parent::mount();
    }

    /** Money is the point: "All metals" (currency balances only) comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The tabs are the metals of the branch picked (every metal for all branches). */
    protected function metalTabsBranch(): int|string|null
    {
        return Report::branch($this->filter('branch'));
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

    protected function filterComponents(): array
    {
        $components = [
            DatePicker::make('todate')->label('As of')->native(false)->displayFormat('d/m/Y'),
            Select::make('salesman')
                ->label('Salesman')
                ->options(fn () => Report::salesmanOptions())
                ->placeholder('All')
                ->searchable(),
        ];

        // the branch picker only appears for a user who sees every branch (legacy rule)
        if (Legacy::branch() == 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All');
        }

        $components[] = Toggle::make('hidezero')->label('Hide zero balances')->default(true);

        return $components;
    }

    /** @return array<array<string, mixed>> */
    public function rows(): array
    {
        $todate = is_string($this->filter('todate')) && $this->filter('todate') !== '' ? $this->filter('todate') : null;
        $report = Report::build(
            $todate,
            Report::branch($this->filter('branch')),
            Report::salesman($this->filter('salesman')),
            (bool) ($this->filter('hidezero') ?? true),
            $this->metalTabs(),
        );

        return self::tableRows($report);
    }

    /**
     * The report as table rows: every party row of a user, then the user's TOTAL, then the grand total.
     *
     * @return array<array<string, mixed>>
     */
    public static function tableRows(array $report): array
    {
        // "All metals": no single gram figure (the metal key is dropped at the end) but metal_<id> per metal
        $grams = $report['show_metal'] ?? true;
        $metalcolumns = $grams ? [] : ($report['metal_columns'] ?? []);
        $partyTotal = fn (float $metal, string $money, array $metals = []): string => ($grams ? self::weight($metal).' / ' : '')
            .implode('', array_map(fn (int $id) => e($metalcolumns[$id]).' '.self::weight($metals[$id] ?? 0.0).' / ', array_keys($metalcolumns)))
            .$money;
        $cells = function (array $metals, bool $bold = false) use ($metalcolumns): array {
            $ordered = [];
            foreach ($metalcolumns as $id => $label) {
                $ordered[$id] = (float) ($metals[$id] ?? 0.0);
            }

            return PartyBalances::metalCells($ordered, $bold);
        };

        $rows = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $r) {
                $rows[] = [
                    '_id' => $r['party'],
                    '_todate' => $report['todate'],
                    'salesman' => self::bold(e($group['name'])),
                    'type' => e($r['type']),
                    'name' => self::bold(e($r['branchname'])).' : '.e($r['partyname']).' ('.e($r['currencyabb']).')',
                    'metal' => self::weight($r['metal']),
                    ...$cells($r['metals'] ?? []),
                    'currency' => self::amount($r['currency'], self::amountAccuracy(), $r['currencyabb']),
                    'party_total' => '<span style="opacity:.7">'
                        .$partyTotal($r['party_metal'], self::amount($r['party_currency'], self::amountAccuracy(), $r['currencyabb']), $r['party_metals'] ?? []).'</span>',
                ];
            }
            $rows[] = [
                'salesman' => self::bold(e($group['name'])),
                'type' => '',
                'name' => self::bold('TOTAL '.e($group['name'])),
                'metal' => self::bold(self::weight($group['metal'])),
                ...$cells($group['metals'] ?? [], true),
                'currency' => self::bold(self::baseMoney($group['currency'])),
                'party_total' => '',
            ];
        }

        $rows[] = [
            'salesman' => '',
            'type' => '',
            'name' => self::bold('GRAND TOTAL'),
            'metal' => self::bold(self::weight($report['metal'])),
            ...$cells($report['metals'] ?? [], true),
            'currency' => self::bold(self::baseMoney($report['currency'])),
            'party_total' => self::bold($partyTotal($report['party_metal'], self::baseMoney($report['party_currency']), $report['party_metals'] ?? [])),
        ];

        if (! $grams) {
            $rows = array_map(fn (array $row): array => array_diff_key($row, ['metal' => true]), $rows);
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        $tabs = $this->metalTabs();

        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('salesman', 'Salesman'),
                self::cell('type', 'Type'),
                self::cell('name', 'Party')->wrap()
                    ->url(fn (array $record): ?string => isset($record['_id']) && PartyStatement::canAccess()
                        ? PartyStatement::getUrl(['party' => $record['_id'], 'todate' => $record['_todate']])
                        : null),
                // "All metals": a gram column per metal; a metal tab names its metal
                ...PartyBalances::metalColumns($tabs),
                self::cell('currency', 'Currency Balance'),
                self::cell('party_total', 'Party total'),
            ]);
    }
}
