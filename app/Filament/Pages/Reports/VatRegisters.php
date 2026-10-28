<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\LegacyOptions;
use App\Services\VatRegisterService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Added after the port: the registers behind the lines of the VAT Report — VAT on Sales,
 * Zero-Rated Sales, VAT on Purchases, VAT on Expenses and VAT Paid (VatRegisterService), one row
 * per document with its party's TRN and a link to it; the same figures as the classic pages
 * vatreportsales / …zerorated / …purchases / …expenses / …paid. Allowed by vatreport.php.
 *
 * The filters are the VAT Report's: the date range with its four quarter buttons, and the branch
 * picker for a user who sees every branch (VatReport::branchOf()).
 */
class VatRegisters extends TabbedReportPage
{
    protected static ?string $navigationLabel = 'VAT Registers';

    protected static ?string $title = 'VAT Registers';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'reports/vat-registers';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public static function tabDefinitions(): array
    {
        return array_map(fn (array $register): string => $register['title'], VatRegisterService::REGISTERS);
    }

    public static function tabsPage(): string
    {
        return self::class;
    }

    public function currentTab(): string
    {
        return isset(VatRegisterService::REGISTERS[$this->tab]) ? (string) $this->tab : 'sales';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return VatRegisterService::REGISTERS[$this->currentTab()]['note'];
    }

    /** The VAT Report's quarter buttons, then Print. */
    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (VatReport::quarters() as $i => [$label, $from, $to]) {
            $actions[] = Action::make('quarter'.$i)
                ->label($label)
                ->color(['info', 'success', 'primary', 'danger'][$i])
                ->action(function () use ($from, $to): void {
                    $this->filters['fromdate'] = $from;
                    $this->filters['todate'] = $to;
                    $this->filtersForm->fill($this->filters);
                });
        }

        return [...$actions, ...parent::getHeaderActions()];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker()->helperText('Empty = 1970-01-01.'),
            self::toDatePicker()->helperText('Empty = today.'),
            Select::make('branch')
                ->label('Branch')
                ->options(fn () => [0 => 'All'] + LegacyOptions::branches())
                ->default(0)
                ->selectablePlaceholder(false)
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    public function table(Table $table): Table
    {
        $register = VatRegisterService::REGISTERS[$this->currentTab()];

        $columns = [self::cell('date', 'Date'), self::cell('document', 'Document')];
        foreach ($register['text'] as $name => $label) {
            $columns[] = self::cell($name, $label)->wrap();
        }
        foreach ($register['figures'] as $name => $label) {
            $columns[] = self::signedCell($name, $label)->alignEnd();
        }

        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->striped()
            ->columns($columns)
            ->recordActions([
                Action::make('document')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => $record['_url'] ?? null, shouldOpenInNewTab: true)
                    ->visible(fn (array $record): bool => filled($record['_url'] ?? null)),
            ]);
    }

    /** @return array<array<string, mixed>> */
    public function rows(): array
    {
        $key = $this->currentTab();
        $register = VatRegisterService::REGISTERS[$key];
        $figures = array_keys($register['figures']);

        $report = app(VatRegisterService::class)->report(
            $key,
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
            VatReport::branchOf($this->filters),
        );

        $rows = [];
        foreach ($report['rows'] as $row) {
            $cells = [
                '_url' => self::documentUrl($row['kind'], $row['id']),
                'date' => e(date('d/m/Y', strtotime($row['date']))),
                'document' => $row['sign'] < 0 ? '<i>'.e($row['document']).'</i>' : self::bold(e($row['document'])),
            ];
            foreach (array_keys($register['text']) as $name) {
                $cells[$name] = e((string) ($row[$name] ?? ''));
            }

            $rows[] = $cells + self::figures($row, $figures);
        }

        // the documents and the returns apart only when the register has returns
        $hasReturns = in_array(-1, array_column($report['rows'], 'sign'), true);
        $footer = $hasReturns
            ? ['documents' => 'Documents', 'returns' => 'Returns', 'net' => 'Net']
            : ['net' => 'Total'];

        foreach ($footer as $total => $label) {
            $rows[] = ['document' => self::bold($label)]
                + array_map(fn ($value) => is_string($value) ? self::bold($value) : $value, self::figures($report['totals'][$total], $figures));
        }

        return $rows;
    }

    /** The figures of a row, printed, with the "<name>_negative" flags signedCell() reads. */
    protected static function figures(array $row, array $names): array
    {
        $cells = [];
        foreach ($names as $name) {
            $cells[$name] = self::baseMoney($row[$name]);
            $cells[$name.'_negative'] = $row[$name] < 0;
        }

        return $cells;
    }

    /** The Filament page of a register row's document. */
    public static function documentUrl(string $kind, int $id): ?string
    {
        return match ($kind) {
            'invoice' => self::invoiceUrl($id),
            'bill' => self::billUrl($id),
            'salesreturn' => BarcodeDocuments::inUrl(7, $id),
            'purchasereturn' => BarcodeDocuments::outUrl(6, $id),
            'expense' => ExpenseResource::getUrl('view', ['record' => $id]),
            'payment' => TransactionCurrencyResource::getUrl('view', ['record' => $id]),
            default => null,
        };
    }
}
