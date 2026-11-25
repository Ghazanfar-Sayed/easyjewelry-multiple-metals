{{--
  PORT-ERA ADDITION (multi-line General Journal): the entry form of /enterjournal and /editjournal, in the
  look of the other Classic entry pages (enterjournal / enterexpense: card, red chevron labels, input-group
  icons, a table-bordered line table with the green add / red remove buttons, Save in the card footer). Keep on re-port.
  Expects: $mode ('create' | 'edit'), $journalNo, $currency, $currencyAbb, $branchName, $options (the
  <option> list of every line), $lines (PostsJournalEntries::journalFormLines()), $dateValue, $memo,
  $rateField + $rateValue (the hidden exchange rate input), $saveName (the submit button name),
  optional $saveAndNew (PORT-ERA ADDITION: Save & Close + Save & New, partials/save-buttons, in place of Save).
  Posts lines[<key>][account|debit|credit] to JournalEntryService.
--}}
@php
    $editing = $mode === 'edit';
    $nextKey = $lines === [] ? 0 : max(array_map(fn ($l) => (int) $l['key'], $lines)) + 1;
@endphp
<div class="card">
  <div class="card-header">
    <div class="row">
      <div class="col-md-6">
        <h3 class="card-title">{{ $editing ? 'Edit Journal' : 'Enter Journal' }}</h3>
      </div>
      <div class="col-md-6">
        @if ($branchName !== '')
          <h3 class="card-title" style="float:right"><b><span class="branchname{{ $editing ? 'editjournal' : 'enterjournal' }}">{{ $branchName }}</span></b></h3>
        @endif
      </div>
    </div>
  </div>

  <div class="card-body">

    <div class="row">

      <div class="col-md-4">
        <label>Journal #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <div class="input-group">
          <input type="text" class="form-control" name="journalnumber" id="journalnumber" value="{{ $journalNo }}" autocomplete="off" readonly>
          <div class="input-group-append">
            <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
          </div>
        </div>
      </div>

      <div class="col-md-4">
        <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <div class="input-group">
          <input type="text" class="form-control @error('date') is-invalid @enderror" name="date" id="date" value="{{ $dateValue }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
          <div class="input-group-append">
            <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
          </div>
        </div>
        @error('date') <small class="text-danger">{{ $message }}</small> @enderror
      </div>

      <div class="col-md-4">
        <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <div class="input-group">
          <input class="form-control" name="currencyabb" id="currencyabb" required disabled style="display:none">
          @if ($editing)
            <select class="form-control" name="currency" id="currency" required readonly tabindex="-1" style="pointer-events:none">
              <option value="{{ $currency }}" selected>{{ fetchcurrencyabb($currency) }}</option>
            </select>
          @else
            <select class="form-control @error('currency') is-invalid @enderror" name="currency" id="currency" required>
              <option value="{{ $currency }}" selected>{{ fetchcurrencyabb($currency) }}</option>
              {!! fetchselectoption("tbl_currency","id","currency_abbreviation") !!}
            </select>
          @endif
          <div class="input-group-append">
            <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
          </div>
        </div>
        @error('currency') <small class="text-danger">{{ $message }}</small> @enderror
      </div>

    </div>
    @error('branch') <small class="text-danger">{{ $message }}</small> @enderror

    <br>

    <div class="row">
      <div class="col-md-12">
        <div class="input-group mb-3">
          <div class="input-group-prepend">
            <span class="input-group-text"><b>Memo</b></span>
          </div>
          <input type="text" class="form-control memo" id="memo" name="memo" value="{{ $memo }}" maxlength="1000" aria-label="Memo" autocomplete="off">
        </div>
      </div>
    </div>

    {{-- the legacy hidden exchange rate (filled from the currency by ajaxedit type 2 on create) --}}
    <div style="display:none">
      <input class="form-control autonumericexchangerate" name="{{ $rateField }}" id="{{ $rateField }}" type="text" autocomplete="off" value="{{ $rateValue }}" required>
    </div>

    <br>

    @error('lines') <div class="alert alert-warning" role="alert">{{ $message }}</div> @enderror

    <div class="table-responsive">
    <table class="table table-bordered" id="gj-lines" style="min-width:640px">
      <thead>
        <tr>
          <th width="5%">#</th>
          <th width="50%">Account / Party</th>
          <th width="20%">Debit (<span class="currency_abbchange">{{ $currencyAbb }}</span>)</th>
          <th width="20%">Credit (<span class="currency_abbchange">{{ $currencyAbb }}</span>)</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        @foreach ($lines as $i => $line)
          @include('partials.general-journal-line', ['key' => $line['key'], 'line' => $line, 'number' => $i + 1, 'error' => $errors->first('lines.'.$line['key'])])
        @endforeach
      </tbody>
    </table>
    </div>

    <button type="button" class="btn btn-success" id="gj-add-line" title="Add line" style="float:right;margin:0.1%;"><i class="fas fa-plus"></i></button>

    <br>
    <br>

    <div class="row">

      <div class="col-md-8">
        <small class="text-muted">Each line is a debit or a credit of one account or party. The debit total must equal the credit total before the journal can be saved.</small>
      </div>

      <div class="col-md-4" id="gj-totals" aria-live="polite">

        <label><b>Total Debit</b></label>
        <div class="input-group">
          <input type="text" class="form-control" id="gj-total-debit" value="0.00" autocomplete="off" readonly>
          <div class="input-group-append">
            <span class="input-group-text currency_abbchange"><b>{{ $currencyAbb }}</b></span>
          </div>
        </div>

        <label><b>Total Credit</b></label>
        <div class="input-group">
          <input type="text" class="form-control" id="gj-total-credit" value="0.00" autocomplete="off" readonly>
          <div class="input-group-append">
            <span class="input-group-text currency_abbchange"><b>{{ $currencyAbb }}</b></span>
          </div>
        </div>

        <h5 class="mt-2" style="text-align:right"><span class="badge badge-warning" id="gj-balance">Difference 0.00</span></h5>

      </div>

    </div>

  </div>
  <!-- /.card-body -->

  <div class="card-footer">
    <a href="{{ url('/viewjournals') }}" class="btn btn-default btn-flat" style="float:left">Cancel</a>
    @if (! empty($saveAndNew))
      {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew) --}}
      @include('partials.save-buttons', ['name' => $saveName, 'value' => $saveName, 'id' => $saveName])
    @else
    <button type="submit" class="btn btn-success btn-flat" id="{{ $saveName }}" name="{{ $saveName }}" value="{{ $saveName }}" style="float:right">Save</button>
    @endif
  </div>
  <!-- /.card-footer-->
