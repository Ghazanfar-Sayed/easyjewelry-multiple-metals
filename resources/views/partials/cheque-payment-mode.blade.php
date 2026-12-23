{{-- Enter / Edit / View Cheque: its Payment terms (App\Support\ChequePayment) — Cheque, Cash, Bank Wire, Card,
     Zelle (paid now from the Bank) or Credit (owed to the Party: no bank, the party is credited).
     $paymentmode: the stored term, Cheque on a new cheque. partials.cheque-payment-js toggles the
     Bank (.cheque-bank) and the Party marker (.cheque-party-required). --}}
<div class="input-group">
    <div class="input-group-prepend"><label class="input-group-text" for="payment_mode">Payment terms</label></div>
    <select class="form-control" name="payment_mode" id="payment_mode" required>
        @foreach (\App\Support\ChequePayment::OPTIONS as $value => $label)
            <option value="{{ $value }}" @selected($value === \App\Support\ChequePayment::mode(old('payment_mode', $paymentmode ?? null)))>{{ $label }}</option>
        @endforeach
    </select>
</div>
