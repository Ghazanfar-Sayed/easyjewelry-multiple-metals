<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Base class of the legacy "Reports" pages that are a single list: the filter
 * inputs the legacy page had above the table become a live header form, the
 * list itself a Filament table fed from an array (the rows are computed with
 * fetchpartbal() / fetchaccountbal(), never with SQL the table could sort).
 *
 * Filament\Pages\Dashboard\Concerns\HasFiltersForm cannot be used together with
 * InteractsWithTable (both declare normalizeTableFilterValuesFromQueryString),
 * so the same ?filters[...] behaviour is implemented here.
 *
 * @property-read Schema $filtersForm
 */
abstract class ReportPage extends Page implements HasTable
{
    use ExportsReport;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    /** @return array<Component> */
    abstract protected function filterComponents(): array;

    public function mount(): void
    {
        $this->filtersForm->fill($this->filters);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema($this->filterComponents()),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                EmbeddedTable::make(),
            ]);
    }

    /** Export (Excel / CSV / PDF) of the list as shown; a page with more header actions adds its own. */
    protected function getHeaderActions(): array
    {
        return [$this->exportAction()];
    }

    protected function filter(string $name): mixed
    {
        return $this->filters[$name] ?? null;
    }

    /** The legacy "From" / "To" date inputs of the report filter bar. */
    protected static function fromDatePicker(string $label = 'From'): DatePicker
    {
        return DatePicker::make('fromdate')->label($label)->native(false)->displayFormat('d/m/Y');
    }

    protected static function toDatePicker(string $label = 'To'): DatePicker
    {
        return DatePicker::make('todate')->label($label)->native(false)->displayFormat('d/m/Y');
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

    /** number_format() + bold unit, exactly what the legacy cells printed. */
    public static function amount(float|int|string|null $value, int $accuracy, ?string $unit): string
    {
        return number_format((float) $value, $accuracy).' <b>'.e((string) $unit).'</b>';
    }

    public static function weight(float|int|string|null $value): string
    {
        return self::amount($value, self::weightAccuracy(), 'g');
    }

    public static function money(float|int|string|null $value, int|string|null $currencyId): string
    {
        return self::amount($value, self::amountAccuracy(), fetchcurrencyabb($currencyId));
    }

    public static function baseMoney(float|int|string|null $value): string
    {
        return self::amount($value, self::amountAccuracy(), fetchcurrencyabb(1));
    }

    public static function bold(?string $value): string
    {
        return '<b>'.(string) $value.'</b>';
    }

    /** A column whose state is already formatted HTML. */
    public static function cell(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->html()
            ->formatStateUsing(fn ($state) => new HtmlString((string) $state));
    }

    /** The same, in red when the row carries a negative figure (legacy .text-red). */
    public static function signedCell(string $name, string $label): TextColumn
    {
        return self::cell($name, $label)
            ->color(fn ($record) => ($record[$name.'_negative'] ?? false) ? 'danger' : null);
    }
}
