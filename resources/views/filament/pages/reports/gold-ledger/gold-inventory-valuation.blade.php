{{--
  Gold Inventory Valuation (App\Filament\Pages\Reports\GoldLedger\GoldInventoryValuation): the
  priced metal at today's rate (UNREALIZED), the physical stock, the making in stock at its recorded
  cost and the Unfix obligations memo, then the latest snapshots. Every figure is already
  formatted (GoldInventoryValuation::report()); the open layers are the table underneath.
--}}
<div class="ej-gl-stack">
    <div class="ej-gl-grid">
        <x-filament::section>
            <x-slot name="heading">Priced {{ strtolower($metal) }}</x-slot>
            <x-slot name="description">Unrealized: nothing here is posted or part of a realised P&amp;L.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Available pure</td><td class="num">{!! $priced['qty'] !!}</td></tr>
                    <tr><td>Historical FIFO cost</td><td class="num">{!! $priced['cost'] !!}</td></tr>
                    <tr><td>Average cost / pure g</td><td class="num">{!! $priced['average'] !!}</td></tr>
                    <tr><td>{{ $priced['rate_label'] }}</td><td class="num">{!! $priced['rate'] !!}</td></tr>
                    <tr><td>Market value</td><td class="num">{!! $priced['market'] !!}</td></tr>
                    <tr class="ej-rt-total">
                        <td>Unrealized gain / loss</td>
                        <td class="num {{ $priced['tone'] }}">{!! $priced['unrealized'] !!}</td>
                    </tr>
                </tbody>
            </table>

            <p class="ej-gl-note">
                Market value = pure grams on hand &times; the pure rate; unrealized = market value &minus; FIFO cost.
                The layers keep their own cost: selling this metal later realises its own FIFO result, never this figure.
                @if (! $has_rate)
                    There is no current rate for {{ strtolower($metal) }}: type a pure rate above to value it.
                @endif
                @if ($priced['deemed'] > 0)
                    {{ $priced['deemed'] }} layer{{ $priced['deemed'] === 1 ? '' : 's' }} carr{{ $priced['deemed'] === 1 ? 'ies' : 'y' }} a deemed cost
                    (an opening without a cost of its own, costed at the book rate of its date).
                @endif
            </p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Physical stock</x-slot>
            <x-slot name="description">{{ $branch }} &middot; barcodes in stock and weight stock.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Pieces (barcodes)</td><td class="num">{{ $physical['pieces'] }}</td></tr>
                    <tr><td>Gross weight</td><td class="num">{!! $physical['gross'] !!}</td></tr>
                    <tr><td>Pure weight</td><td class="num">{!! $physical['pure'] !!}</td></tr>
                </tbody>
            </table>

            <p class="ej-gl-note">
                What is on the shelves, priced or not. It differs from the available priced grams by the Unfix metal
                still owed and by the weight exchanges and revaluations added (see Ledger Reconciliation).
            </p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Making inventory at recorded cost</x-slot>
            <x-slot name="description">The making the company paid for the pieces / weight still in stock.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Gross weight</td><td class="num">{!! $making['gross'] !!}</td></tr>
                    <tr class="ej-rt-total"><td>Making cost</td><td class="num">{!! $making['cost'] !!}</td></tr>
                </tbody>
            </table>

            <p class="ej-gl-note">At cost, not at the live making rate: a metal revaluation never changes it.</p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Obligations memo</x-slot>
            <x-slot name="description">Unfix metal owed, in pure grams &mdash; not inventory.</x-slot>

            <table class="ej-rt ej-gl-figures">
                <tbody>
                    <tr><td>Receivable (parties owe the company)</td><td class="num">{!! $obligations['receivable'] !!}</td></tr>
                    <tr><td>Payable (the company owes parties)</td><td class="num">{!! $obligations['payable'] !!}</td></tr>
                </tbody>
            </table>

            <p class="ej-gl-note">Open until a fixing prices it or metal settles it &mdash; see Gold Obligations.</p>
        </x-filament::section>
    </div>

    @if ($making['items'] !== [])
        <x-filament::section collapsible>
            <x-slot name="heading">Making inventory by item</x-slot>

            <div style="overflow-x: auto">
                <table class="ej-rt">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Karat</th>
                            <th class="num">Layers</th>
                            <th class="num">Gross g</th>
                            <th class="num">Making cost</th>
                            <th class="num">Cost / gross g</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($making['items'] as $item)
                            <tr>
                                <td>{{ $item['item_code'] }}</td>
                                <td>{{ $item['karat'] }}</td>
                                <td class="num">{{ $item['layers'] }}</td>
                                <td class="num">{!! $item['gross'] !!}</td>
                                <td class="num">{!! $item['cost'] !!}</td>
                                <td class="num">{!! $item['per_gram'] !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3">Total</th>
                            <th class="num">{!! $making['gross'] !!}</th>
                            <th class="num">{!! $making['cost'] !!}</th>
                            <th>&nbsp;</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section collapsible>
        <x-slot name="heading">Latest snapshots</x-slot>
        <x-slot name="description">Stored with "Save snapshot": the figures of a moment, for comparison. A snapshot changes no layer.</x-slot>

        @if ($snapshots === [])
            <p class="ej-gl-note">No snapshot has been saved yet.</p>
        @else
            <div style="overflow-x: auto">
                <table class="ej-rt">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>As of</th>
                            <th>Saved</th>
                            <th class="num">Pure rate</th>
                            <th class="num">Priced pure</th>
                            <th class="num">FIFO cost</th>
                            <th class="num">Market value</th>
                            <th class="num">Unrealized</th>
                            <th class="num">Making at cost</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($snapshots as $snapshot)
                            <tr>
                                <td>{{ $snapshot['id'] }}</td>
                                <td>{{ $snapshot['as_of'] }}</td>
                                <td>{{ $snapshot['taken_at'] }}@if ($snapshot['user'] !== '') &middot; {{ $snapshot['user'] }}@endif</td>
                                <td class="num">{!! $snapshot['rate'] !!}</td>
                                <td class="num">{!! $snapshot['qty'] !!}</td>
                                <td class="num">{!! $snapshot['cost'] !!}</td>
                                <td class="num">{!! $snapshot['market'] !!}</td>
                                <td class="num {{ $snapshot['tone'] }}">{!! $snapshot['unrealized'] !!}</td>
                                <td class="num">{!! $snapshot['making'] !!}</td>
                                <td>{{ $snapshot['note'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</div>
