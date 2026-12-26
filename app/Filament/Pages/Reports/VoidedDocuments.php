<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VoidRegister;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "VAT Reports > Voided / Deleted Transactions" (FTA plan F16; QuickBooks' report of that name): the
 * register of voided invoices, returns and bills and of every deleted transaction, with its reason
 * (App\Support\VoidRegister) — the classic page /voideddocuments shows the same.
 */
class VoidedDocuments extends Page implements HasTable
{
    use ExportsReport;
    use HasPropertyFilters;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?string $navigationLabel = 'Voided / Deleted Transactions';

    protected static ?string $title = 'Voided / Deleted Transactions';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reports/voided-documents';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?int $branch = null;

    /** One kind of the register (VoidRegister::kindOptions()); null = all of them. */
    #[Url]
    public ?string $kind = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->fromdate ??= date('Y-01-01');
        $this->todate ??= date('Y-m-d');
    }

    protected function getHeaderActions(): array
    {
        return [$this->exportAction()];
    }

    /** A new filter starts the list again at page 1. */
    public function updated(string $property): void
    {
        if (in_array($property, ['fromdate', 'todate', 'branch', 'kind'], true)) {
            $this->resetPage($this->getTablePaginationPageName());
        }
    }

    /** @return list<object> */
    public function rows(): array
    {
        $branch = Legacy::branch() != 0 ? Legacy::branch() : ($this->branch ?: null);

        return VoidRegister::list($this->fromdate, $this->todate, $branch, VoidRegister::kindsFor($this->kind));
    }

    /** @return array<int|string, string> */
    public function branches(): array
    {
        return Legacy::branch() == 0 ? LegacyOptions::branches() : [];
    }

    protected function filterComponents(): array
    {
        return [
            DatePicker::make('fromdate')->label('Voided / deleted from')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
            Select::make('branch')
                ->label('Branch')
                ->placeholder('All')
                ->options(fn () => $this->branches())
                ->visible(fn () => $this->branches() !== []),
            Select::make('kind')
                ->label('Document')
                ->placeholder('All')
                ->searchable()
                ->options(fn () => VoidRegister::kindOptions()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                EmbeddedTable::make(),
            ]);
    }

    /** One voided document or deleted transaction as a table record. */
    protected static function record(object $row): array
    {
        $money = fn (float $v): string => number_format($v, (int) cfg('amount_accuracy'));

        return [
            'voided' => date('d/m/Y H:i', strtotime((string) $row->voided_at)),
            'document' => VoidRegister::label($row->kind),
            'number' => (string) $row->number,
            'status' => VoidRegister::status($row),
            'date' => $row->document_date ? date('d/m/Y', strtotime((string) $row->document_date)) : '',
            'party' => (string) $row->party_name,
            'branch' => $row->branch ? (fetchbranchname($row->branch) ?: (string) $row->branch) : '',
            'total' => VoidRegister::amount($row),
            'vat' => VoidRegister::isDocument($row->kind) || (float) $row->vat != 0.0 ? $money((float) $row->vat) : '',
            'reason' => (string) $row->reason,
            'by' => (string) ($row->username ?? $row->voided_by),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage): LengthAwarePaginator|array {
                $rows = [];
                foreach ($this->rows() as $row) {
                    $rows[$row->id] = static::record($row);
                }

                if ($recordsPerPage === 'all' || (int) $recordsPerPage < 1) {
                    return $rows;
                }

                $page = max(1, (int) $page);

                return new LengthAwarePaginator(array_slice($rows, ($page - 1) * (int) $recordsPerPage, (int) $recordsPerPage, true), count($rows), (int) $recordsPerPage, $page);
            })
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->description('The number of a voided or deleted document is never used again. The audit log keeps it as it was.')
            ->emptyStateHeading('Nothing was voided or deleted in this period')
            ->columns([
                TextColumn::make('voided')->label('When'),
                TextColumn::make('document')->label('Document'),
                TextColumn::make('number')->label('Number')->weight(FontWeight::Bold),
                TextColumn::make('status')->label('Kept as'),
                TextColumn::make('date')->label('Date'),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('branch')->label('Branch'),
                TextColumn::make('total')->label('Total')->alignEnd(),
                TextColumn::make('vat')->label('VAT')->alignEnd(),
                TextColumn::make('reason')->label('Reason')->wrap(),
                TextColumn::make('by')->label('By'),
            ]);
    }
}
