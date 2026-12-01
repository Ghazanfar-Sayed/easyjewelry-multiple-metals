{{-- App\Support\DocumentMetalRate: a document (purchase bill, sales invoice) of one metal other than Gold has no ounce
     rate. Where a Gold document shows Rate (Ounce), it shows the price of one PURE gram of its metal in the base
     currency, pre-filled from Metal Types and editable per document (posted as metal_rate). Its lines are priced at it
     (window.ejMetalValue in layouts/app, which finds it by .ej-document-metal-rate) and it follows Rate (Ounce)'s
     Fix / Unfix rule (window.ejApplyFixType: 0 and locked on an Unfix document W/O Hedge). The page keeps the gold
     Rate (Ounce) / Rate (g) inputs, hidden, so they post what they always did. Nothing is rendered on a Gold or
     Mixed document.
     Variables: $rateMetal (the document's metal, null = Mixed / not chosen yet), $rateValue (the value),
     $rateId (the input's id: billmetalrate / invoicemetalrate), $metalRateReadonly (the view pages). --}}
@if (\App\Support\DocumentMetalRate::applies($rateMetal ?? null))
<label>{{ \App\Support\DocumentMetalRate::label($rateMetal) }}</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control autonumericexchangerate ej-document-metal-rate" name="{{ \App\Support\DocumentMetalRate::INPUT }}" id="{{ $rateId ?? 'documentmetalrate' }}"
               placeholder="{{ \App\Support\Metal::label($rateMetal) }} rate"
               value="{{ round((float) ($rateValue ?? 0), (int) cfg('exchange_rate_accuracy')) }}"
               data-default="{{ (float) \App\Support\DocumentMetalRate::default($rateMetal) }}"
               data-metal="{{ \App\Support\Metal::label($rateMetal) }}"
               autocomplete="off" required @if ($metalRateReadonly ?? false) readonly @endif>

        <div class="input-group-append">
          <span class="input-group-text"><b>{{ \App\Support\DocumentMetalRate::currency() }}/g</b></span>
        </div>
      </div>
@endif
