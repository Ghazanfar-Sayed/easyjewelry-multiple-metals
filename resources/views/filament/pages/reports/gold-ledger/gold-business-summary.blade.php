{{--
  Gold Business Summary (App\Filament\Pages\Reports\GoldLedger\GoldBusinessSummary): four SEPARATE
  blocks side by side. By design there is no combined total: gold trading and making are two
  unrelated results, expenses and the unrealized position stand on their own.
--}}
<div class="ej-gl-stack">
    <p class="ej-gl-callout">
        Gold trading and making are separate results and are not added together.
        <span style="font-weight: 400">{{ $period }} &middot; {{ $branch }}.</span>
    </p>

    <div class="ej-gl-grid">
        <x-filament::section>
            <x-slot name="heading">Gold trading result</x-slot>
            <x-slot name="description">Priced {{ $metal }}, pure grams against FIFO cost.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Pure sold</td><td class="num">{!! $gold['qty'] !!}</td></tr>
                    <tr><td>Gold sales value</td><td class="num">{!! $gold['revenue'] !!}</td></tr>
                    <tr><td>FIFO cost</td><td class="num">{!! $gold['cost'] !!}</td></tr>
                    <tr class="ej-rt-total"><td>Realised</td><td class="num {{ $gold['tone'] }}">{!! $gold['realized'] !!}</td></tr>
                </tbody>
            </table>

            @if ($gold['uncovered'])
                <p class="ej-gl-note">{!! $gold['uncovered'] !!} sold with no priced gold to cover it is excluded from the realised result.</p>
            @endif
            <p class="ej-gl-note ej-gl-links"><a class="ej-gl-link" href="{{ $gold['url'] }}">Gold Trading P&amp;L &rarr;</a></p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Making result</x-slot>
            <x-slot name="description">Making charged against the making paid for the same pieces.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Gross sold</td><td class="num">{!! $making['gross'] !!}</td></tr>
                    <tr><td>Making revenue</td><td class="num">{!! $making['revenue'] !!}</td></tr>
                    <tr><td>Making cost</td><td class="num">{!! $making['cost'] !!}</td></tr>
                    @if ($making['carried'])
                        <tr><td>Carried to new pieces</td><td class="num">{!! $making['carried'] !!}</td></tr>
                    @endif
                    <tr class="ej-rt-total"><td>Realised</td><td class="num {{ $making['tone'] }}">{!! $making['realized'] !!}</td></tr>
                </tbody>
            </table>

            <p class="ej-gl-note">The acquired making of purchased jewellery &mdash; not a manufacturing profit.</p>
            <p class="ej-gl-note ej-gl-links"><a class="ej-gl-link" href="{{ $making['url'] }}">Making P&amp;L &rarr;</a></p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Operating expenses</x-slot>
            <x-slot name="description">The Expense accounts of the period.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr class="ej-rt-total"><td>Expenses</td><td class="num">{!! $expenses['amount'] !!}</td></tr>
                </tbody>
            </table>

            <p class="ej-gl-note">
                Cheques and journals on the Expense accounts of the period, VAT free &mdash; the same definition as the
                Profit &amp; Loss Statement. They belong to neither result above.
            </p>
            @if ($expenses['url'])
                <p class="ej-gl-note ej-gl-links"><a class="ej-gl-link" href="{{ $expenses['url'] }}">Profit &amp; Loss Statement &rarr;</a></p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Unrealized {{ $metal }}</x-slot>
            <x-slot name="description">Today, company-wide &mdash; never realised, shown for information.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Priced pure on hand</td><td class="num">{!! $valuation['qty'] !!}</td></tr>
                    <tr><td>Pure rate</td><td class="num">{!! $valuation['rate'] !!}</td></tr>
                    <tr><td>Market value</td><td class="num">{!! $valuation['market'] !!}</td></tr>
                    <tr><td>FIFO cost</td><td class="num">{!! $valuation['cost'] !!}</td></tr>
                    <tr class="ej-rt-total"><td>Unrealized</td><td class="num {{ $valuation['tone'] }}">{!! $valuation['unrealized'] !!}</td></tr>
                    <tr><td>Making in stock at cost</td><td class="num">{!! $valuation['making'] !!}</td></tr>
                </tbody>
            </table>

            @if ($valuation['snapshot'])
                @php($snapshot = $valuation['snapshot'])
                <p class="ej-gl-note">
                    Latest snapshot (#{{ $snapshot['id'] }}, {{ $snapshot['as_of'] }}) at {!! $snapshot['rate'] !!}:
                    market {!! $snapshot['market'] !!}, cost {!! $snapshot['cost'] !!},
                    unrealized <span class="{{ $snapshot['tone'] }}">{!! $snapshot['unrealized'] !!}</span>@if ($snapshot['note'] !== '') &mdash; {{ $snapshot['note'] }}@endif.
                </p>
            @else
                <p class="ej-gl-note">No valuation snapshot has been saved up to the end of the period.</p>
            @endif
            @if (! $valuation['has_rate'])
                <p class="ej-gl-note">There is no current rate for {{ $metal }}: type a pure rate above to value it.</p>
            @endif
            <p class="ej-gl-note ej-gl-links">
                <a class="ej-gl-link" href="{{ $valuation['url'] }}">Gold Inventory Valuation &rarr;</a>
                &nbsp; <a class="ej-gl-link" href="{{ $obligations_url }}">Gold Obligations &rarr;</a>
            </p>
        </x-filament::section>
    </div>
</div>
