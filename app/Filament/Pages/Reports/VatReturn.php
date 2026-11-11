<?php

namespace App\Filament\Pages\Reports;

use App\Services\VatReturnService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VatPeriods;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = 'VAT Return';

    protected static ?string $title = 'VAT Return (VAT 201)';

    protected static string|UnitEnum|null $navigationGroup = 'VAT Reports';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports/vat-return';

    protected string $view = 'filament.pages.reports.vat-return';

    public int $year;

    /** index of the period in VatPeriods::periods() of $year */
    public int $period = 0;

    /** @var array{boxes: array<string, array<string, float|string>>, adjustments: array<string, float|string>} */
    public array $manual = ['boxes' => [], 'adjustments' => []];

    public ?string $openBox = null;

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
        $live = app(VatReturnService::class)->compute($from, $to, $this->manual);

        if ($this->isFiled()) {
            // the filed boxes, with today's lines behind them for the drill-down
            return json_decode($this->saved()->boxes_json, true) + ['lines' => $live['lines'], 'warnings' => []];
        }

        return $live;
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

    protected function getHeaderActions(): array
    {
        // FTA plan F13: the VAT return file (a draft's file is marked DRAFT)
        $file = fn (string $format): string => url('/vatreturnfile?year='.$this->year.'&period='.$this->period.'&format='.$format);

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
        ];
    }

    private function loadManual(): void
    {
        [, $from, $to] = $this->current();
        $saved = app(VatReturnService::class)->manual($from, $to);
        $this->manual = ['boxes' => $saved['boxes'] ?? [], 'adjustments' => $saved['adjustments'] ?? []];
    }
}
