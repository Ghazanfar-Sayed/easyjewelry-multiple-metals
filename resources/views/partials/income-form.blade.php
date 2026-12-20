{{--
  Income Debit / Credit form (port-era, App\Support\IncomeDocument) — Enter / Edit / View, the Enter Cheque layout.
  Needs: $mode ('enter' | 'edit' | 'view'), $income (the tbl_income_main row or null), $lines (its tbl_income rows),
  $branch, $currency, $number ("INC-n"), $accountOptions (IncomeDocument::accountOptions()), $vatCodes (IncomeDocument::vatCodes()).
  Fields: date, party, direction, currency, exchangerate, reference, memo, account[], memoi[], amount[], vat_code[].
  The totals shown here are only a preview: the controller computes the VAT and totals again (IncomeDocument::save()).
--}}
@php
    $readOnly = $mode === 'view';
    $direction = \App\Support\IncomeDocument::direction(old('direction', $income->direction ?? null));
    $rowsForJs = collect(old('account') !== null
        ? array_map(fn ($i) => ['account' => old('account')[$i] ?? '', 'memo' => old('memoi')[$i] ?? '', 'amount' => old('amount')[$i] ?? '', 'vat_code' => old('vat_code')[$i] ?? \App\Support\IncomeDocument::DEFAULT_VAT_CODE], array_keys((array) old('account')))
        : collect($lines ?? [])->map(fn ($l) => ['account' => (int) $l->account, 'memo' => (string) $l->memo, 'amount' => (float) $l->subtotal, 'vat_code' => (string) $l->vat_code])->all())->values();
    $titles = ['enter' => 'Enter Income', 'edit' => 'Edit Income', 'view' => 'View Income'];
