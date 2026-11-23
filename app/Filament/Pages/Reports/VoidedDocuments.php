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
 * "VAT Reports > Voided Documents" (FTA plan F16): the register of voided invoices, returns and bills
 * (App\Support\VoidRegister) — the classic page /voideddocuments shows the same.
 */
class VoidedDocuments extends Page implements HasTable
{
    use ExportsReport;
    use HasPropertyFilters;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?string $navigationLabel = 'Voided Documents';

    protected static ?string $title = 'Voided Documents';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reports/voided-documents';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?int $branch = null;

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
        if (in_array($property, ['fromdate', 'todate', 'branch'], true)) {
            $this->resetPage($this->getTablePaginationPageName());
        }
    }

    /** @return list<object> */
    public function rows(): array
    {
        $branch = Legacy::branch() != 0 ? Legacy::branch() : ($this->branch ?: null);

        return VoidRegister::list($this->fromdate, $this->todate, $branch);
    }

    /** @return array<int|string, string> */
    public function branches(): array
    {
        return Legacy::branch() == 0 ? LegacyOptions::branches() : [];
    }

    protected function filterComponents(): array
    {
        return [
            DatePicker::make('fromdate')->label('Voided from')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
            Select::make('branch')
                ->label('Branch')
                ->placeholder('All')
                ->options(fn () => $this->branches())
                ->visible(fn () => $this->branches() !== []),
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

    /** One voided document as a table record. */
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
            'total' => trim($row->currency.' '.$money((float) $row->total)),
            'vat' => $money((float) $row->vat),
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
            ->description("A voided document's number is never used again. The audit log of each document keeps it as it was when it was voided.")
            ->emptyStateHeading('No document was voided in this period')
            ->columns([
                TextColumn::make('voided')->label('Voided'),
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
