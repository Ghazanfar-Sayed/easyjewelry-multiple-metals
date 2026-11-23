<?php

namespace App\Filament\Support;

use Closure;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Added after the port — the "Karat Rates" switch of a document form (bills and invoices).
 *
 * On (the default), every line is priced at the navbar karat rates — the per-karat rates a user
 * types in the Karat rates dropdown or syncs automatically from the online feed
 * (App\Services\MetalRates, App\Services\GoldRateFeed). Off ("Manual"), the document is
 * disconnected from them and every line prices from the document's own, manually typed
 * Rate (Ounce) (KaratPricing::forDocument). The switch is not a column of the document: it is
 * read for this save only, and a saved document opens with it on again.
 *
 * The classic half is the .ej-karat-link button of resources/views/layouts/app.blade.php.
 */
class KaratRatesToggle
{
    /** @param  Closure  $recompute  re-prices every line when the switch changes (evaluated by Filament) */
    public static function make(Closure $recompute): Toggle
    {
        return Toggle::make(KaratPricing::SWITCH)
            ->label('Karat Rates')
            ->helperText(fn (Get $get) => $get(KaratPricing::SWITCH) ? 'Lines priced at the Karat Rates' : 'Manual: lines priced from Rate (Ounce)')
            ->onIcon(Heroicon::Link)
            ->offIcon(Heroicon::LinkSlash)
            ->onColor('success')
            ->offColor('warning')
            ->default(true)
            // the edit pages fill from the document's table, which has no such column. Note: the
            // toggle's boolean state cast runs first and turns a missing value into false, so a page
            // that must open connected sets it in its fill data (EditInvoice::mutateFormDataBeforeFill)
            ->afterStateHydrated(fn (Toggle $component, $state) => $state === null ? $component->state(true) : null)
            ->dehydrated()
            ->inline(false)
            ->live()
            ->afterStateUpdated($recompute);
    }
}
