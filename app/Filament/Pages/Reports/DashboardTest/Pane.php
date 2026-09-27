<?php

namespace App\Filament\Pages\Reports\DashboardTest;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\HtmlString;

/** Base class of the dashboardtest.php panes (see App\Filament\Pages\Reports\DashboardTest). */
abstract class Pane extends TableWidget
{
    protected static bool $isDiscovered = false;

    /** The legacy page produced every pane in one request — no lazy loading. */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** @return array<array<string, mixed>> */
    abstract public static function rows(): array;

    /** @return array<TextColumn> */
    abstract public function paneColumns(): array;

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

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

    public static function cell(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->html()
            ->formatStateUsing(fn ($state) => new HtmlString((string) $state));
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => static::rows())
            ->paginated(false)
            ->striped()
            ->columns($this->paneColumns())
            ->recordActions($this->paneRowActions());
    }

    /** @return array<\Filament\Actions\Action> */
    protected function paneRowActions(): array
    {
        return [];
    }
}
