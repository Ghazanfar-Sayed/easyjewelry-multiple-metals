{{-- Enter / Edit / View Cheque: its Payment terms (App\Support\ChequePayment) — Bank, Cheque, Credit Card,
     PDC (the account pays on the cheque date) or Cash; the stored one too when it is no longer offered (Credit, Zelle).
     What it is paid from is partials.cheque-paid-from. $paymentmode: the stored term, Cheque on a new cheque. --}}
<div class="input-group">
    <div class="input-group-prepend"><label class="input-group-text" for="payment_mode">Payment terms</label></div>
    <select class="form-control" name="payment_mode" id="payment_mode" required>
        @foreach (\App\Support\ChequePayment::options($paymentmode ?? null) as $value => $label)
            <option value="{{ $value }}" @selected($value === \App\Support\ChequePayment::mode(old('payment_mode', $paymentmode ?? null)))>{{ $label }}</option>
        @endforeach
    </select>
</div>
