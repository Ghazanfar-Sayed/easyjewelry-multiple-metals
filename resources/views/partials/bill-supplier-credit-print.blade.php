{{--
  Printed purchase bill (bill.php sheets, classic and panel): the part settled from the supplier's
  credit (App\Support\SupplierCredit — no cash or bank moved) and what is still to pay. Nothing is
  printed for a bill without supplier credit. Rows of the sheet's "Credited" table.
--}}
@php
    $printCreditAccuracy = (int) cfg('amount_accuracy');
    $printCredit = round((float) ($rowbill->supplier_credit ?? 0), $printCreditAccuracy);
@endphp
@if ($printCredit > 0)
    @php($printSettlement = \App\Support\SupplierCredit::summary($rowbill))
    <tr style="border:0px;border-top: 1px solid black" class="print-supplier-credit">
        <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Paid by Supplier Credit') }}</strong></td>
        <td colspan="2" style="border-bottom:1px solid black;">{{ number_format($printCredit, $printCreditAccuracy) }}</td>
        <td colspan="6" style="border-bottom:1px solid black;">{{ pt('Settled from the supplier\'s credit, no cash or bank') }} &middot; {{ pt('Still to pay') }}: {{ number_format($printSettlement['unpaid'], $printCreditAccuracy) }} {{ fetchcurrencyabb($rowbill->currency) }}</td>
    </tr>
@endif
