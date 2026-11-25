<?php

namespace App\Filament\Pages\Reports\Support;

use App\Support\Legacy;
use App\Support\MetalTabs;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * The metal tabs of a Filament report page (App\Support\MetalTabs): Gold | Silver | Platinum … (and
 * "All metals" first on a money report, metalTabsWithAll()), one per metal the branch shown trades.
 * ?metal=<key> ('gold', 'metal-<id>', 'all') is the open tab.
 *
 * The view filament.pages.reports.metal-tabs draws them as LINKS (one full page load per tab) and not
 * as wire:click: a Filament table builds its columns before Livewire applies a property update, so a
 * Livewire switch would paint the new rows into the previous tab's columns (see TabbedReportPage).
 * Every link keeps the page's filters. Print (PrintsReport::printUrl()) and Export (the title, and the
 * $metal property the action runs with) stay on the open tab; the page title names the metal:
 * "Fixing Report — Silver".
 *
 * A page using it reads metalId() (null = every metal) to filter its rows, e.g. with
 * Metal::whereMetal() / Metal::whereItemMetal(), and may override metalTabsBranch() when it has a
 * branch filter of its own (the default is the session branch, every branch for a user of all).
 */
trait HasMetalTabs
{
    /** ?metal= — the open metal tab. */
    #[Url]
    public ?string $metal = null;

    /** Whether the report offers the "All metals" tab (money reports); a gram report does not. */
    protected function metalTabsWithAll(): bool
    {
        return false;
    }

    /** The branch whose metals are the tabs: a branch id, or 'branch' / 0 / null for every branch. */
    protected function metalTabsBranch(): int|string|null
    {
        return Legacy::sessionBranch();
    }

    /** The tabs and the open one (cheap: Metal keeps the metal list for the request). */
    public function metalTabs(): MetalTabs
    {
        return MetalTabs::make($this->metalTabsBranch(), $this->metal, $this->metalTabsWithAll());
    }

    /** The metal of the open tab, null on "All metals". */
    public function metalId(): ?int
    {
        return $this->metalTabs()->metal();
    }

    /** @return list<array{label: string, url: string, active: bool}> the tab bar (filament.pages.reports.report-tabs) */
    public function metalTabLinks(): array
    {
        $tabs = $this->metalTabs();
        $links = [];

        foreach ($tabs->tabs as $key => [$label]) {
            $links[] = [
                'label' => $label,
                'url' => static::getUrl().'?'.http_build_query($this->metalTabQuery() + ['metal' => $key]),
                'active' => $key === $tabs->current,
            ];
        }

        return $links;
    }

    /**
     * What a tab link keeps of the page: its ?filters[...] (built from the page state, not the request:
     * during a Livewire update the request is POST /livewire/update).
     *
     * @return array<string, mixed>
     */
    protected function metalTabQuery(): array
    {
        $filters = property_exists($this, 'filters') && is_array($this->filters)
            ? array_filter($this->filters, fn ($value) => $value !== null && $value !== '' && $value !== [])
            : [];

        return $filters === [] ? [] : ['filters' => $filters];
    }

    /** The page heading, browser title and export title name the open metal. */
    public function getTitle(): string|Htmlable
    {
        $title = parent::getTitle();

        return $title instanceof Htmlable ? $title : $this->metalTabs()->title($title);
    }
}
