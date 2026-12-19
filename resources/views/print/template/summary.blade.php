{{-- The label/value totals rows under the item table.

     These read tbl_invoice, not the lines, so they are deliberately independent of the item
     columns: hiding the "Making Amount" COLUMN must not hide the "Making Amount" TOTAL.

     Which rows print is decided by InvoiceTemplate::activeSummary(), which ANDs the template's
     "summary" / "vat_lines" flags with PrintLocale::showVat() - so outside the UAE a document that
     carries no VAT still prints only lines that add up.

     Expects: $doc, $tpl, $ctxBase, $rowinvoice. --}}
@use('App\Support\InvoiceTemplate')

@php
    $summary = InvoiceTemplate::activeSummary($doc, $tpl, $rowinvoice->vat ?? 0, $rowinvoice ?? null);
@endphp

@if ($summary !== [])
    <table class="tpl-table tpl-summary" style="margin-top:-1px">
        @foreach ($summary as $key => $spec)
            <tr>
                <td class="tpl-label" style="width:60%">{{ pt($spec['label']) }}</td>
                <td class="tpl-end">
                    {{ $spec['value']($rowinvoice, $ctxBase) }}@if ($spec['currency']) {{ $ctxBase['currencyabb'] }}@endif
                </td>
            </tr>
        @endforeach
    </table>
@endif
