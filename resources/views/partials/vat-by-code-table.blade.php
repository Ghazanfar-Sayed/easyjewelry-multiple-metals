{{--
    Added after the port: the VAT Report's sales and purchases per VAT code of the items
    (VatRegisterService::byVatCode()); $vatCodes = its rows, $money = fn (float) => html.
    Each side is net of its returns, so the VAT columns add up to VAT on Sales − VAT on Sales Return
    and VAT on Purchase − VAT on Purchase Return.
--}}
@php
    $vatCodeTotals = ['sales' => 0.0, 'sales_vat' => 0.0, 'purchases' => 0.0, 'purchases_vat' => 0.0];
    foreach ($vatCodes as $vatCodeRow) {
        foreach (array_keys($vatCodeTotals) as $vatCodeKey) {
            $vatCodeTotals[$vatCodeKey] += $vatCodeRow[$vatCodeKey];
        }
    }
@endphp
<table class="{{ $tableClass }}">
    <thead>
        <tr>
            <th>VAT Code</th>
            <th class="{{ $numClass }}">Sales</th>
            <th class="{{ $numClass }}">VAT on Sales</th>
            <th class="{{ $numClass }}">Purchases</th>
            <th class="{{ $numClass }}">VAT on Purchases</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($vatCodes as $vatCodeRow)
            <tr>
                <td>{{ $vatCodeRow['label'] }}</td>
                <td class="{{ $numClass }}">{!! $money($vatCodeRow['sales']) !!}</td>
                <td class="{{ $numClass }}">{!! $money($vatCodeRow['sales_vat']) !!}</td>
                <td class="{{ $numClass }}">{!! $money($vatCodeRow['purchases']) !!}</td>
                <td class="{{ $numClass }}">{!! $money($vatCodeRow['purchases_vat']) !!}</td>
            </tr>
        @empty
            <tr><td colspan="5">Nothing in this period.</td></tr>
        @endforelse
    </tbody>
    @if (count($vatCodes) > 1)
        <tfoot>
            <tr>
                <td><b>Total</b></td>
                @foreach ($vatCodeTotals as $vatCodeTotal)
                    <td class="{{ $numClass }}"><b>{!! $money($vatCodeTotal) !!}</b></td>
                @endforeach
            </tr>
        </tfoot>
    @endif
</table>
