<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\TrialBalanceService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Reports > General Ledger" (FTA plan F14; QuickBooks has the same report): every posting of the
 * period, account by account, with the balance at the start, a running balance and the closing
 * balance — the Trial Balance's postings line by line (TrialBalanceService::ledger()), so the two
 * reports agree. The classic page /generalledger shows the same.
 */
class GeneralLedger extends Page
{
    use ExportsReport;
    use HasPropertyFilters;

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?string $navigationLabel = 'General Ledger';

    protected static ?string $title = 'General Ledger';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reports/general-ledger';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $account = null;

    /** @var array{key: string, ledger: array}|null the ledger of this request (the filter and the list both use it) */
    private ?array $built = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    public function mount(): void
    {
        $this->fromdate ??= date('Y-m-01');
        $this->todate ??= date('Y-m-d');
    }

    protected function getHeaderActions(): array
    {
        return [$this->exportAction()];
    }

    public function ledger(): array
    {
        $branch = Legacy::branch() != 0 ? Legacy::branch() : ($this->branch ?: null);
        $key = $this->fromdate.'|'.$this->todate.'|'.$branch;

        if (($this->built['key'] ?? null) !== $key) {
            $this->built = ['key' => $key, 'ledger' => app(TrialBalanceService::class)->ledger($this->fromdate, $this->todate, $branch, true)];
        }

        return $this->built['ledger'];
    }

    /** @return array<int|string, string> */
    public function branches(): array
    {
        return Legacy::branch() == 0 ? LegacyOptions::branches() : [];
    }

    protected function filterComponents(): array
    {
        return [
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
            Select::make('branch')
                ->label('Branch')
                ->placeholder('All')
                ->options(fn () => $this->branches())
                ->visible(fn () => $this->branches() !== []),
            Select::make('account')
                ->label('Account')
                ->placeholder('All accounts')
                ->options(fn () => collect($this->ledger()['accounts'])->mapWithKeys(fn ($a) => [$a['id'] => $a['id'].' · '.$a['name']])->all())
                ->searchable(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                Section::make()
                    ->schema([
                        View::make('partials.general-ledger')
                            ->viewData(fn () => [
                                'ledger' => $this->ledger(),
                                'money' => fn (float $v): string => number_format($v, (int) cfg('amount_accuracy')),
                                'only' => $this->account,
                            ]),
                    ]),
            ]);
    }
}
