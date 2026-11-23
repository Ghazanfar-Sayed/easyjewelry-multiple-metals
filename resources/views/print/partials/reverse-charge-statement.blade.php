{{-- FTA plan F6: the reverse-charge statement (Cabinet Decision No. 127 of 2024), English and, on an
     Arabic print, Arabic. The caller decides when it shows: only when the document has a reverse-charge
     line (App\Support\TaxInvoice::hasReverseCharge() / TaxInvoice->reverseCharge). Used by
     partials/tax-particulars (the tax invoice) and the hedge vouchers. --}}
{{ \App\Support\TaxInvoice::RC_STATEMENT }}
@if (\App\Support\PrintLocale::arabic())<div class="rc-ar">{{ \App\Support\TaxInvoice::RC_STATEMENT_AR }}</div>@endif
