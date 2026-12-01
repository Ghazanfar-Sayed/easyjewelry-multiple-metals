<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Services\CorporateTaxService;
use App\Services\Reports\ReportFile;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use RuntimeException;
use UnitEnum;

/**
 * UAE Corporate Tax of a tax year (App\Services\CorporateTaxService): the computation from the books
 * (all branches), the add-back / deduction lines, losses brought forward and the Small Business Relief
 * election kept as a draft, and "Post provision" (administrators) writing one journal
 * Dr Corporate Tax Expense / Cr Corporate Tax Payable. The classic page /corporatetax shows the same.
 *
 * @property-read Schema $form
 */
class CorporateTax extends Page
{
    use ExportsReport;
    use HasPropertyFilters;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = 'Corporate Tax';

    protected static ?string $title = 'Corporate Tax';

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'reports/corporate-tax';

    protected string $view = 'filament.pages.reports.corporate-tax';

    public int $year;

    /** @var array{addbacks?: array, deductions?: array, losses_bf?: mixed, sbr_elected?: mixed}|null */
    public ?array $data = [];

    /** @var array{key: string, ct: array}|null */
    private ?array $computed = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        // ?year= (the link of a locked provision journal), otherwise the current tax year
        $year = (int) request()->query('year');
        $this->year = $year >= 2000 && $year <= 2100 ? $year : $this->service()->currentYear();
        $this->loadAdjustments();
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('year')
                ->label('Tax year')
                ->options(function (): array {
                    $years = range(max($this->service()->currentYear() + 1, $this->year), min(2023, $this->year));

                    return array_combine($years, array_map(fn (int $y): string => 'FY '.$y, $years));
                })
                ->selectablePlaceholder(false),
            Text::make(fn (): string => match (true) {
                (bool) ($this->saved()->posted_at ?? null) => 'Provision posted',
                (bool) $this->saved() => 'Draft',
                default => 'Not saved',
            })
                ->badge()
                ->color(fn (): string => match (true) {
                    (bool) ($this->saved()->posted_at ?? null) => 'success',
                    (bool) $this->saved() => 'warning',
                    default => 'gray',
                }),
            Text::make('The tax year is named after the year it ends in and starts in the month set in Settings > General. Every branch is included.')
                ->color('gray')
                ->columnSpanFull(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $line = fn (string $name, string $label): Repeater => Repeater::make($name)
            ->label($label)
            ->schema([
                TextInput::make('description')->label('Description')->maxLength(200)->live(onBlur: true)->columnSpan(2),
                TextInput::make('amount')->label('Amount')->numeric()->step(0.01)->live(onBlur: true),
            ])
            ->columns(3)
            ->defaultItems(0)
            ->addActionLabel('Add line')
            ->reorderable(false)
            ->live();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Adjustments')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        $line('addbacks', 'Add-backs (non-deductible expenses)'),
                        $line('deductions', 'Deductions (exempt income, reliefs)'),
                        TextInput::make('losses_bf')
                            ->label('Tax losses brought forward')
                            ->numeric()->minValue(0)->step(0.01)
                            ->live(onBlur: true)
                            ->helperText('Relief is capped at 75% of the taxable income before losses.'),
                        // the checkbox in the Small Business Relief box (partials.corporate-tax) binds to it
                        Hidden::make('sbr_elected'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                Section::make()
                    ->schema([
                        View::make('partials.corporate-tax')
                            ->viewData(fn (): array => [
                                'ct' => $this->computation(),
                                'saved' => $this->saved(),
                                'money' => $this->money(...),
                                'sbrInput' => fn (): string => 'wire:model.live="data.sbr_elected"',
                            ]),
                    ]),
                EmbeddedSchema::make('form'),
            ]);
    }

    /** Export: the financial year of the computation shown. */
    protected function exportPeriod(): string
    {
        $ct = $this->computation();

        return 'FY '.$this->year.' · '.ReportFile::periodLabel($ct['period_from'] ?? null, $ct['period_to'] ?? null);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('admin.print.corporate-tax', ['year' => $this->year]))
                ->openUrlInNewTab(),
            $this->exportAction(),

            Action::make('saveDraft')
                ->label('Save draft')
                ->icon(Heroicon::OutlinedDocumentCheck)
                ->action(fn () => $this->saveDraft()),

            Action::make('postProvision')
                ->label('Post provision')
                ->icon(Heroicon::OutlinedBookOpen)
                ->color('warning')
                // writes a journal: administrators only
                ->visible(fn (): bool => Legacy::role() === 1)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Post the Corporate Tax provision of FY '.$this->year.'?')
                ->modalDescription(fn (): string => 'A journal of '.$this->money($this->computation()['ct_due'])
                    .' dated '.date('d/m/Y', strtotime($this->computation()['period_to']))
                    .' (Dr '.CorporateTaxService::EXPENSE_ACCOUNT.', Cr '.CorporateTaxService::PAYABLE_ACCOUNT.'). A posted provision is updated, never doubled; with no CT due it is deleted.')
                ->action(fn () => $this->postProvision()),
        ];
    }

    public function saveDraft(): void
    {
        $this->service()->saveDraft($this->year, $this->data ?? [], Legacy::userId());
        $this->computed = null;
        Notification::make()->success()->title('Draft saved')->send();
    }

    public function postProvision(): void
    {
        abort_unless(Legacy::role() === 1, 403);

        try {
            $result = $this->service()->post($this->year, Legacy::userId(), $this->data ?? []);
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title('The provision was not posted')->body($e->getMessage())->send();

            return;
        }
        $this->computed = null;

        Notification::make()->success()->title(match ($result['action']) {
            'created' => 'Provision posted: journal #'.$result['journal_id'],
            'updated' => 'Provision updated: journal #'.$result['journal_id'],
            'deleted' => 'No Corporate Tax is due: the provision journal was deleted',
            default => 'No Corporate Tax is due: no journal was posted',
        })->send();
    }

    public function updatedYear(): void
    {
        $this->computed = null;
        $this->loadAdjustments();
    }

    public function saved(): ?object
    {
        return $this->service()->find($this->year);
    }

    /** The computation with the adjustments on the form, worked out once per render. */
    public function computation(): array
    {
        $key = json_encode([$this->year, $this->data]);
        if (($this->computed['key'] ?? null) !== $key) {
            $this->computed = ['key' => $key, 'ct' => $this->service()->compute($this->year, $this->data ?? [])];
        }

        return $this->computed['ct'];
    }

    protected function money(float $value): string
    {
        return number_format($value, (int) cfg('amount_accuracy'));
    }

    private function loadAdjustments(): void
    {
        $saved = $this->service()->adjustments($this->year);
        $this->form->fill([
            'addbacks' => $saved['addbacks'],
            'deductions' => $saved['deductions'],
            'losses_bf' => $saved['losses_bf'] ?: null,
            'sbr_elected' => $saved['sbr_elected'],
        ]);
    }

    private function service(): CorporateTaxService
    {
        return app(CorporateTaxService::class);
    }
}
