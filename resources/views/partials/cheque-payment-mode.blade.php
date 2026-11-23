{{-- Enter / Edit / View Cheque: how the cheque is settled (App\Support\ChequePayment) — Buy and Pay
     (paid now from the Bank) or Credit Party (owed to the Party: no bank, the party is credited).
     $paymentmode: the stored mode, Buy and Pay on a new cheque. partials.cheque-payment-js toggles the
     Bank (.cheque-bank) and the Party marker (.cheque-party-required). --}}
<select class="form-control" name="payment_mode" id="payment_mode" style="width:100%" title="Payment" required>
    @foreach (\App\Support\ChequePayment::OPTIONS as $value => $label)
        <option value="{{ $value }}" @selected($value === \App\Support\ChequePayment::mode(old('payment_mode', $paymentmode ?? null)))>{{ $label }}</option>
    @endforeach
</select>
