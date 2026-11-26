<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Services\TradeReportMetal;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Base class of the two report pages the legacy "chooser" modals opened
 * (modals/modalchoosesalesreport.php, modals/modalchoosepurchasereport.php):
 * the four legacy pages the modal linked to become the four tabs of one
 * Filament page, and the ?id= drill-downs (…detail.php) become sibling pages
 * that carry the same tab bar.
 *
 * The tab bar is rendered as plain links (one full page load per tab, ?tab=<key>)
 * instead of a Livewire Tabs component on purpose: each tab has its **own set of
 * table columns**, and Livewire applies a property update only *after*
 * bootedInteractsWithTable() has already built the table, so a Livewire tab switch
 * would paint the new rows into the previous tab's columns. Links also keep the
 * report bookmarkable, which is what the legacy per-page URLs did.
 *
 * Added with the metal types: a SECOND bar of metal tabs under the report tabs (Support\HasMetalTabs,
 * ?metal=, "All metals" first: money only, a metal tab = only that metal's document lines, see
 * App\Support\MetalTabs). The open metal is kept when switching report tabs, on the drill-down links,
 * on "back to the list", on Print and on Export; a tab reads it with metalId() (null = All metals).
 */
abstract class TabbedReportPage extends ReportPage
{
    use HasMetalTabs {
        metalId as private openMetal;
    }
    use PrintsReport;

    /** The shared report-page chrome: the @media print rules + the ?print=1 fallback. */
    protected string $view = 'filament.pages.reports.filtered-table-page';

    /** ?tab= — which of the legacy chooser-modal reports is shown. */
    #[Url]
    public ?string $tab = null;

    /**
     * The tabs of this report, in the order of the legacy chooser modal.
     *
     * @return array<string, string> key => label
     */
    public static function tabDefinitions(): array
    {
        return [];
    }

    /** The page that owns the tab bar (a …Detail page returns its list page). */
    abstract public static function tabsPage(): string;

    /** The tab that is highlighted on this page. */
    abstract public function currentTab(): string;

    // ---------------------------------------------------------------- page chrome

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    /** The Print action must stay on the tab it was pressed on. */
    protected function extraPrintQuery(): array
    {
        return ['tab' => $this->currentTab()];
    }

    /** The tab bar (then the metal tab bar) goes above the legacy filter bar and the list. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.pages.reports.report-tabs')
                    ->viewData(fn (): array => ['tabs' => $this->tabLinks()]),
                View::make('filament.pages.reports.report-tabs')
                    ->viewData(fn (): array => ['tabs' => $this->metalTabLinks()])
                    ->visible(fn (): bool => $this->metalTabs()->show()),
                View::make('filament.pages.reports.metal-tab-note')
                    ->viewData(fn (): array => ['note' => $this->metalTabNote()])
                    ->visible(fn (): bool => $this->metalTabNote() !== null),
                EmbeddedSchema::make('filtersForm'),
                EmbeddedTable::make(),
            ]);
    }

    /** @return array<int, array{label: string, url: string, active: bool}> */
    public function tabLinks(): array
    {
        /** @var class-string<self> $owner */
        $owner = static::tabsPage();
        $current = $this->currentTab();

        $links = [];
        foreach ($owner::tabDefinitions() as $key => $label) {
            $links[] = [
                'label' => $label,
                'url' => $owner::getUrl().'?'.http_build_query(['tab' => $key] + $this->filterQuery()),
                'active' => $key === $current,
            ];
        }

        return $links;
    }

    // ---------------------------------------------------------------- metal tabs

    /** Sales and purchases are money reports: "All metals" (money only) comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /**
     * A metal tab link stays on the open report tab (and drill-down ?id=) with its filters.
     *
     * @return array<string, mixed>
     */
    protected function metalTabQuery(): array
    {
        $query = $this->extraPrintQuery() + $this->filterQuery();
        unset($query['metal']);

        return $query;
    }

