{{--
  PORT-ERA ADDITION (multi-line General Journal, QuickBooks-style "Make General Journal Entries"):
  the entry form of /enterjournal and /editjournal. Keep on re-port.
  Expects: $mode ('create' | 'edit'), $journalNo, $currency, $currencyAbb, $branchName, $options (the
  <option> list of every line), $lines (PostsJournalEntries::journalFormLines()), $dateValue, $memo,
  $rateField + $rateValue (the hidden exchange rate input), $saveName (the submit button name).
  Posts lines[<key>][account|debit|credit] to JournalEntryService.
--}}
@php
    $editing = $mode === 'edit';
    $nextKey = $lines === [] ? 0 : max(array_map(fn ($l) => (int) $l['key'], $lines)) + 1;
@endphp
<div class="gj-card">
  <div class="gj-card-head">
    <div class="gj-head-left">
      <span class="gj-icon"><i class="fas fa-book"></i></span>
      <div>
        <h3 class="gj-title">{{ $editing ? 'Edit general journal entry' : 'New general journal entry' }}</h3>
        <p class="gj-sub">Every entry must contain equal debits and credits. It posts immediately to the ledgers and financial reports.</p>
      </div>
    </div>
    @if ($branchName !== '')
      <span class="gj-branch-badge"><i class="fas fa-store-alt"></i> <span class="branchname{{ $editing ? 'editjournal' : 'enterjournal' }}">{{ $branchName }}</span></span>
    @endif
  </div>

  <div class="gj-card-body">
    <div class="row">
      <div class="col-md-2 col-6 form-group">
        <label class="gj-label" for="journalnumber">Journal #</label>
        <input type="text" class="form-control" name="journalnumber" id="journalnumber" value="{{ $journalNo }}" autocomplete="off" readonly>
      </div>
      <div class="col-md-3 col-6 form-group">
        <label class="gj-label" for="date">Date <span class="gj-req">*</span></label>
        <div class="input-group">
          <input type="text" class="form-control @error('date') is-invalid @enderror" name="date" id="date" value="{{ $dateValue }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
          <div class="input-group-append"><span class="input-group-text"><i class="fas fa-calendar"></i></span></div>
        </div>
        @error('date') <div class="gj-field-error">{{ $message }}</div> @enderror
      </div>
      <div class="col-md-2 col-12 form-group">
        <label class="gj-label" for="currency">Currency <span class="gj-req">*</span></label>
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
        @error('currency') <div class="gj-field-error">{{ $message }}</div> @enderror
      </div>
      <div class="col-md-5 col-12 form-group">
        <label class="gj-label" for="memo">Memo / description</label>
        <textarea class="form-control memo" id="memo" name="memo" rows="1" maxlength="1000" placeholder="Reason for this journal entry" autocomplete="off">{{ $memo }}</textarea>
      </div>
    </div>
    @error('branch') <div class="gj-field-error mb-2">{{ $message }}</div> @enderror

    {{-- the legacy hidden exchange rate (filled from the currency by ajaxedit type 2 on create) --}}
    <div style="display:none">
      <input class="form-control autonumericexchangerate" name="{{ $rateField }}" id="{{ $rateField }}" type="text" autocomplete="off" value="{{ $rateValue }}" required>
    </div>

    <div class="gj-lines-head">
      <h4>Lines</h4>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="gj-add-line"><i class="fas fa-plus mr-1"></i> Add line</button>
    </div>
    @error('lines') <div class="alert alert-warning py-2 mb-2" role="alert">{{ $message }}</div> @enderror

    <table class="gj-lines" id="gj-lines">
      <thead>
        <tr>
          <th class="gj-col-no">#</th>
          <th>Account / party</th>
          <th class="gj-col-amt text-right">Debit (<span class="currency_abbchange">{{ $currencyAbb }}</span>)</th>
          <th class="gj-col-amt text-right">Credit (<span class="currency_abbchange">{{ $currencyAbb }}</span>)</th>
          <th class="gj-col-del"><span class="sr-only">Remove</span></th>
        </tr>
      </thead>
      <tbody>
        @foreach ($lines as $i => $line)
          @include('partials.general-journal-line', ['key' => $line['key'], 'line' => $line, 'number' => $i + 1, 'error' => $errors->first('lines.'.$line['key'])])
        @endforeach
      </tbody>
    </table>

    <div class="gj-totals" id="gj-totals" aria-live="polite">
      <div class="gj-totals-amounts">
        <span>Debit <strong id="gj-total-debit">0.00</strong></span>
        <span>Credit <strong id="gj-total-credit">0.00</strong></span>
        <span class="gj-pill gj-pill-warn" id="gj-balance">Difference 0.00</span>
      </div>
      <span class="gj-muted small"><span class="currency_abbchange">{{ $currencyAbb }}</span></span>
    </div>
    <p class="gj-help">Each line debits or credits one account or party; a line is either a debit or a credit. The debit total must equal the credit total before the entry can be {{ $editing ? 'saved' : 'posted' }}. Statements, the trial balance and party balances show it as soon as it is saved.</p>
  </div>

  <div class="gj-card-foot">
    <a href="{{ url('/viewjournals') }}" class="btn btn-outline-secondary">Cancel</a>
    <button type="submit" class="btn btn-success" id="{{ $saveName }}" name="{{ $saveName }}" value="{{ $saveName }}">
      <i class="fas fa-check mr-1"></i> {{ $editing ? 'Save changes' : 'Post journal entry' }}
    </button>
  </div>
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
  var saveButton = $('#{{ $saveName }}');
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
    $select.selectize();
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
    $('#gj-total-debit').text(fmt(d));
    $('#gj-total-credit').text(fmt(c));
    $('#gj-balance').toggleClass('gj-pill-ok', ok).toggleClass('gj-pill-warn', !ok)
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
    $(this).closest('tr').removeClass('gj-line-invalid');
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
