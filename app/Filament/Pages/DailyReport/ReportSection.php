<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Pages\DailyReport;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Support\HtmlString;

/**
 * Base class of the twelve dailyreport.php sections. Every section is a
 * TableWidget of the App\Filament\Pages\DailyReport page: it reads the page
 * filters (date + branch), builds the legacy rows with already formatted cell
 * values (the legacy page printed number_format() straight into the table) and
 * finishes with the legacy total row, which the legacy markup rendered as
 * <th> cells — reproduced here with <b>.
 */
abstract class ReportSection extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    /** The legacy page produced the whole report in one request — no lazy loading. */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** Rows of this section for the given date range / branch sentinel. */
    abstract public static function rows(array $range, int|string $branch): array;

    /** @return array<TextColumn> */
    abstract public function sectionColumns(): array;

    protected function pageDate(): string
    {
        return DailyReport::date($this->pageFilters);
    }

    protected function pageBranch(): int|string
    {
        return DailyReport::branch($this->pageFilters);
    }

    /** The legacy page used ?fromdate as both from- and to-date. */
    protected function pageRange(): array
    {
        $date = $this->pageDate();

        return [$date, $date];
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

    /** number_format($v, $accuracy) followed by the bold unit, as the legacy cells did. */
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

    /** A total in the base currency (fetchcurrencyabb(1)), as every legacy total row used. */
    public static function baseMoney(float|int|string|null $value): string
    {
        return self::amount($value, self::amountAccuracy(), fetchcurrencyabb(1));
    }

    public static function bold(?string $value): string
    {
        return '<b>'.(string) $value.'</b>';
    }

    /** A column whose state is already formatted HTML (legacy printed the markup itself). */
    public static function cell(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->html()
            ->formatStateUsing(fn ($state) => new HtmlString((string) $state));
    }

    /** Row action linking to a Filament resource page (or a classic page when there is none). */
    public static function open(string $label, string|\Closure $url, bool $newTab = false): \Filament\Actions\Action
    {
        [$icon, $color] = match (true) {
            $newTab => [Heroicon::OutlinedPrinter, 'success'],
            $label === 'View' => [Heroicon::OutlinedEye, 'info'],
            default => [Heroicon::OutlinedPencilSquare, 'warning'],
        };

        return \Filament\Actions\Action::make(str($label)->slug()->toString())
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->url($url)
            ->openUrlInNewTab($newTab)
            ->visible(fn ($record) => ! ($record['_total'] ?? false) && ($record['_id'] ?? null) !== null);
    }

    public function table(Table $table): Table
    {
        $range = $this->pageRange();
        $branch = $this->pageBranch();

        return $table
            ->records(fn (): array => static::rows($range, $branch))
            ->paginated(false)
            ->striped()
            ->columns($this->sectionColumns())
            ->recordActions($this->sectionRowActions());
    }

    /** @return array<\Filament\Actions\Action> */
    protected function sectionRowActions(): array
    {
        return [];
    }
}
