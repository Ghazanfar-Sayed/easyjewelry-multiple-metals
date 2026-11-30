{{--
  Supplier credit on the classic bill pages (App\Support\SupplierCredit — QuickBooks "Apply credits"):
  part of the bill settled from money the supplier already owes us (an advance, a purchase return, an
  overpayment, an opening balance in our favour). No cash or bank moves. The page loads what the chosen
  supplier has (/ajax/ajaxgetsuppliercredit) and posts `suppliercredit` + `suppliercreditparty`; the server
  refuses more than the credit, more than the bill still owes, or another supplier's / branch's credit.

  @include('partials.supplier-credit', ['creditBill' => $id ?? null, 'creditValue' => $roweditbill->supplier_credit ?? 0])
    creditBill   the saved bill on an edit page (its own credit is left out of what is available), null on Enter Bill
    creditValue  the credit the bill already uses (edit pages)
--}}
@php
    $scAccuracy = (int) cfg('amount_accuracy');
    $scValue = (float) old('suppliercredit', $creditValue ?? 0);
@endphp
<div class="row" id="suppliercreditblock" style="display:none">
  <div class="col-md-6">
    <div class="callout callout-success" style="margin-top:1.9rem;padding:.5rem 1rem">
      <b>Supplier credit</b>: <span id="suppliercreditinfo"></span>
    </div>
  </div>
  <div class="col-md-3">
    <label>Credit Available</label>
    <div class="input-group">
      <input type="text" class="form-control" id="suppliercreditavailable" value="0" autocomplete="off" readonly>
      <div class="input-group-append">
        <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <label>Paid by Supplier Credit</label>
    <div class="input-group">
      <input type="text" class="form-control" name="suppliercredit" id="suppliercredit" inputmode="decimal" autocomplete="off"
             value="{{ number_format($scValue, $scAccuracy, '.', '') }}">
      <div class="input-group-append">
        <button type="button" class="btn btn-success btn-flat" id="suppliercredituse" title="Use as much of the credit as the bill still owes after its payments">Use credit</button>
      </div>
    </div>
    <input type="hidden" name="suppliercreditparty" id="suppliercreditparty" value="">
  </div>
</div>

@push('scripts')
<script>
(function ($) {
  var accuracy = {{ $scAccuracy }};
  var vatRate = {{ (float) cfg('vat_rate') }};
  var bill = {{ (int) ($creditBill ?? 0) }};
  var url = @json(url('/ajax/ajaxgetsuppliercredit'));
  var loadedParty = null;

  function number(value) {
    var n = Number(String(value === undefined || value === null ? '' : value).replace(/,/g, ''));
    return isNaN(n) ? 0 : n;
  }

  /** the credit typed on the page (the role check of the Next button adds it to the payments) */
  window.supplierCreditAmount = function () {
    return number($('#suppliercredit').val());
  };

  /**
   * what the bill still owes after its payment rows: Fix = total, Unfix = total making (with VAT on a tax
   * bill), Unfix + Hedge = total like Fix (the hedge prices the gold: App\Support\SupplierCredit::amountOf),
   * Fix + Hedge = total making too (its Sell fixing books the metal back at total − total making, the
   * rounding included: the supplier is owed the making + VAT exactly, App\Support\HedgeFixing::amount()).
   * The VAT on an Unfix bill's making follows each line: none on a zero-rated line (App\Support\MakingVat);
   * a hedged bill's lines carry the VAT on their making only (window.ejHedgeMakingVat), read the same way.
   */
  function owedAfterPayments() {
    var amount = number($('#totalamountshow').val());
    var fixHedged = $('#billtype').val() == 2 && $('#billhedgetype').val() == 1;
    if (fixHedged || ($('#billtype').val() == 1 && $('#billhedgetype').val() != 1)) {
      var making = 0;
      $('.ptotalmaking').each(function () {
        var lineMaking = number($(this).val());
        var lineVat = number($(this).closest('tbody').find('.pvat').val());
        making += lineMaking;
        if ($('#billtax').val() == 1 && Math.abs(lineVat) >= 0.005) {
          making += lineMaking * vatRate / 100;
        }
      });
      amount = making;
    }
    var paid = 0;
    $('.paymentamount').each(function () { paid += number($(this).val()); });

    return Math.max(0, amount - paid);
  }

  function load() {
    var party = $('#party').val();
    if (!party) {
      $('#suppliercreditblock').hide();
      return;
    }
    $.get(url, { party: party, bill: bill, branch: $('[name=enterbillbranch],[name=editbillbranch]').first().val() }, function (data) {
      // another supplier: its own credit, nothing applied yet
      if (loadedParty !== null && String(loadedParty) !== String(data.party)) {
        $('#suppliercredit').val((0).toFixed(accuracy));
      }
      loadedParty = data.party;
      $('#suppliercreditparty').val(data.party);
      $('#suppliercreditavailable').val(number(data.available).toFixed(accuracy));
      $('#suppliercreditinfo').text(data.message);
      $('#suppliercredit').prop('readonly', number(data.available) <= 0 && window.supplierCreditAmount() <= 0);
      $('#suppliercredituse').prop('disabled', number(data.available) <= 0);
      $('#suppliercreditblock').show();
    }, 'json');
  }

  $(document).on('change', '#party', load);
  $(document).on('click', '#suppliercredituse', function () {
    var use = Math.max(0, Math.min(number($('#suppliercreditavailable').val()), owedAfterPayments()));
    $('#suppliercredit').val(use.toFixed(accuracy));
  });
  $(document).on('blur', '#suppliercredit', function () {
    $(this).val(window.supplierCreditAmount().toFixed(accuracy));
  });
  // the edit pages set the party without a change event
  $(function () { setTimeout(load, 800); });
})(jQuery);
</script>
@endpush
