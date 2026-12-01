<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Services\FafExportService;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "VAT Reports > FTA Audit File" (FTA plan F15): the period's FAF — what it holds, the self-check and
 * the download (/admin/download/fta-audit-file, which keeps a copy and its SHA-256 like the classic /ftaauditfile).
 */
class FtaAuditFile extends Page implements HasTable
{
    use ExportsReport;
    use HasPropertyFilters;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?string $navigationLabel = 'FTA Audit File';

    protected static ?string $title = 'FTA Audit File';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/fta-audit-file';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    /** @var array{key: string, faf: array{0: array, 1: list<string>}}|null the file of this request */
    private ?array $built = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->fromdate ??= date('Y-01-01');
        $this->todate ??= date('Y-m-d');
    }

    /** @return array{0: array, 1: list<string>} the file's data and the self-check's problems */
    public function faf(): array
    {
        $key = $this->fromdate.'|'.$this->todate;
        if (($this->built['key'] ?? null) !== $key) {
            $service = app(FafExportService::class);
            $data = $service->build((string) $this->fromdate, (string) $this->todate);
            $this->built = ['key' => $key, 'faf' => [$data, $service->check($data)]];
        }

        return $this->built['faf'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download FAF (.csv)')
                ->icon('heroicon-o-arrow-down-tray')
                ->url(fn (): string => route('admin.download.fta-audit-file', ['fromdate' => $this->fromdate, 'todate' => $this->todate]))
                ->disabled(fn (): bool => $this->faf()[1] !== []),
            $this->exportAction(),
        ];
    }

    protected function filterComponents(): array
    {
        return [
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
        ];
    }

    /** The company block of the file. */
    private function company(string $field): string
    {
        return (string) ($this->faf()[0]['company'][$field] ?? '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                Section::make('Company')
                    ->description('The FTA Audit File (FAF, version '.FafExportService::VERSION.') is the CSV file the FTA asks for during a tax audit: '
                        .'company details, every purchase and supply line with its tax code, and the general ledger of the period.')
                    ->compact()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        TextEntry::make('name_en')->label('Name')->weight('bold')
                            ->state(fn () => $this->company('TaxablePersonNameEn')),
                        TextEntry::make('name_ar')->label('Name (Arabic)')->placeholder('—')
                            ->state(fn () => $this->company('TaxablePersonNameAr') ?: null)
                            ->extraAttributes(['dir' => 'rtl']),
                        TextEntry::make('trn')->label('TRN')->placeholder('—')
                            ->state(fn () => $this->company('TRN') ?: null),
                        TextEntry::make('agency')->label('Tax agency')
                            ->state(fn () => $this->company('TaxAgencyName').' ('.$this->company('TAN').')')
                            ->visible(fn () => $this->company('TaxAgencyName') !== ''),
                        TextEntry::make('agent')->label('Tax agent')
                            ->state(fn () => $this->company('TaxAgentName').' ('.$this->company('TAAN').')')
                            ->visible(fn () => $this->company('TaxAgentName') !== ''),
                        TextEntry::make('version')->label('Software')
                            ->state(fn () => $this->company('ProductVersion').' · '.FafExportService::VERSION),
                    ]),
                EmbeddedTable::make(),
                Callout::make('Self-check passed')
                    ->description('The footers equal their lines, the general ledger balances and every line has a tax code.')
                    ->success()
                    ->visible(fn () => $this->faf()[1] === []),
                Callout::make('The file cannot be created until these are fixed')
                    ->danger()
                    ->footer(fn () => [UnorderedList::make(array_map(fn (string $problem) => Text::make($problem), $this->faf()[1]))])
                    ->visible(fn () => $this->faf()[1] !== []),
            ]);
    }

    /** @return array<string, array<string, mixed>> the three tables of the file */
    private function tables(): array
    {
        [$data] = $this->faf();
        $sum = fn (array $lines, string $field): float => array_sum(array_map(fn ($l) => round((float) $l[$field], 2), $lines));

        return [
            'purchases' => ['table' => 'Purchases (PurcData)', 'hint' => 'bills, purchase returns, expense cheques with VAT', 'lines' => count($data['purchases']),
                'value' => $sum($data['purchases'], 'PurchaseValueAED'), 'vat' => $sum($data['purchases'], 'VATValueAED')],
            'supplies' => ['table' => 'Supplies (SuppData)', 'hint' => 'invoices and sales returns', 'lines' => count($data['supplies']),
                'value' => $sum($data['supplies'], 'SupplyValueAED'), 'vat' => $sum($data['supplies'], 'VATValueAED')],
            'ledger' => ['table' => 'General ledger (GLData)', 'hint' => 'debits / credits', 'lines' => count($data['ledger']),
                'value' => (float) $data['ledger_debit'], 'vat' => (float) $data['ledger_credit']],
        ];
    }

    public function table(Table $table): Table
    {
        $money = fn ($state): string => number_format((float) $state, (int) cfg('amount_accuracy'));

        return $table
            ->records(fn (): array => $this->tables())
            ->paginated(false)
            ->columns([
                TextColumn::make('table')->label('Table')->weight('medium')
                    ->description(fn (array $record) => $record['hint']),
                TextColumn::make('lines')->label('Lines')->alignEnd()->numeric(),
                TextColumn::make('value')->label('Value (AED)')->alignEnd()->formatStateUsing($money),
                TextColumn::make('vat')->label('VAT (AED)')->alignEnd()->formatStateUsing($money),
            ]);
    }
}
