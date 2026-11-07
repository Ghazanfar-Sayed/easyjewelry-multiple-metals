{{--
    The legacy "Choose Sales Report" / "Choose Purchase Report" modals
    (modals/modalchoosesalesreport.php, modals/modalchoosepurchasereport.php)
    as the tab bar of the report page.

    Plain links (a full page load per tab) because every tab has its own table
    columns — see App\Filament\Pages\Reports\TabbedReportPage.
--}}
{{-- ej-no-print: pure navigation, never on paper --}}
{{-- ej-report-tabs: the bar scrolls sideways once there are many tabs, with the sidebar's slim scrollbar (ej-filament-layout.css) --}}
<x-filament::tabs class="ej-no-print ej-report-tabs">
    @foreach ($tabs as $tab)
        <x-filament::tabs.item tag="a" :href="$tab['url']" :active="$tab['active']">
            {{ $tab['label'] }}
        </x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
