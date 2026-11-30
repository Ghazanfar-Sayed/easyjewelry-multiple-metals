{{-- The rate line of a bill print. A Gold (or Mixed) bill: "Gold Rate @ $ x/Oz  AED y/g", exactly as before. A bill of
     one metal other than Gold has no ounce rate (App\Support\BillMetalRate): "Silver Rate @ AED x/pure g", its own metal rate.
     Variables: $rateBill (the tbl_bill row), $rateAccuracy (decimals), $rateGram (the gold AED/g when the page has it). --}}
@if (\App\Support\BillMetalRate::applies($rateBill->metal_type_id ?? null))
{{ \App\Support\Metal::label($rateBill->metal_type_id) }} {{ pt('Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; {{ \App\Support\BillMetalRate::currency() }} {{ number_format((float) \App\Support\BillMetalRate::of($rateBill), (int) $rateAccuracy) }}/{{ pt('pure g') }}
@else
{{ pt('Gold Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;$ {{ number_format((float) $rateBill->metalozrate, (int) $rateAccuracy) }}/{{ pt('Oz') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; AED {{ number_format((float) ($rateGram ?? \App\Support\PrintGoldRate::gram($rateBill)), (int) $rateAccuracy) }}/{{ pt('g') }}
@endif