    /**
     * The metal of the open tab; null on "All metals" AND without a tab bar (a branch trading one
     * metal): no filter, the report exactly as before the metal types.
     */
    public function metalId(): ?int
    {
        return $this->metalTabs()->show() ? $this->openMetal() : null;
    }

    /** The note under a metal tab (App\Services\TradeReportMetal::NOTE); none on "All metals". */
    public function metalTabNote(): ?string
    {
        return $this->metalId() !== null ? TradeReportMetal::NOTE : null;
    }

    /** "All metals": money only, the gram columns are hidden. */
    public function isAllMetals(): bool
    {
        return $this->metalTabs()->show() && $this->metalTabs()->isAll();
    }

    /**
     * The date range (and the party type of the "By Party" tab) as query
     * parameters, so following a tab or a drill-down link keeps the filter,
     * plus the open metal tab (?metal=).
     *
     * @return array<string, mixed>
     */
    public function filterQuery(): array
    {
        $filters = array_filter(
            $this->filters ?? [],
            fn ($value) => $value !== null && $value !== '',
        );

        // The DatePicker state cast stores "Y-m-d H:i:s"; keep the links on plain dates.
        foreach (['fromdate', 'todate'] as $key) {
            if (isset($filters[$key]) && is_string($filters[$key])) {
                $filters[$key] = todbdate($filters[$key], $filters[$key]);
            }
        }

        $query = $filters === [] ? [] : ['filters' => $filters];

        if ($this->metalTabs()->show()) {
            $query['metal'] = $this->metalTabs()->current;
        }

        return $query;
    }

    /** The url of a ?id= drill-down page, with the current date range. */
    public function detailUrl(string $page, int|string|null $id): string
    {
        /** @var class-string<Page> $page */
        return $page::getUrl().'?'.http_build_query(['id' => $id] + $this->filterQuery());
    }

    /** The legacy blue eye button at the end of every report row. */
    protected function viewAction(string $page): Action
    {
        return Action::make('detail')
            ->label('View')
            ->icon(Heroicon::OutlinedEye)
            ->color('primary')
            ->url(fn (array $record): ?string => filled($record['_detail'] ?? null)
                ? $this->detailUrl($page, $record['_detail'])
                : null)
            ->visible(fn (array $record): bool => filled($record['_detail'] ?? null));
    }

    // ---------------------------------------------------------------- legacy filter values

    /** todbdate($request->query('fromdate'), '1970-01-01') of every legacy report page. */
    public function fromDate(): string
    {
        $value = $this->filter('fromdate');

        return todbdate(is_string($value) ? $value : null, '1970-01-01');
    }

    /** todbdate($request->query('todate'), date('Y-m-d')). */
    public function toDate(): string
    {
        $value = $this->filter('todate');

        return todbdate(is_string($value) ? $value : null, date('Y-m-d'));
    }

    // ---------------------------------------------------------------- document links

    /**
     * The legacy sales rows linked to invoice.php (the print page). The Filament
     * "View Invoice" page replaces it when it exists, otherwise the classic page
     * stays the target.
     */
    public static function invoiceUrl(int|string|null $id): string
    {
        return array_key_exists('view', InvoiceResource::getPages())
            ? InvoiceResource::getUrl('view', ['record' => $id])
            : url('/invoice?id='.$id);
    }

    /** The "Edit" link of salesreportbyitem.php (editinvoice.php). */
    public static function invoiceEditUrl(int|string|null $id): string
    {
        return array_key_exists('edit', InvoiceResource::getPages())
            ? InvoiceResource::getUrl('edit', ['record' => $id])
            : url('/editinvoice?id='.$id);
    }

    /** The legacy purchase rows linked to viewbill.php. */
    public static function billUrl(int|string|null $id): string
    {
        return array_key_exists('view', BillResource::getPages())
            ? BillResource::getUrl('view', ['record' => $id])
            : url('/viewbill?id='.$id);
    }
}