@endphp

  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Income Debit / Credit</h1>
          </div>
          <div class="col-sm-6 text-right">
            @if ($income && $mode !== 'enter')
              @if (\App\Support\MoneyVoucher::canPrint('income.print', $income->creator))
              <a class="btn btn-success" href="{{ url('/incomeprint?id='.(int) $income->id) }}" target="_blank"><i class="fas fa-print"></i> Print {{ \App\Support\IncomeDocument::title($income) }}</a>
              @endif
              @if ($mode === 'view' && \App\Support\LegacyAccess::allows('editincome'))
              <a class="btn btn-warning" href="{{ url('/editincome?id='.(int) $income->id) }}"><i class="fas fa-edit"></i> Edit</a>
              @endif
              @if ($mode === 'view' && $role == 1)
              <a class="btn btn-info" href="{{ url('/incomeaudit?income='.(int) $income->id) }}"><i class="fas fa-history"></i> Audit Log</a>
              @endif
            @endif
            <a class="btn btn-default" href="{{ url('/viewincomes') }}"><i class="fas fa-list"></i> View Income</a>
          </div>
          <div class="col-sm-6"></div>
          <div class="col-sm-6">
            @include('partials.partybalance')
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card income-card {{ $direction === \App\Support\IncomeDocument::CREDIT_PARTY ? 'card-danger' : 'card-success' }} card-outline">
        <div class="card-header">
          <div class="row">
            <div class="col-md-3">
              <h3 class="card-title">{{ $titles[$mode] }}</h3>
            </div>
            <div class="col-md-2"></div>
            <div class="col-md-4">
              <select class="form-control" name="direction" id="direction" title="Debit or credit the party" required @disabled($readOnly)>
                @foreach (\App\Support\IncomeDocument::OPTIONS as $value => $label)
                  <option value="{{ $value }}" @selected($value === $direction)>{{ $label }}</option>
                @endforeach
              </select>
              <small class="text-muted income-direction-hint"></small>
            </div>
            <div class="col-md-3">
              <h3 class="card-title" style="float:right"><b>{{ fetchbranchname($branch) }}</b></h3>
              @if ($mode === 'enter')
              <input type="hidden" class="enterincomebranch" name="enterincomebranch" value="{{ $branch }}"/>
              @endif
            </div>
          </div>
        </div>

        <div class="card-body">
          <div class="row">
            <div class="col-md-4">
              <label>Income #</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
                <input type="text" class="form-control" id="incomenumber" value="{{ $number }}" autocomplete="off" readonly>
                <div class="input-group-append"><span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span></div>
              </div>
            </div>
            <div class="col-md-4">
              <label>Date</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
                <input type="text" class="form-control" name="date" id="date" autocomplete="off" placeholder="dd/mm/yyyy" required @disabled($readOnly)
                       value="{{ old('date', $income ? date('d/m/Y', strtotime((string) $income->date)) : '') }}">
                <div class="input-group-append"><span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span></div>
              </div>
            </div>
            <div class="col-md-4">
              <label>Reference</label> <small class="text-muted income-reference-hint">customer reference</small>
              <div class="input-group">
                <input type="text" class="form-control" name="reference" id="reference" maxlength="100" autocomplete="off" @disabled($readOnly)
                       value="{{ old('reference', $income->reference ?? '') }}">
                <div class="input-group-append"><span class="input-group-text"><i class="fas fa-hashtag" style="color:black"></i></span></div>
              </div>
            </div>
          </div>

          <br>

          <div class="row">
            <div class="col-md-3">
              <label>Currency</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
                <select class="form-control" name="currency" id="currency" required @disabled($readOnly)>
                  <option value="{{ $currency }}" selected>{{ fetchcurrencyabb($currency) }}</option>
                  {!! fetchselectoption("tbl_currency","id","currency_abbreviation") !!}
                </select>
                <div class="input-group-append"><span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span></div>
              </div>
            </div>
            <div class="col-md-3">
              <label>Exchange Rate</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
                <input class="form-control autonumericexchangerate" name="exchangerate" id="exchangerate" type="text" autocomplete="off" required @disabled($readOnly)
                       value="{{ old('exchangerate', $income->exchangerate ?? 1) }}">
                <div class="input-group-append"><span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span></div>
              </div>
            </div>
            <div class="col-md-6">
              <label>Party</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <small class="income-party-hint"></small>
              <div class="input-group">
                <select class="form-control party" name="party" id="party" autocomplete="off" required @disabled($readOnly)>
                  <option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch, 0, $currency, 0, 0) !!}
                </select>
                <div class="input-group-append"><span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span></div>
              </div>
            </div>
          </div>

          <br>

          <div class="row">
            <div class="col-md-12">
              <div class="input-group mb-3">
                <div class="input-group-prepend"><span class="input-group-text"><b>Memo</b></span></div>
                <input type="text" class="form-control memo" id="memo" name="memo" maxlength="500" aria-label="Memo" autocomplete="off" @disabled($readOnly)
                       value="{{ old('memo', $income->memo ?? '') }}">
              </div>
            </div>
          </div>

          <br>

          <table id="table" class="table table-bordered">
            <thead>
              <th width="34%">Income Account</th>
              <th width="22%">Description</th>
              <th width="12%">Amount</th>
              <th width="12%">VAT Code</th>
              <th width="9%">VAT</th>
              <th width="9%">Total</th>
              @unless ($readOnly)<th></th>@endunless
            </thead>
          </table>

          @unless ($readOnly)
          <a class="btn btn-success btnadd" role="button" style="float:right;margin:0.1%;" title="Add a line"><i class="fas fa-plus"></i></a>
          @endunless

          <br><br>

          <div class="row">
            <div class="col-md-8">
              <div class="callout income-callout {{ $direction === \App\Support\IncomeDocument::CREDIT_PARTY ? 'callout-danger' : 'callout-success' }}">
                <h5 class="income-callout-title"></h5>
                <p class="income-callout-text mb-0"></p>
              </div>
            </div>
            <div class="col-md-4">
              <label><b>Subtotal</b></label>
              <div class="input-group">
                <input type="text" class="form-control text-right" id="subtotal" readonly>
                <div class="input-group-append"><span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($currency) }}</b></span></div>
              </div>
              <label><b>VAT</b></label>
              <div class="input-group">
                <input type="text" class="form-control text-right" id="vat" readonly>
                <div class="input-group-append"><span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($currency) }}</b></span></div>
              </div>
              <label><b>Total</b></label>
              <div class="input-group">
                <input type="text" class="form-control text-right font-weight-bold" id="total" readonly>
                <div class="input-group-append"><span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($currency) }}</b></span></div>
              </div>
            </div>
          </div>
        </div>

        <div class="card-footer">
          @if ($mode === 'enter')
            @include('partials.save-buttons', ['name' => 'saveenterincome', 'value' => '1', 'id' => 'saveenterincome'])
          @elseif ($mode === 'edit')
            <button type="submit" class="btn btn-success btn-flat" value="saveeditincome" name="saveeditincome" id="saveeditincome" style="float:right">Save</button>
          @endif
          <a class="btn btn-danger btn-flat" style="float:left" href="{{ url('/viewincomes') }}">Back</a>
        </div>
      </div>
    </section>
  </div>

