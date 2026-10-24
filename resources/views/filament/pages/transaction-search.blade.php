{{--
  "Transaction Search" (App\Filament\Pages\FindTransactions): the filters, the party summary when a
  party is chosen, then one row per document from App\Services\TransactionSearch.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .ej-ft-facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: 1rem 1.5rem; font-size: .875rem; }
        .ej-ft-facts dt { font-weight: 600; opacity: .7; }
        .ej-ft-types { margin-top: 1rem; font-size: .875rem; opacity: .85; }
    </style>

    {{ $this->content }}

    @php($result = $this->result())

    @foreach ($result['criteria']['errors'] as $error)
        <x-filament::section>
            <span class="fi-color-danger" style="color: var(--danger-600)">{{ $error }}</span>
        </x-filament::section>
    @endforeach

    @if ($result['truncated'])
        <x-filament::section>
            Only the newest {{ number_format(\App\Services\TransactionSearch::MAX_ROWS) }} documents are listed. Narrow the date range or the document types to see the rest.
        </x-filament::section>
    @endif

    @if ($summary = $this->partySummary())
        <x-filament::section>
            <x-slot name="heading">{{ $summary['name'] }} &nbsp;{{ $summary['contact'] }}</x-slot>
            <x-slot name="description">{{ $summary['branch'] }} · {{ $summary['currency'] }}</x-slot>
            <x-slot name="afterHeader">
                <div style="display:flex; gap:.5rem; flex-wrap:wrap">
                    @if ($summary['balances'] !== null)
                        <x-filament::button tag="a" color="info" size="sm" icon="heroicon-o-document-text"
                            :href="\App\Filament\Pages\Reports\PartyStatement::getUrl(['party' => $summary['id']])" target="_blank">
                            Party Statement
                        </x-filament::button>
                    @endif
                    @if ($editUrl = $this->partyEditUrl($summary['id']))
                        <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-pencil-square" :href="$editUrl" target="_blank">
                            Edit party
                        </x-filament::button>
                    @endif
                </div>
            </x-slot>

            <dl class="ej-ft-facts">
                @foreach ($summary['balances'] ?? [] as $label => $value)
                    <div><dt>{{ $label }} balance</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div><dt>Documents found</dt><dd>{{ count($result['rows']) }}</dd></div>
                <div><dt>First</dt><dd>{{ $summary['first'] ?: '—' }}</dd></div>
                <div><dt>Last</dt><dd>{{ $summary['last'] ?: '—' }}</dd></div>
            </dl>

            @if ($summary['types'])
                <div class="ej-ft-types">{{ implode(' · ', $summary['types']) }}</div>
            @endif
        </x-filament::section>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
