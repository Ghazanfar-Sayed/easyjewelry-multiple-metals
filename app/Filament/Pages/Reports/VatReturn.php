<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Services\Reports\ReportFile;
use App\Services\VatReturnService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VatPeriods;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use RuntimeException;
use UnitEnum;

/**
 * The VAT 201 return of a tax period (FTA plan F12, App\Services\VatReturnService): the boxes worked out
 * from the tax codes of the lines, each box opening the documents behind it, the hand-entered boxes
 * (tourist refunds, import corrections) and adjustments kept as a draft, and "Mark as filed" freezing
 * the return with the FTA's reference. The classic page /vatreturn shows the same table.
 */
class VatReturn extends Page
{
    use ExportsReport;
    use HasPropertyFilters;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = 'VAT Return';

    protected static ?string $title = 'VAT Return (VAT 201)';

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports/vat-return';

    protected string $view = 'filament.pages.reports.vat-return';

    public int $year;

    /** index of the period in VatPeriods::periods() of $year */
    public int $period = 0;

    /** @var array{boxes: array<string, array<string, float|string>>, adjustments: array<string, float|string>} */
    public array $manual = ['boxes' => [], 'adjustments' => []];

    public ?string $openBox = null;

    /** @var array{key: string, return: array}|null */
    private ?array $computed = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->year = (int) date('Y');
        // the period today is in
        foreach (VatPeriods::periods(null, $this->year) as $i => [, $from, $to]) {
            if (date('Y-m-d') >= $from && date('Y-m-d') <= $to) {
                $this->period = $i;
            }
        }
        $this->loadManual();
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('year')
                ->label('Year')
                ->options(fn () => array_combine($years = range((int) date('Y') + 1, (int) date('Y') - 6), $years))
                ->selectablePlaceholder(false),
            Select::make('period')
                ->label('Tax period')
                ->options(fn () => array_map(
                    fn (array $p): string => $p[0].' ('.date('d/m/Y', strtotime($p[1])).' – '.date('d/m/Y', strtotime($p[2])).')',
                    $this->periods(),
                ))
                ->selectablePlaceholder(false),
            Text::make(function (): string {
                $saved = $this->saved();

                return match (true) {
                    $saved && $saved->status === 'filed' => 'Filed '.date('d/m/Y', strtotime($saved->filed_on)).' · '.$saved->fta_reference,
                    $saved && $saved->status === 'reopened' => 'Reopened — not filed', // FTA plan R1.7
                    (bool) $saved => 'Draft',
                    default => 'Not saved',
                };
            })
                ->badge()
                ->color(fn (): string => match ($this->saved()->status ?? null) {
                    'filed' => 'success',
                    'reopened' => 'danger',
                    null => 'gray',
                    default => 'warning',
                }),
            Text::make('The tax periods follow the VAT Report\'s setting. Click a box number to see the documents behind it.')
                ->color('gray')
                ->columnSpanFull(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                Group::make(fn (): array => array_map(
                    fn (string $warning) => Callout::make()->description($warning)->warning(),
                    $this->vatReturn()['warnings'],
                )),
                Section::make()
                    ->schema([
                        View::make('partials.vat-return-table')
                            ->viewData(fn (): array => [
                                'return' => $this->vatReturn(),
                                'editable' => ! $this->isFiled(),
                                // the hand-entered boxes / adjustments (styled by .ej-vr-input in the page view)
                                'input' => fn (string $name, float $value): string => 'wire:model.blur="manual.'.$name.'" class="ej-vr-input"',
                                'open' => fn (string $box): string => 'wire:click="open(\''.$box.'\')"',
                                'money' => $this->money(...),
                            ]),
                    ]),
                // FTA plan R1.7: the earlier filings of a reopened return
                Section::make('Earlier filings of this return')
                    ->visible(fn (): bool => VatReturnService::history($this->saved()) !== [])
                    ->schema([
                        View::make('partials.vat-return-history')
                            ->viewData(fn (): array => ['history' => VatReturnService::history($this->saved()), 'money' => $this->money(...)]),
                    ]),
                Section::make(fn (): string => $this->openBox !== null ? 'Box '.$this->openBox.' — '.(VatReturnService::BOXES[$this->openBox][0] ?? '') : '')
                    ->visible(fn (): bool => $this->openBox !== null)
                    ->schema([
                        View::make('partials.vat-return-lines')
                            ->viewData(fn (): array => [
                                'lines' => $this->vatReturn()['lines'][$this->openBox] ?? [],
                                'money' => $this->money(...),
                            ]),
                    ]),
            ]);
    }

    protected function money(float $value): string
    {
        return number_format($value, (int) cfg('amount_accuracy'));
    }

    public function updatedYear(): void
    {
        $this->period = 0;
        $this->openBox = null;
        $this->loadManual();
    }

    public function updatedPeriod(): void
    {
        $this->openBox = null;
        $this->loadManual();
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> [label, from, to] */
    public function periods(): array
    {
        return VatPeriods::periods(null, $this->year);
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function current(): array
    {
        $periods = $this->periods();

        return $periods[$this->period] ?? $periods[0];
    }

    public function saved(): ?object
    {
        [, $from, $to] = $this->current();

        return app(VatReturnService::class)->find($from, $to);
    }

    public function isFiled(): bool
    {
        return ($this->saved()->status ?? null) === 'filed';
    }

    /** The return to show: as filed (frozen), or worked out now with the hand-entered figures. */
    public function vatReturn(): array
    {
        [, $from, $to] = $this->current();
        $saved = $this->saved();
        // worked out once per render (the warnings, the table and the drill-down all show it)
        $key = json_encode([$from, $to, $this->manual, $saved->status ?? null, $saved->boxes_json ?? null]);
        if (($this->computed['key'] ?? null) === $key) {
            return $this->computed['return'];
        }

        $live = app(VatReturnService::class)->compute($from, $to, $this->manual);

        // the filed boxes, with today's lines behind them for the drill-down
        $return = ($saved->status ?? null) === 'filed'
            ? json_decode($saved->boxes_json, true) + ['lines' => $live['lines'], 'warnings' => []]
            : $live;
        $this->computed = ['key' => $key, 'return' => $return];

        return $return;
    }

    public function open(string $box): void
    {
        $this->openBox = $this->openBox === $box ? null : $box;
    }

    public function saveDraft(): void
    {
        [, $from, $to] = $this->current();

        try {
            app(VatReturnService::class)->saveDraft($from, $to, $this->manual, Legacy::userId());
            Notification::make()->success()->title('Draft saved')->send();
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    /** Export: the period of the return shown. */
    protected function exportPeriod(): string
    {
        [, $from, $to] = $this->current();

        return ReportFile::periodLabel($from, $to);
    }

    protected function getHeaderActions(): array
    {
        // FTA plan F13: the VAT return file (a draft's file is marked DRAFT)
        $file = fn (string $format): string => route('admin.download.vat-return-file', ['year' => $this->year, 'period' => $this->period, 'format' => $format]);

        return [
            Action::make('fileXlsx')
                ->label('File (.xlsx)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn (): string => $file('xlsx')),
            Action::make('fileXml')
                ->label('File (.xml)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn (): string => $file('xml')),
            $this->exportAction(),

            Action::make('saveDraft')
                ->label('Save draft')
                ->icon(Heroicon::OutlinedDocumentCheck)
                ->hidden(fn (): bool => $this->isFiled())
                ->action(fn () => $this->saveDraft()),

            Action::make('markFiled')
                ->label('Mark as filed')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('warning')
                ->hidden(fn (): bool => $this->isFiled())
                // freezes the period: administrators only
                ->visible(fn (): bool => Legacy::role() === 1)
                ->modalDescription('The boxes are frozen as they are now and the period counts as filed: its documents can no longer be changed. Use it once the return is submitted on EmaraTax.')
                ->schema([
                    DatePicker::make('filed_on')->label('Filed on')->native(false)->displayFormat('d/m/Y')->default(date('Y-m-d'))->required(),
                    TextInput::make('fta_reference')->label('FTA reference')->maxLength(50)->required(),
                ])
                ->action(function (array $data): void {
                    [, $from, $to] = $this->current();
                    try {
                        app(VatReturnService::class)->markFiled($from, $to, $this->manual, (string) $data['filed_on'], (string) $data['fta_reference'], Legacy::userId());
                        Notification::make()->success()->title('VAT return marked as filed')->send();
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),

            // FTA plan R1.7: reopen a filed return — administrators, their password and a reason
            Action::make('reopen')
                ->label('Reopen')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('danger')
                ->visible(fn (): bool => $this->isFiled() && Legacy::role() === 1)
                ->modalHeading('Reopen the filed VAT return?')
                ->modalDescription(VatReturnService::REOPEN_WARNING)
                ->modalSubmitActionLabel('Reopen')
                ->schema([
                    TextInput::make('password')->label('Your password')->password()->revealable()->autocomplete('current-password')->required(),
                    Textarea::make('reason')->label('Reason for reopening')->rows(2)->maxLength(255)->required(),
                ])
                ->action(function (array $data, Action $action): void {
                    [, $from, $to] = $this->current();
                    try {
                        app(VatReturnService::class)->reopen($from, $to, Legacy::userId(), (string) $data['password'], (string) $data['reason']);
                        $this->loadManual();
                        Notification::make()->warning()->title('VAT return reopened')
                            ->body('The period is unlocked. The FTA still has the figures as filed: correct the books, then mark it as filed again.')->send();
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title('Not reopened')->body($e->getMessage())->send();
                        $action->halt();
                    }
                }),
        ];
    }

    private function loadManual(): void
    {
        [, $from, $to] = $this->current();
        $saved = app(VatReturnService::class)->manual($from, $to);
        $this->manual = ['boxes' => $saved['boxes'] ?? [], 'adjustments' => $saved['adjustments'] ?? []];
    }
}