@push('scripts')
<script>
$(document).ready(function () {
  var mode = @json($mode);
  var readOnly = mode === 'view';
  var branch = {{ $branch !== null ? (int) $branch : 0 }};
  var currency = {{ (int) $currency }};
  var amountAccuracy = {{ (int) $amount_accuracy }};
  var accounts = @json($accountOptions);
  var vatCodes = @json($vatCodes);
  var defaultCode = @json(\App\Support\IncomeDocument::DEFAULT_VAT_CODE);
  var savedLines = @json($rowsForJs);
  var creditValue = '{{ \App\Support\IncomeDocument::CREDIT_PARTY }}';

  if (mode === 'enter' && branch == 0) {
    $('#togopagemodalchoosebranch').val("{{ url('/enterincome') }}?branch=");
    $('#choosebranchmodal').modal({ backdrop: 'static', keyboard: false });
  }

  @if ($income)
  $('#party').val(@json((string) old('party', $income->party)));
  @elseif (old('party'))
  $('#party').val(@json((string) old('party')));
  @endif
  $('.party').selectize();

  // the party's balance (partials.partybalance, as on Enter Bill / Currency Transactions); the currency stays the document's
  function loadPartyBalance(pid) {
    if (!pid) { return; }
    $.ajax({
      url: "{{ url('/ajax/ajaxgetpartybal') }}", method: 'get', data: { id: pid },
      success: function (data) {
        $('.currency_abbpartybalance').html('<b>' + data[4] + '</b>');
        AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
        AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);
      }, dataType: 'json'
    });
  }
  $('#party').on('change', function () { loadPartyBalance($(this).val()); });
  loadPartyBalance($('#party').val());

  var dateOptions = { todayBtn: 'linked', autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' };
  if ($('#date').val() === '') {
    $('#date').datepicker(dateOptions).datepicker('setDate', new Date());
  } else {
    $('#date').datepicker(dateOptions);
  }

  AutoNumeric.multiple('.autonumericexchangerate', null, {
    modifyValueOnWheel: false, unformatOnSubmit: true, minimumValue: 0, decimalPlaces: {{ (int) $exchange_rate_accuracy }}
  });
  var amountFormat = { modifyValueOnWheel: false, unformatOnSubmit: true, decimalPlaces: amountAccuracy };

  // a new document starts with the currency's rate (the cheque does the same)
  $.ajax({
    url: "{{ url('/ajax/ajaxedit') }}", method: 'get', data: { id: $('#currency').val(), type: 2 },
    success: function (data) {
      if (!data) { return; }
      $('.currency_abbchange').html('<b>' + data['currency_abbreviation'] + '</b>');
      if (mode === 'enter' && @json(old('exchangerate') === null)) {
        AutoNumeric.getAutoNumericElement('#exchangerate').set(data['exchange_rate']);
      }
    }
  });

  $(document).on('change', '#currency', function () {
    if ($(this).val() != currency) {
      window.location = window.location.pathname + '?' + (mode === 'enter' ? 'branch=' + branch : 'id={{ (int) ($income->id ?? 0) }}') + '&currency=' + $(this).val();
    }
  });

  function money(value) {
    return Number(value).toLocaleString('en-US', { minimumFractionDigits: amountAccuracy, maximumFractionDigits: amountAccuracy });
  }

  function numberIn(input) {
    return Number(String($(input).val() || '0').replace(/,/g, '')) || 0;
  }

  function recalc() {
    var subtotal = 0, vat = 0;
    $('#table tbody tr').each(function () {
      var amount = numberIn($(this).find('.amount'));
      var code = $(this).find('.vatcode').val();
      var rate = vatCodes[code] ? Number(vatCodes[code].rate) : 0;
      var lineVat = Math.round(amount * rate) / 100;
      $(this).find('.linevat').val(money(lineVat));
      $(this).find('.linetotal').val(money(amount + lineVat));
      subtotal += amount;
      vat += lineVat;
    });
    $('#subtotal').val(money(subtotal));
    $('#vat').val(money(vat));
    $('#total').val(money(subtotal + vat));
  }

  var count = 0;
  function addRow(line) {
    count++;
    line = line || { account: '', memo: '', amount: '', vat_code: defaultCode };
    var options = '<option value="" disabled selected>Select Income Account</option>';
    $.each(accounts, function (id, label) { options += '<option value="' + id + '">' + $('<div>').text(label).html() + '</option>'; });
    var codes = '';
    $.each(vatCodes, function (code, spec) { codes += '<option value="' + code + '">' + $('<div>').text(spec.label).html() + '</option>'; });
    var off = readOnly ? ' disabled' : '';
    var html = '<tbody><tr>'
      + '<td><select class="form-control account account' + count + '" name="account[]" style="width:100%" required' + off + '>' + options + '</select></td>'
      + '<td><input type="text" class="form-control memoi" name="memoi[]" maxlength="500" autocomplete="off" placeholder="Description"' + off + '></td>'
      + '<td><input type="text" class="form-control amount text-right autonumericrowamount' + count + '" name="amount[]" autocomplete="off" placeholder="Amount" required' + off + '></td>'
      + '<td><select class="form-control vatcode" name="vat_code[]"' + off + '>' + codes + '</select></td>'
      + '<td><input type="text" class="form-control linevat text-right" readonly tabindex="-1"></td>'
      + '<td><input type="text" class="form-control linetotal text-right" readonly tabindex="-1"></td>'
      + (readOnly ? '' : '<td><a class="btn btn-danger btnremove" role="button" style="width:100%"><i class="fas fa-trash"></i></a></td>')
      + '</tr></tbody>';
    var $row = $(html).appendTo('#table');
    $row.find('.memoi').val(line.memo);
    $row.find('.vatcode').val(vatCodes[line.vat_code] ? line.vat_code : defaultCode);
    if (line.account !== '' && line.account !== null) { $row.find('.account').val(String(line.account)); }
    AutoNumeric.multiple('.autonumericrowamount' + count, line.amount === '' ? null : Number(line.amount), amountFormat);
    $row.find('.account').selectize();
  }

  if (savedLines.length) {
    $.each(savedLines, function (i, line) { addRow(line); });
  } else if (!readOnly) {
    addRow();
  }
  recalc();

  $(document).on('click', '.btnadd', function () { addRow(); });
  $(document).on('click', '.btnremove', function () {
    $(this).closest('tbody').remove();
    recalc();
  });
  $(document).on('change keyup', '.amount, .vatcode', recalc);

  // what the direction means, in words (App\Support\IncomeDocument)
  function applyDirection() {
    var credit = $('#direction').val() == creditValue;
    $('.income-card').toggleClass('card-danger', credit).toggleClass('card-success', !credit);
    $('.income-callout').toggleClass('callout-danger', credit).toggleClass('callout-success', !credit);
    $('.income-callout-title').text(credit ? 'Credit party — income given back' : 'Debit party — the party owes you');
    $('.income-callout-text').text(credit
      ? 'A refund, rebate or discount: the income accounts and VAT Payable are debited, the party is credited with the total. Put the number of the original document in Reference.'
      : 'Income charged to the party: the party is debited with the total, the income accounts and VAT Payable are credited.');
    $('.income-direction-hint').text(credit ? 'Prints as a (Tax) Credit Note' : 'Prints as a Tax Invoice / Income Debit Note');
    $('.income-party-hint').attr('class', 'income-party-hint ' + (credit ? 'text-danger' : 'text-success')).text(credit ? 'credited with the total' : 'debited with the total');
    $('.income-reference-hint').text(credit ? 'number of the original document' : 'customer reference');
  }
  $('#direction').on('change', applyDirection);
  applyDirection();

  $('#direction').closest('form').on('submit', function (e) {
    var error = '';
    if (!$('#party').val()) {
      error = 'Select the party.';
    } else if ($('#table tbody tr').length === 0) {
      error = 'Add at least one line with an income account and an amount.';
    }
    if (error !== '') {
      e.preventDefault();
      $('#loader').hide();
      swal('Please try again !', error, 'error');
      return false;
    }
  });
});
</script>
@endpush
