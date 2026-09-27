{{-- viewnonbarcodes.php: the movement list plus the legacy <tfoot> totals. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        /* legacy row highlight: style="background-color: #fff3cd" */
        .fi-ta-row.ej-hl > td, tr.ej-hl > td { background-color: rgba(250, 204, 21, .18) !important; }
        .ej-rt td.ej-credit, .ej-rt th.ej-credit { background: rgba(59, 130, 246, .12); }
        .ej-rt td.ej-debit, .ej-rt th.ej-debit { background: rgba(239, 68, 68, .12); }
    </style>

    {{ $this->content }}

    @php
        $totals = $this->report()['totals'];
    @endphp

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Quantity</th>
                    <th class="num">G.Weight</th>
                    <th class="num">P.Weight</th>
                    <th class="num ej-credit">Credit</th>
                    <th class="num ej-debit">Debit</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $totals['quantity'] !!}</td>
                    <td class="num">{!! $totals['gweight'] !!}</td>
                    <td class="num">{!! $totals['pweight'] !!}</td>
                    <td class="num ej-credit">{!! $totals['credit'] !!}</td>
                    <td class="num ej-debit">{!! $totals['debit'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
