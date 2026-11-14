{{--
  The settlement of a saved purchase bill on the classic view pages (viewbill / viewbillwholesale):
  its amount, payment rows, the part paid by supplier credit (App\Support\SupplierCredit), what is still
  to pay and the status — and, while it still owes something and the supplier has credit, "Apply
  supplier credit" (QuickBooks applies credits to open bills in Pay Bills), posted to /applysuppliercredit.
  The card sits inside the page's own <form>, so its fields belong to the empty <form id="formapplysuppliercredit">
  the page closes with (the HTML form attribute; forms cannot nest).

  @include('partials.bill-supplier-credit', ['bill' => $roweditbill])   inside the page
  <form method="post" action="{{ url('/applysuppliercredit') }}" id="formapplysuppliercredit"></form>   after its </form>
--}}
@php
    $scSettlement = \App\Support\SupplierCredit::summary($bill);
    $scAccuracy = (int) cfg('amount_accuracy');
    $scCurrency = fetchcurrencyabb($bill->currency);
    $scSpare = max(0.0, \App\Support\SupplierCredit::available((int) $bill->party, (int) $bill->id) - $scSettlement['credit']);
    $scRoom = min($scSettlement['unpaid'], $scSpare);
    $scCanApply = $scRoom > 0 && \App\Support\LegacyAccess::allows('editbill');
@endphp
<div class="card card-outline card-success" id="billsettlement">
  <div class="card-header">
    <h3 class="card-title">Settlement</h3>
    <span class="badge {{ str_starts_with($scSettlement['status'], 'Paid') ? 'badge-success' : ($scSettlement['status'] === 'Unpaid' ? 'badge-danger' : 'badge-warning') }}" style="float:right;font-size:.9rem">{{ $scSettlement['status'] }}</span>
  </div>
  <div class="card-body">
    <div class="row">
      <div class="col-md-3"><label>Bill Amount</label><div>{{ number_format($scSettlement['amount'], $scAccuracy) }} {{ $scCurrency }}</div></div>
      <div class="col-md-3"><label>Paid (cash / bank)</label><div>{{ number_format($scSettlement['payments'], $scAccuracy) }} {{ $scCurrency }}</div></div>
      <div class="col-md-3"><label>Paid by Supplier Credit</label><div id="billsuppliercredit"><b>{{ number_format($scSettlement['credit'], $scAccuracy) }} {{ $scCurrency }}</b></div></div>
      <div class="col-md-3"><label>Still to Pay</label><div>{{ number_format($scSettlement['unpaid'], $scAccuracy) }} {{ $scCurrency }}</div></div>
    </div>

    @if ($scCanApply)
      <hr>
        <input type="hidden" form="formapplysuppliercredit" name="_token" value="{{ csrf_token() }}">
        {{-- EditGuard: refused when the bill changed after this page was opened (no edit lock is taken by viewing it) --}}
        <input type="hidden" form="formapplysuppliercredit" name="{{ \App\Support\EditGuard::FIELD }}" value="{{ \App\Support\EditGuard::token('bill', $bill->id) }}">
        <input type="hidden" form="formapplysuppliercredit" name="id" value="{{ $bill->id }}">
        <input type="hidden" form="formapplysuppliercredit" name="saveapplysuppliercredit" value="1">
        <div class="row">
          <div class="col-md-6">
            <p class="mb-1">{{ trim((string) fetchpartyname($bill->party)) }} has <b>{{ number_format($scSpare, $scAccuracy) }} {{ $scCurrency }}</b> of credit you can use. Applying it settles the bill without moving cash or bank.</p>
          </div>
          <div class="col-md-3">
            <label>Credit to Apply</label>
            <input type="text" class="form-control" form="formapplysuppliercredit" name="suppliercreditamount" inputmode="decimal" autocomplete="off" value="{{ number_format($scRoom, $scAccuracy, '.', '') }}" required>
          </div>
          <div class="col-md-3">
            <label>&nbsp;</label>
            <button type="submit" form="formapplysuppliercredit" class="btn btn-success btn-flat btn-block">Apply supplier credit</button>
          </div>
        </div>
    @endif
  </div>
</div>