</div>

<script type="text/template" id="gj-line-template">
@include('partials.general-journal-line', ['key' => '__KEY__', 'line' => ['account' => '', 'label' => '', 'debit' => '', 'credit' => ''], 'number' => '__NO__', 'error' => ''])
</script>

@push('scripts')
<script>
$(function () {
  var amount_accuracy = {{ (int) $amount_accuracy }};
  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var nextKey = {{ (int) $nextKey }};
  var saveButton = $('#{{ $saveName }}, #{{ $saveName }}_new'); // PORT-ERA ADDITION: Save & New follows Save (disabled until balanced)
  var eps = 0.5 / Math.pow(10, amount_accuracy);
  var amountOptions = { modifyValueOnWheel: false, unformatOnSubmit: true, decimalPlaces: amount_accuracy, minimumValue: 0 };

  AutoNumeric.multiple('.autonumericexchangerate', null, { modifyValueOnWheel: false, unformatOnSubmit: true, minimumValue: 0, decimalPlaces: exchange_rate_accuracy });

  function fmt(n) {
    return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: amount_accuracy, maximumFractionDigits: amount_accuracy });
  }
  function num(input) {
    var an = AutoNumeric.getAutoNumericElement(input);
    var v = an ? an.getNumber() : parseFloat(String(input.value).replace(/,/g, ''));
    return isFinite(v) && v !== null ? Number(v) : 0;
  }

  function initLine($tr) {
    var $select = $tr.find('select.gj-account');
    var value = String($select.data('value') || '');
    var label = String($select.data('label') || '');
    // the dropdown opens on <body>: the line table scrolls sideways on a phone (table-responsive)
    $select.selectize({ dropdownParent: 'body' });
    var sz = $select[0].selectize;
    if (value !== '') {
      if (!sz.options[value]) { sz.addOption({ value: value, text: label || value }); }
      sz.setValue(value, true);
    }
    $tr.find('input.gj-amount').each(function () { new AutoNumeric(this, amountOptions); });
  }

  function renumber() {
    var $rows = $('#gj-lines tbody tr.gj-line');
    $rows.each(function (i) { $(this).find('.gj-line-no').text(i + 1); });
    $rows.find('.gj-remove').prop('disabled', $rows.length <= 2);
  }

  function totals() {
    var d = 0, c = 0;
    $('#gj-lines tbody tr.gj-line').each(function () {
      d += num($(this).find('.gj-debit')[0]);
      c += num($(this).find('.gj-credit')[0]);
    });
    var diff = Math.abs(d - c);
    var ok = d >= eps && diff < eps;
    $('#gj-total-debit').val(fmt(d));
    $('#gj-total-credit').val(fmt(c));
    $('#gj-balance').toggleClass('badge-success', ok).toggleClass('badge-warning', !ok)
      .text(ok ? 'Balanced' : (d < eps && c < eps ? 'Enter amounts' : 'Difference ' + fmt(diff)));
    saveButton.prop('disabled', !ok);
    return ok;
  }

  $('#gj-lines tbody tr.gj-line').each(function () { initLine($(this)); });
  renumber();
  totals();

  $('#gj-add-line').on('click', function () {
    var html = $('#gj-line-template').html().replace(/__KEY__/g, nextKey++).replace(/__NO__/g, '');
    var $tr = $(html.trim());
    $('#gj-lines tbody').append($tr);
    initLine($tr);
    renumber();
    totals();
    $tr.find('select.gj-account')[0].selectize.focus();
  });

  $('#gj-lines').on('click', '.gj-remove', function () {
    var $rows = $('#gj-lines tbody tr.gj-line');
    if ($rows.length <= 2) { return; }
    var $tr = $(this).closest('tr');
    $tr.find('input.gj-amount').each(function () { var an = AutoNumeric.getAutoNumericElement(this); if (an) { an.remove(); } });
    var sel = $tr.find('select.gj-account')[0];
    if (sel && sel.selectize) { sel.selectize.destroy(); }
    $tr.remove();
    renumber();
    totals();
  });

  // a line is a debit OR a credit: typing one clears the other (QuickBooks)
  $('#gj-lines').on('input change keyup', 'input.gj-amount', function () {
    if (num(this) > 0) {
      var other = $(this).closest('tr').find($(this).hasClass('gj-debit') ? '.gj-credit' : '.gj-debit')[0];
      var an = other && AutoNumeric.getAutoNumericElement(other);
      if (an && an.getNumber()) { an.clear(); }
    }
    $(this).closest('tr').removeClass('gj-line-invalid table-danger');
    totals();
  });

  saveButton.closest('form').on('submit', function (e) {
    if (!totals()) { e.preventDefault(); $('#loader').hide(); swal('Not balanced !', 'The debit total must equal the credit total.', 'warning'); }
  });

  $('#date').datepicker({ todayBtn: 'linked', autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });
  @if (! $editing && $dateValue === '')
  $('#date').datepicker('setDate', new Date());
  @endif
});
</script>
@endpush
