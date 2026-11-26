<?php

namespace App\Filament\Pages\Reports\Support;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * The "Print" header action of the report pages in app/Filament/Pages/Reports.
 *
 * The legacy pages offered the DataTables copy/csv/excel/pdf/print buttons; the
 * brief replaces the whole set with a single Print action. Clicking it prints the
 * page straight away (Alpine, no round trip); without JavaScript the link falls
 * back to the same page with ?print=1, which auto-opens the print dialog from
 * resources/views/filament/pages/reports/print.blade.php.
 *
 * The URL is built from the page slug + the live filter state instead of
 * request()->fullUrl() on purpose: during a Livewire update the current request is
 * POST /livewire/update, so the request URL is not the page URL.
 */
trait PrintsReport
{
    protected function printAction(): Action
    {
        return Action::make('print')
            ->label('Print')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->url(fn (): string => $this->printUrl(), shouldOpenInNewTab: true)
            ->extraAttributes(['x-on:click.prevent' => 'window.print()']);
    }

    /** The page URL carrying the current filter state and ?print=1. */
    public function printUrl(): string
    {
        $query = ['print' => 1];

        if (property_exists($this, 'filters') && is_array($this->filters)) {
            $query['filters'] = array_filter(
                $this->filters,
                fn ($value) => $value !== null && $value !== '' && $value !== [],
            );
        }

        // a page with metal tabs (HasMetalTabs) prints the open one
        if (method_exists($this, 'metalTabs')) {
            $query['metal'] = $this->metalTabs()->current;
        }

        foreach ($this->extraPrintQuery() as $key => $value) {
            if ($value !== null && $value !== '') {
                $query[$key] = $value;
            }
        }

        return static::getUrl().'?'.http_build_query($query);
    }

    /** Query parameters a page needs on top of its filters (e.g. the VAT detail ?type=). */
    protected function extraPrintQuery(): array
    {
        return [];
    }
}
