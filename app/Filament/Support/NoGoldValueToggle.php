<?php

namespace App\Filament\Support;

use App\Support\NoGoldValue;
use Closure;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The "Don't use gold value" switch of the wholesale invoice / bill forms (App\Support\NoGoldValue):
 * shown only on Unfix W/O Hedge, on by default there; on, every line carries the making only while
 * Rate (Ounce) / Rate (g) are still saved and printed.
 */
class NoGoldValueToggle
{
    /**
     * @param  string  $typeField  invoicetype / billtype
     * @param  string  $hedgeField  invoicehedgetype / billhedgetype
     * @param  Closure  $recompute  re-prices every line when the switch changes (evaluated by Filament)
     */
    public static function make(string $typeField, string $hedgeField, Closure $recompute): Toggle
    {
        return Toggle::make(NoGoldValue::FIELD)
            ->label("Don't use gold value")
            ->helperText(fn (Get $get) => $get(NoGoldValue::FIELD)
                ? 'Lines carry the making only; the gold rate is printed for information'
                : 'Lines include the gold value')
            ->onColor('warning')
            ->default(true)
            ->visible(fn (Get $get) => NoGoldValue::applies($get($typeField), $get($hedgeField)))
            ->dehydratedWhenHidden()
            ->inline(false)
            ->live()
            ->afterStateUpdated($recompute);
    }

    /** After Type / Hedge changed: on whenever Unfix W/O Hedge is chosen, off otherwise. */
    public static function follow(Get $get, Set $set, string $typeField, string $hedgeField): void
    {
        $set(NoGoldValue::FIELD, NoGoldValue::applies($get($typeField), $get($hedgeField)));
    }
}
