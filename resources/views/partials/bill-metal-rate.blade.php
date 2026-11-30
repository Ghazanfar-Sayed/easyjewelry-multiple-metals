{{-- App\Support\BillMetalRate: a purchase bill of one metal other than Gold has no ounce rate. Where a Gold bill
     shows Rate (Ounce), it shows the price of one PURE gram of its metal in the base currency, pre-filled from
     Metal Types and editable per bill (posted as metal_rate). Its lines are priced at it (window.ejMetalValue in
     layouts/app) and it follows Rate (Ounce)'s Fix / Unfix rule (window.ejApplyFixType: 0 and locked on an Unfix
     bill W/O Hedge). The page keeps the gold Rate (Ounce) / Rate (g) inputs, hidden, so they post what they
     always did. Nothing is rendered on a Gold or Mixed bill.
     Variables: $billmetal (the bill's metal, null = Mixed / not chosen yet), $billmetalrate (the value),
     $metalRateReadonly (the view page). --}}
@if (\App\Support\BillMetalRate::applies($billmetal ?? null))
<label>{{ \App\Support\BillMetalRate::label($billmetal) }}</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control autonumericexchangerate" name="{{ \App\Support\BillMetalRate::INPUT }}" id="billmetalrate"
               placeholder="{{ \App\Support\Metal::label($billmetal) }} rate"
               value="{{ round((float) ($billmetalrate ?? 0), (int) cfg('exchange_rate_accuracy')) }}"
               data-default="{{ (float) \App\Support\BillMetalRate::default($billmetal) }}"
               data-metal="{{ \App\Support\Metal::label($billmetal) }}"
               autocomplete="off" required @if ($metalRateReadonly ?? false) readonly @endif>

        <div class="input-group-append">
          <span class="input-group-text"><b>{{ \App\Support\BillMetalRate::currency() }}/g</b></span>
        </div>
      </div>
@endif
