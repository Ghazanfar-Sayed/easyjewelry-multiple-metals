{{-- The item table of a user-designed sheet.

     Driven entirely by App\Support\InvoiceTemplate::activeColumns(): the heading, the order, the
     alignment and the visibility come from the stored template, while the VALUE of every cell
     comes from the column registry's closure - never from anything the user typed.

     The grey column-totals row is generated from the SAME active-column list, so hiding a column
     removes its total cell with it and nothing can end up misaligned. The leading label cell spans
     the leading columns that have no total of their own (at least one), which reproduces the
     built-in wholesale sheet's colspan="2" (S/N + Desc) and adapts when the user reorders.

     Expects: $doc, $tpl, $lines (retail: the $rows arrays; wholesale: raw tbl_invoice_details
     rows), $ctxBase. --}}
@use('App\Support\InvoiceTemplate')

@php
    $columns = InvoiceTemplate::activeColumns($doc, $tpl, $rowinvoice ?? null);
    $lineCount = count($lines);
    $fillerRows = max(0, (int) $tpl['min_rows'] - $lineCount);

    // The grey totals row prints when the template asks for it and at least one visible column can
    // actually total something.
    $showTotalsRow = ! empty($tpl['sections']['totals_row'])
        && array_filter($columns, fn (array $c) => $c['spec']['total'] !== null) !== [];

    // How many leading columns carry no total: that is the label cell's colspan.
    $leading = 0;
    foreach ($columns as $column) {
        if ($column['spec']['total'] !== null) {
            break;
        }
        $leading++;
    }

    // If the user moved a totalled column to the front there is no spare cell for the "Total"
    // caption, so it shares the first cell with that column's own figure instead of swallowing it.
    $labelSharesCell = $leading === 0;
    $leading = max(1, min($leading, count($columns)));
@endphp

<table class="tpl-table tpl-items">

    <thead>
        <tr>
            @foreach ($columns as $column)
                {{-- The registry's width hint (the description needs room, the numeric columns do
                     not); columns without one share whatever is left. --}}
                <td class="tpl-{{ $column['align'] }}"@if ($column['spec']['width'] ?? null) style="width:{{ (int) $column['spec']['width'] }}%"@endif>{{ $column['heading'] }}</td>
            @endforeach
        </tr>
    </thead>

    <tbody>
        @foreach ($lines as $line)
            <tr>
                @php($ctx = array_replace($ctxBase, ['iteration' => $loop->iteration]))
                @foreach ($columns as $column)
                    <td class="tpl-{{ $column['align'] }}">{{ $column['spec']['value']($line, $ctx) }}</td>
                @endforeach
            </tr>
        @endforeach

        {{-- The legacy filler rows, so a short invoice keeps the table's height. --}}
        @for ($filler = 0; $filler < $fillerRows; $filler++)
            <tr>
                @foreach ($columns as $column)
                    <td>&nbsp;</td>
                @endforeach
            </tr>
        @endfor
    </tbody>

    @if ($showTotalsRow)
        <tfoot>
            <tr class="tpl-total-row">
                <td colspan="{{ $leading }}" class="tpl-center">
                    {{ pt('Total') }}@if ($labelSharesCell) {{ $columns[0]['spec']['total']($rowinvoice, $ctxBase) }}@endif
                </td>

                @foreach (array_slice($columns, $leading) as $column)
                    <td class="tpl-{{ $column['align'] }}">{{ $column['spec']['total'] ? $column['spec']['total']($rowinvoice, $ctxBase) : '' }}</td>
                @endforeach
            </tr>
        </tfoot>
    @endif

</table>
