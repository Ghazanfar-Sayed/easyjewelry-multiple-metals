{{-- Enter / Edit / View Cheque: what the cheque is paid from, an account or a party in one list (App\Support\ChequePayment, the
     values of the journals: an account id or "P-<party id>"). A party is credited with the total.
     $branch, $currency: whose accounts and parties are listed. $partyname: the party named on a cheque that an account pays (a
     received e-invoice's supplier, or one chosen when the form asked for a party): kept as it is, not asked for.
     $addaccount: false on the View page. partials.cheque-payment-js toggles the two texts. --}}
<div class="col-md-4 cheque-paid-from">
  <label for="expense_account">Paid from</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @if ($addaccount ?? true)@include('partials.add-account-button', ['accountType' => 1])@endif

  <div class="input-group">
    <select class="form-control expense_account" name="expense_account" id="expense_account" autocomplete="off" required><option value="" disabled selected>Select account or party</option>{!! \App\Support\ChequePayment::sourceOptions($branch, $currency) !!}</select>
    <div class="input-group-append">
      <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
    </div>
  </div>
  <small class="form-text text-muted cheque-from-party" style="display:none">The party is credited with the total; settle it later with a currency transaction (Pay).</small>
  @if ((int) ($partyname ?? 0) > 0)
  <input type="hidden" name="party" id="party" value="{{ (int) $partyname }}">
  <small class="form-text text-muted cheque-from-account">Party on this cheque: <b>{{ fetchpartyname((int) $partyname) }}</b></small>
  @endif
  @if ($addaccount ?? true)
  @include('partials.add-account-hint')
  @endif
</div>
