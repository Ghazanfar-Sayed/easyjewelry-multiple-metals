<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Resources\Support\LegacyList;
use App\Support\LegacyAccess;
use App\Support\VoidedDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Filament replacement for xreport.php (XreportController) — the "X Report": every invoice
 * of the date range that carries VAT (total - subtotal != 0), each followed by its line
 * items, ordered by VAT then invoice ref descending exactly like the legacy query.
 *
 * Legacy layout kept: the invoice row is highlighted, the detail rows sit underneath in the
 * same (shifted) columns, ordering is off and the only action is "Edit" on the invoice row.
 * The legacy ?id= parameter only fed the "Clear" button and is accepted but unused.
 */
class XReport extends Page implements HasTable
{
    use ExportsReport;
    use InteractsWithTable;
    use PaginatesRowArrays;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Sales & Purchases';

    protected static ?string $navigationLabel = 'X Report';

    protected static ?string $title = 'X Report';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/x-report';

    protected string $view = 'filament.pages.table-page';

    public ?string $initialFrom = null;

    public ?string $initialTo = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('xreport');
    }

    public function mount(): void
    {
        $this->initialFrom = todbdate(request()->query('fromdate'), null);
        $this->initialTo = todbdate(request()->query('todate'), null);
    }

    protected function getHeaderActions(): array
    {
        return [$this->exportAction()];
    }

    public function table(Table $table): Table
    {
        $amount = (int) cfg('amount_accuracy');

        return $table
            // legacy "paging: false" is the "all" option; rendering ~2,500 rows by default made a
            // 28 MB page. See Support\PaginatesRowArrays.
            ->records(fn (?array $filters, $page, $recordsPerPage) => $this->paginateRows(self::build(
                self::filterValue($filters, 'fromdate'),
                self::filterValue($filters, 'todate'),
            ), $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped(false)
            ->columns([
                TextColumn::make('date')->label('Date & Time')->weight('bold')->color('danger')
                    ->formatStateUsing(fn ($state, array $record) => $state === null ? '' : report_datetime($state, $record['created_at'] ?? null)),
                TextColumn::make('ref')->label('Ref')->weight(fn (array $record) => $record['is_invoice'] ? 'bold' : null),
                TextColumn::make('vat')->label('VAT')->html()->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => PartyStatement::amountHtml($state, $amount, $record['currencyabb'])),
                TextColumn::make('doc_id')->label('ID')->weight('bold'),
                TextColumn::make('party')->label('Party'),
                TextColumn::make('total')->label('Total')->html()->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => PartyStatement::amountHtml($state, $amount, $record['currencyabb'])),
                TextColumn::make('type')->label('Type')->badge()
                    ->color(fn ($state) => $state === 'Fix' ? 'success' : ($state === 'Unfix' ? 'danger' : 'gray')),
            ])
            ->filters([
                Filter::make('date')
                    ->label('Date')
                    ->schema([
                        DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y')
                            ->default(fn () => $this->initialFrom),
                        DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y')
                            ->default(fn () => $this->initialTo),
                    ])
                    ->columns(2)
                    ->indicateUsing(function (array $data): array {
                        $out = [];
                        if ($data['fromdate'] ?? null) {
                            $out[] = 'From '.LegacyList::fmtDate($data['fromdate'], 'd/m/Y');
                        }
                        if ($data['todate'] ?? null) {
                            $out[] = 'To '.LegacyList::fmtDate($data['todate'], 'd/m/Y');
                        }

                        return $out;
                    }),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->url(fn (array $record): ?string => $record['edit_url'])
                    ->openUrlInNewTab()
                    ->visible(fn (array $record): bool => filled($record['edit_url'])),
            ])
            ->description(new HtmlString('Invoices of the range whose total differs from the subtotal (i.e. that carry VAT), each followed by its line items.'));
    }

    /** @param  array<string, mixed>|null  $filters */
    protected static function filterValue(?array $filters, string $field): ?string
    {
        $value = $filters['date'][$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * XreportController::index() flattened into one row list: the invoice row followed by its
     * tbl_invoice_details rows (ordered by vat desc), skipping invoices with no VAT.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?string $getfromdate, ?string $gettodate): array
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $rows = [];

        $invoices = chronological_order(VoidedDocument::notVoided(DB::table('tbl_invoice'))->whereBetween('date', [$fromdate, $todate]))->get();

        // the line items and party names of every listed invoice in one query each (was one per invoice)
        $vatinvoices = $invoices->filter(fn ($i) => (float) $i->total - (float) $i->subtotal != 0);
        $alldetails = [];
        foreach ($vatinvoices->pluck('id')->chunk(1000) as $chunk) {
            foreach (DB::table('tbl_invoice_details')->whereIn('invoice_id', $chunk->all())->orderBy('vat', 'desc')->orderBy('id')->get() as $detail) {
                $alldetails[(int) $detail->invoice_id][] = $detail;
            }
        }
        $partynames = fetchpartynames($vatinvoices->pluck('party'));

        foreach ($invoices as $rowinvoice) {
            if ((float) $rowinvoice->total - (float) $rowinvoice->subtotal == 0) {
                continue;
            }

            $currencyabb = (string) fetchcurrencyabb($rowinvoice->currency);

            $rows[] = [
                'is_invoice' => true,
                'ref' => (string) $rowinvoice->invoicerefnumber,
                'vat' => (float) $rowinvoice->total - (float) $rowinvoice->subtotal,
                'date' => $rowinvoice->date,
                'created_at' => $rowinvoice->created_at,
                'doc_id' => $rowinvoice->id,
                'party' => $partynames[(int) $rowinvoice->party] ?? (string) fetchpartyname($rowinvoice->party),
                'total' => (float) $rowinvoice->total,
                'type' => (int) $rowinvoice->invoicetype === 1 ? 'Unfix' : ((int) $rowinvoice->invoicetype === 2 ? 'Fix' : ''),
                'currencyabb' => $currencyabb,
                'edit_url' => url('/editinvoice?id='.$rowinvoice->id),
            ];

            foreach ($alldetails[(int) $rowinvoice->id] ?? [] as $rowinvoicedetails) {
                $rows[] = [
                    'is_invoice' => false,
                    'ref' => '',
                    'vat' => (float) $rowinvoicedetails->total - (float) $rowinvoicedetails->subtotal,
                    'date' => null,
                    // the barcode id under ID and the item code under Party
                    'doc_id' => $rowinvoicedetails->item_details_id,
                    'party' => (string) fetchitemcode($rowinvoicedetails->item_id),
                    'total' => (float) $rowinvoicedetails->total,
                    'type' => '',
                    'currencyabb' => $currencyabb,
                    'edit_url' => null,
                ];
            }
        }

        return $rows;
    }
}
