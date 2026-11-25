{{--
  The metal tabs of a Filament report page (Support\HasMetalTabs, App\Support\MetalTabs): Gold |
  Silver | Platinum … as links that keep the page's filters (a full page load per tab, see the trait),
  drawn by the shared report-tabs bar (ej-no-print: never on paper). Nothing when only one metal applies.

  @include('filament.pages.reports.metal-tabs')   inside a page view, $this being the page
--}}
@if ($this->metalTabs()->show())
    @include('filament.pages.reports.report-tabs', ['tabs' => $this->metalTabLinks()])
@endif
