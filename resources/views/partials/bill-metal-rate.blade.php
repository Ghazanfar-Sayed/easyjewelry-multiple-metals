{{-- App\Support\BillMetalRate: the metal rate box of a purchase bill of one metal other than Gold
     (partials/document-metal-rate, id #billmetalrate). Nothing is rendered on a Gold or Mixed bill.
     Variables: $billmetal (the bill's metal, null = Mixed / not chosen yet), $billmetalrate (the value),
     $metalRateReadonly (the view page). --}}
@include('partials.document-metal-rate', ['rateMetal' => $billmetal ?? null, 'rateValue' => $billmetalrate ?? null, 'rateId' => 'billmetalrate', 'metalRateReadonly' => $metalRateReadonly ?? false])
