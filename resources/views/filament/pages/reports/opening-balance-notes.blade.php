{{-- The warnings of an opening balance report (App\Services\OpeningBalanceReports: an opening that names no shareholder, …), above the table. --}}
<x-filament::callout color="warning" :icon="\Filament\Support\Icons\Heroicon::OutlinedExclamationTriangle" heading="Check these openings"
    :description="new \Illuminate\Support\HtmlString(collect($notes)->map(fn ($note) => e($note))->implode('<br>'))" />
