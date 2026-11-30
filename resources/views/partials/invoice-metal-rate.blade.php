{{-- App\Support\InvoiceMetalRate: the metal rate box of a sales invoice of one metal other than Gold
     (partials/document-metal-rate, id #invoicemetalrate). Nothing is rendered on a Gold or Mixed invoice.
     Variables: $invoicemetal (the invoice's metal, null = Mixed / not chosen yet), $invoicemetalrate (the value),
     $metalRateReadonly (the view pages). --}}
@include('partials.document-metal-rate', ['rateMetal' => $invoicemetal ?? null, 'rateValue' => $invoicemetalrate ?? null, 'rateId' => 'invoicemetalrate', 'metalRateReadonly' => $metalRateReadonly ?? false])
