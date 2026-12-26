{{-- PORT-ERA ADDITION: "Item Details" pop-up of a bill / invoice line (Classic), like WinGold's Item Details
     window: the line's weights, rates, amounts and tax in four aligned columns (Weight / Quantity | Rate | Amount |
     Tax), the stone rate and value among them (they are hidden on the line itself, App\Support\Stones).

     It is a VIEW ONTO THE LINE ROW, never a second calculator: on open it reads the row's inputs by class
     (.pgweight, .pstoneweight, .pstonerate, .ppurity, .pqty, .punitmaking, .ptotalmaking, .psubtotal, .ptotal…);
     every edit is written into the row input (its AutoNumeric, so the formatting stays) and the row's 'change' is
     triggered, so the page's own handlers work the line out; the pop-up then reads the results back. An input is
     editable here exactly when the row lets it be typed (not readonly / disabled / hidden — the stone rate is
     hidden on the row but always typed here). Close / X / Esc / the backdrop put the row back as it was when the
     pop-up opened; Save keeps it; ‹ › save and move to the previous / next line. Enter moves on, and saves in the
     last input.

     window.ejItemDetails.open($tbody)     open it on a line (the gem button on every row does this)
     window.ejItemDetails.autoOpen($tbody) the page calls it once an item is chosen on a line (bills: every item;
                                           invoices: non-barcode items only, scanning pieces stays fast)

     Pushed with the page's scripts (outside its <form>), so nothing in it is posted.

     $taxField       the document's Tax / Tax-Free select id (billtax / invoicetax; 2 = Tax-Free)
     $exchangeField  the document's exchange-rate input id
     $makingInBase   the wholesale pages: their making is in the base currency (subtotal = (making + metal +
                     stones) ÷ exchange rate)
     $purityDifference  the bill pages: the item's standard purity (the row's .pstandardpurity) next to the actual one
                     typed on the line, and what is between them in pure grams (App\Support\PurityDifference)
     $vat_rate       the page's VAT rate (shared by its controller) --}}
@php
    $makingInBase ??= false;
    $purityDifference ??= false;
    $itemDetailsConfig = [
        'taxField' => $taxField,
        'exchangeField' => $exchangeField,
        'makingInBase' => (bool) $makingInBase,
        'purityDifference' => (bool) $purityDifference,
        'vatRate' => (float) ($vat_rate ?? 0),
        'weightDp' => (int) ($weight_accuracy ?? cfg('weight_accuracy')),
        'amountDp' => (int) ($amount_accuracy ?? cfg('amount_accuracy')),
        'base' => (string) fetchcurrencyabb(1),
    ];
@endphp
<style>
  #ejItemDetailsModal .ej-idm-grid th.ej-idm-head { background: #f4f6f9; border: 1px solid #dee2e6; text-align: center; font-weight: 600; }
  #ejItemDetailsModal .ej-idm-grid th.ej-idm-group { background: #f4f6f9; border: 1px solid #dee2e6; font-weight: 600; padding: .2rem .5rem; }
  #ejItemDetailsModal .ej-idm-grid td { vertical-align: middle; padding: .2rem .25rem; }
  #ejItemDetailsModal .ej-idm-grid td.ej-idm-label { text-align: right; white-space: nowrap; font-size: .85rem; color: #495057; }
  #ejItemDetailsModal .ej-idm-grid input { min-width: 6.5rem; }
  #ejItemDetailsModal .ej-idm-nav { position: absolute; top: 50%; transform: translateY(-50%); z-index: 2; width: 2.5rem; height: 2.5rem; }
  #ejItemDetailsModal .ej-idm-nav.ej-idm-prev { left: .4rem; }
  #ejItemDetailsModal .ej-idm-nav.ej-idm-next { right: .4rem; }
  #ejItemDetailsModal input[readonly] { background-color: #e9ecef; }
</style>
<div class="modal fade" id="ejItemDetailsModal" tabindex="-1" role="dialog" aria-labelledby="ejItemDetailsTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title text-white" id="ejItemDetailsTitle"><i class="fas fa-gem"></i> Item Details</h5>
        <div class="ml-auto">
          <button type="button" class="btn btn-sm btn-success ej-idm-save" title="Save (keep this line)"><i class="fas fa-save"></i></button>
          <button type="button" class="btn btn-sm btn-danger" data-dismiss="modal" title="Close (undo the changes made here)"><i class="fas fa-times"></i></button>
        </div>
      </div>
      <div class="modal-body px-5 position-relative">
        <button type="button" class="btn btn-secondary rounded-circle ej-idm-nav ej-idm-prev" title="Previous line"><i class="fas fa-chevron-left"></i></button>
        <button type="button" class="btn btn-secondary rounded-circle ej-idm-nav ej-idm-next" title="Next line"><i class="fas fa-chevron-right"></i></button>

        <div class="form-row mb-2">
          <div class="col-md-3">
            <label class="mb-0 small">Item</label>
            <input type="text" class="form-control form-control-sm" data-idm="item" readonly tabindex="-1">
          </div>
          <div class="{{ $purityDifference ? 'col-md-3' : 'col-md-5' }}">
            <label class="mb-0 small">Description</label>
            <input type="text" class="form-control form-control-sm" data-idm="desc" autocomplete="off">
          </div>
          @if ($purityDifference)
          <div class="col-md-2">
            <label class="mb-0 small">Standard Purity</label>
            <input type="text" class="form-control form-control-sm text-right" data-idm="standardpurity" readonly tabindex="-1">
          </div>
          @endif
          <div class="col-md-2">
            <label class="mb-0 small">{{ $purityDifference ? 'Actual Purity' : 'Purity' }}</label>
            <input type="text" class="form-control form-control-sm text-right" data-idm="purity" autocomplete="off" inputmode="decimal">
          </div>
          @if ($purityDifference)
          <div class="col-md-2">
            <label class="mb-0 small">Difference</label>
            <input type="text" class="form-control form-control-sm text-right" data-idm="puritydifference" readonly tabindex="-1">
          </div>
          @else
          <div class="col-md-2">
            <label class="mb-0 small">Net Weight (g) <i class="fas fa-info-circle text-muted" title="Gross weight − stone weight"></i></label>
            <input type="text" class="form-control form-control-sm text-right" data-idm="netweight" readonly tabindex="-1">
          </div>
          @endif
        </div>

        <div class="border rounded p-2 table-responsive">
          <table class="table table-sm table-borderless mb-0 ej-idm-grid">
            <thead>
              <tr>
                <th colspan="2" class="ej-idm-head">Weight / Quantity</th>
                <th colspan="2" class="ej-idm-head">Rate</th>
                <th colspan="2" class="ej-idm-head">Amount</th>
                <th colspan="2" class="ej-idm-head">Tax</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td class="ej-idm-label">Gross Weight (g)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="gweight" autocomplete="off" inputmode="decimal"></td>
                <td class="ej-idm-label">Making Rate (<span class="ej-idm-making-cur"></span>/g) <i class="fas fa-info-circle text-muted" title="Per gram of the gross weight, stones included"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="unitmaking" autocomplete="off" inputmode="decimal"></td>
                <td class="ej-idm-label">Making Value (<span class="ej-idm-making-cur"></span>)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="totalmaking" autocomplete="off" inputmode="decimal"></td>
                <td class="ej-idm-label">Tax @ <span class="ej-idm-vat-rate"></span>%</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="taxmaking" readonly tabindex="-1"></td>
              </tr>
              <tr>
                <td class="ej-idm-label">Stone Weight (g)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="stoneweight" autocomplete="off" inputmode="decimal"></td>
                <td class="ej-idm-label">Stone Rate ({{ $itemDetailsConfig['base'] }}/g)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="stonerate" autocomplete="off" inputmode="decimal"></td>
                <td class="ej-idm-label">Stone Value (<span class="ej-idm-cur"></span>)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="stonevalue" readonly tabindex="-1"></td>
                <td class="ej-idm-label">Tax on stones <i class="fas fa-info-circle text-muted" title="No VAT on stones"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="taxstone" readonly tabindex="-1"></td>
              </tr>
              <tr>
                <td class="ej-idm-label">{{ $purityDifference ? 'Actual Pure Wt.' : 'Pure Weight' }} (g) <i class="fas fa-info-circle text-muted" title="{{ $purityDifference ? 'Net weight × actual purity: what the supplier is owed' : 'Net weight × purity' }}"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="pweight" readonly tabindex="-1"></td>
                <td class="ej-idm-label">Metal Rate (<span class="ej-idm-cur"></span>/g) <i class="fas fa-info-circle text-muted" title="Metal value ÷ pure weight"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="metalrate" readonly tabindex="-1"></td>
                <td class="ej-idm-label">Metal Value (<span class="ej-idm-cur"></span>)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="metalvalue" readonly tabindex="-1"></td>
                <td class="ej-idm-label">Tax on metal</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="taxmetal" readonly tabindex="-1"></td>
              </tr>
              @if ($purityDifference)
              <tr><th colspan="8" class="ej-idm-group">Purity</th></tr>
              <tr>
                <td class="ej-idm-label">Net Weight (g) <i class="fas fa-info-circle text-muted" title="Gross weight − stone weight"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="netweight" readonly tabindex="-1"></td>
                <td class="ej-idm-label">Standard Pure Wt. (g) <i class="fas fa-info-circle text-muted" title="Net weight × standard purity: what the stock gets"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="standardpweight" readonly tabindex="-1"></td>
                <td class="ej-idm-label">Purity Diff. (g) <i class="fas fa-info-circle text-muted" title="Actual − standard pure weight: + a loss, − a gain"></i></td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="puritydiff" readonly tabindex="-1"></td>
                <td class="ej-idm-label ej-idm-purity-value">Purity Diff. Value (<span class="ej-idm-cur"></span>) <i class="fas fa-info-circle text-muted" title="Its part of the metal value"></i></td>
                <td class="ej-idm-purity-value"><input type="text" class="form-control form-control-sm text-right" data-idm="puritydiffvalue" readonly tabindex="-1"></td>
              </tr>
              @endif
              <tr><th colspan="8" class="ej-idm-group">Totals</th></tr>
              <tr>
                <td class="ej-idm-label">No of Pieces</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="qty" autocomplete="off" inputmode="numeric"></td>
                <td class="ej-idm-label font-weight-bold">Total Amount (<span class="ej-idm-cur"></span>)</td>
                <td><input type="text" class="form-control form-control-sm text-right font-weight-bold" data-idm="subtotal" autocomplete="off" inputmode="decimal"></td>
                <td class="ej-idm-label">Total Tax (<span class="ej-idm-cur"></span>)</td>
                <td><input type="text" class="form-control form-control-sm text-right" data-idm="vat" readonly tabindex="-1"></td>
                <td class="ej-idm-label font-weight-bold">Net Amount (<span class="ej-idm-cur"></span>)</td>
                <td><input type="text" class="form-control form-control-sm text-right font-weight-bold" data-idm="total" autocomplete="off" inputmode="decimal"></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer justify-content-between">
        <div class="font-weight-bold small ej-idm-status"></div>
        <div>
          <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
          <button type="button" class="btn btn-success ej-idm-save"><i class="fas fa-save"></i> Save</button>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
(function ($) {
  var cfg = @json($itemDetailsConfig);
  var $modal = $('#ejItemDetailsModal');

  // the line inputs this pop-up mirrors: dp = their decimals ('w' weight, 'a' amount), text = a plain text input,
  // fixed = never typed here, hidden = hidden on the row but still typed here (the stone rate)
  var FIELDS = {
    desc: { sel: '.pdesc', text: true },
    purity: { sel: '.ppurity', dp: 'w' },
    gweight: { sel: '.pgweight', dp: 'w' },
    stoneweight: { sel: '.pstoneweight', dp: 'w' },
    pweight: { sel: '.ppweight', dp: 'w', fixed: true },
    qty: { sel: '.pqty', dp: 0 },
    unitmaking: { sel: '.punitmaking', dp: 'a' },
    stonerate: { sel: '.pstonerate', dp: 'a', hidden: true },
    totalmaking: { sel: '.ptotalmaking', dp: 'a' },
    stonevalue: { sel: '.pstonevalue', dp: 'a', fixed: true },
    subtotal: { sel: '.psubtotal', dp: 'a' },
    vat: { sel: '.pvat', dp: 'a', fixed: true },
    total: { sel: '.ptotal', dp: 'a' }
  };
  // where the cursor goes on open: the first of these the line lets you type that is still empty
  var FOCUS_ORDER = ['gweight', 'qty', 'unitmaking', 'totalmaking', 'subtotal', 'total'];

  var state = { tbody: null, snapshot: null, saved: false };

  function num(value) { return window.ejNum ? window.ejNum(value) : (parseFloat(String(value || '').replace(/,/g, '')) || 0); }
  function decimals(dp) { return dp === 'w' ? cfg.weightDp : (dp === 'a' ? cfg.amountDp : (dp || 0)); }
  function fmt(value, dp) {
    var places = decimals(dp);
    return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: places, maximumFractionDigits: places });
  }
  function round(value, dp) { var f = Math.pow(10, decimals(dp)); return Math.round((Number(value) + Number.EPSILON) * f) / f; }
  function an(input) { return input && window.AutoNumeric ? AutoNumeric.getAutoNumericElement(input) : null; }
  function popup(key) { return $modal.find('[data-idm="' + key + '"]'); }
  function row(key) { return state.tbody ? state.tbody.find(FIELDS[key].sel).first() : $(); }

  function raw(key) {
    var $input = row(key);
    if (! $input.length) { return FIELDS[key].text ? '' : 0; }
    if (FIELDS[key].text) { return $input.val(); }
    var element = an($input[0]);
    return element ? num(element.getNumber()) : num($input.val());
  }

  function editable(key) {
    var $input = row(key);
    return $input.length > 0 && ! FIELDS[key].fixed && ! $input.prop('readonly') && ! $input.prop('disabled')
      && (FIELDS[key].hidden || $input.css('display') !== 'none');
  }

  // put a value in the line input (its AutoNumeric keeps the formatting) and let the page work the line out
  function write(key, value) {
    var $input = row(key);
    if (! $input.length) { return; }
    var element = FIELDS[key].text ? null : an($input[0]);
    try {
      if (element) { element.set(value); } else { $input.val(value); }
    } catch (e) {
      return;   // outside what the line allows (e.g. a negative weight): the line keeps its value
    }
    // invoice pages: their .pqty handler sets the gross weight from a grouped item's weight per piece; on any other
    // line it would only wipe the weight, so the quantity is put in without it
    if (key === 'qty') {
      var $each = state.tbody.find('.pgroupableachgweight');
      if ($each.length && ! (num($each.val()) > 0)) { return; }
    }
    $input.trigger('change');
  }

  function taxRate() {
    var taxFree = String($('#' + cfg.taxField).val()) === '2' || String(state.tbody.find('.ptaxable').val()) === '2';
    return taxFree ? 0 : cfg.vatRate;
  }

  function docCurrency() {
    return $.trim($('.currency_abbchange').first().text()) || cfg.base;
  }

  function itemRows() {
    if (! state.tbody) { return $(); }
    return state.tbody.parent().children('tbody').filter(function () { return $(this).find('.pid').length > 0; });
  }

  function itemText() {
    var $select = state.tbody.find('select.pid');
    var text = $.trim($select.find('option:selected').text());
    if (! text && $select[0] && $select[0].selectize) {
      text = $.trim(state.tbody.find('.selectize-input .item').first().text());
    }
    return text;
  }

  // a purity as App\Support\PurityDifference::format() shows it: at least three decimals, up to six
  function purityText(value) {
    return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 6 });
  }

  // a bill line's standard purity against the actual one typed (App\Support\PurityDifference::line(), which the server
  // works out again on save): what the stock gets, what is between them, and on a Fix bill what that cost
  function purityOf($tbody) {
    var value = function (selector) { return num($tbody.find(selector).first().val()); };
    var actual = value('.ppurity'), standard = value('.pstandardpurity'), pure = value('.ppweight');
    if (! (standard > 0) || ! (actual > 0) || round(actual, 'w') === round(standard, 'w')) {
      return { standard: actual, difference: 0, weight: pure, grams: 0, value: 0 };
    }
    var weight = round(Math.max(0, value('.pgweight') - value('.pstoneweight')) * standard, 'w');
    var grams = round(pure - weight, 'w');
    var metal = Math.max(0, value('.psubtotal') - value('.ptotalmaking') - value('.pstonevalue'));
    return { standard: standard, difference: round(actual - standard, 6), weight: weight, grams: grams, value: pure > 0 ? round(metal * grams / pure, 'a') : 0 };
  }

  // read the line back into the pop-up (the input being typed in keeps what is typed)
  function refresh() {
    if (! state.tbody) { return; }
    var focused = document.activeElement;
    var put = function (key, text, isEditable) {
      var $p = popup(key);
      $p.prop('readonly', ! isEditable).attr('tabindex', isEditable ? null : -1);
      if ($p[0] !== focused) { $p.val(text); }
    };

    $.each(FIELDS, function (key, field) {
      var present = row(key).length > 0;
      put(key, field.text ? raw(key) : (present ? fmt(raw(key), field.dp) : ''), editable(key));
    });

    var exchangeRate = num($('#' + cfg.exchangeField).val()) || 1;
    var net = Math.max(0, raw('gweight') - raw('stoneweight'));
    var making = cfg.makingInBase ? raw('totalmaking') / exchangeRate : raw('totalmaking');
    var metalValue = round(raw('subtotal') - making - raw('stonevalue'), 'a');
    var pure = raw('pweight');
    var rate = taxRate();
    var vat = raw('vat');
    var makingTax = Math.abs(vat) < 0.5 / Math.pow(10, cfg.amountDp) ? 0 : round(making * rate / 100, 'a');
    var metalTax = round(vat - makingTax, 'a');

    put('item', itemText(), false);
    put('netweight', fmt(net, 'w'), false);
    if (cfg.purityDifference) {
      var purity = purityOf(state.tbody);
      put('standardpurity', purityText(purity.standard), false);
      put('puritydifference', purityText(purity.difference), false);
      put('standardpweight', fmt(purity.weight, 'w'), false);
      put('puritydiff', fmt(purity.grams, 'w'), false);
      put('puritydiffvalue', fmt(purity.value, 'a'), false);
      $modal.find('.ej-idm-purity-value').css('visibility', String($('#billtype').val()) === '2' ? 'visible' : 'hidden');   // Unfix: owed in grams
    }
    put('metalvalue', fmt(metalValue, 'a'), false);
    put('metalrate', fmt(pure > 0 ? metalValue / pure : 0, 'a'), false);
    put('taxmaking', fmt(makingTax, 'a'), false);
    put('taxstone', fmt(0, 'a'), false);
    put('taxmetal', fmt(Math.abs(metalTax) < 0.5 / Math.pow(10, cfg.amountDp) ? 0 : metalTax, 'a'), false);

    var currency = docCurrency();
    $modal.find('.ej-idm-cur').text(currency);
    $modal.find('.ej-idm-making-cur').text(cfg.makingInBase ? cfg.base : currency);
    $modal.find('.ej-idm-vat-rate').text(fmt(rate, 2));

    var $rows = itemRows();
    var index = $rows.index(state.tbody);
    $modal.find('.ej-idm-prev').prop('disabled', index <= 0);
    $modal.find('.ej-idm-next').prop('disabled', index < 0 || index >= $rows.length - 1);
    $modal.find('.ej-idm-status').text([
      index + 1, itemText(), raw('desc'), fmt(raw('purity'), 'w'), fmt(raw('gweight'), 'w') + ' g', fmt(raw('total'), 'a') + ' ' + currency
    ].join('  |  '));
  }

  function takeSnapshot() {
    var snapshot = {};
    $.each(FIELDS, function (key, field) {
      var $input = row(key);
      if (! $input.length) { return; }
      var element = field.text ? null : an($input[0]);
      snapshot[key] = element ? { number: element.getNumericString() } : { text: $input.val() };
    });
    state.snapshot = snapshot;
    state.saved = false;
  }

  // Close / X / Esc / backdrop: the line as it was when the pop-up opened (every mirrored input, the worked-out ones too)
  function restore() {
    if (! state.tbody || ! state.snapshot) { return; }
    $.each(state.snapshot, function (key, value) {
      var $input = row(key);
      var element = an($input[0]);
      try {
        if (element && value.number !== undefined) { element.set(value.number); } else { $input.val(value.text); }
      } catch (e) { /* the line keeps what it has */ }
    });
    window.ejItemDetails.hints();
  }

  function focusFirst() {
    var target = null;
    $.each(FOCUS_ORDER, function (i, key) {
      if (! target && editable(key) && ! (raw(key) > 0)) { target = key; }
    });
    if (! target) {
      $.each(FOCUS_ORDER, function (i, key) { if (! target && editable(key)) { target = key; } });
    }
    if (target) { popup(target).trigger('focus').trigger('select'); }
  }

  function show($tbody) {
    state.tbody = $tbody;
    takeSnapshot();
    refresh();
  }

  function editableInputs() {
    return $modal.find('input[data-idm]').filter(function () { return ! $(this).prop('readonly'); });
  }

  window.ejItemDetails = {
    open: function ($tbody) {
      $tbody = $($tbody).first();
      if (! $tbody.length) { return; }
      if ($modal.hasClass('show') && state.tbody) {
        if (state.tbody[0] !== $tbody[0]) {
          state.saved = true;   // opening another line keeps this one
          show($tbody);
          focusFirst();
        } else {
          refresh();
        }
        return;
      }
      show($tbody);
      $modal.modal('show');
    },

    autoOpen: function ($tbody) {
      this.open($tbody);
    },

    // under each line's Stone Wt: its net weight and its stone value (the stone value is hidden on the line); under a
    // bill line's Purity: the standard one and the difference in pure grams
    hints: function () {
      var currency = docCurrency();
      $('.ej-item-details-open').closest('tbody').each(function () {
        var $tbody = $(this);
        var stoneWeight = num($tbody.find('.pstoneweight').val());
        var stoneValue = num($tbody.find('.pstonevalue').val());
        var netText = stoneWeight > 0 ? 'Net ' + Math.max(0, num($tbody.find('.pgweight').val()) - stoneWeight).toFixed(cfg.weightDp) + ' g' : '';
        var valueText = stoneWeight > 0 || stoneValue > 0 ? 'Stones ' + fmt(stoneValue, 'a') + ' ' + currency : '';
        var $net = $tbody.find('.pnetweight');
        var $value = $tbody.find('.pstonevaluehint');
        if ($net.text() !== netText) { $net.text(netText); }
        if ($value.text() !== valueText) { $value.text(valueText); }
        if (cfg.purityDifference) {
          var purity = purityOf($tbody);
          var $purity = $tbody.find('.ppurityhint');
          var purityHint = purity.difference !== 0 ? 'Std ' + purityText(purity.standard) + ' · Diff ' + fmt(purity.grams, 'w') + ' g' : '';
          if ($purity.text() !== purityHint) { $purity.text(purityHint); }
        }
      });
    }
  };

  $(document).on('click', '.ej-item-details-open', function (e) {
    e.preventDefault();
    window.ejItemDetails.open($(this).closest('tbody'));
  });

  $modal.on('shown.bs.modal', focusFirst);

  $modal.on('hide.bs.modal', function () {
    if (! state.saved) { restore(); }
    state.tbody && state.tbody.find('.ptotal').removeClass('ej-item-details-typing');
  });

  $modal.on('hidden.bs.modal', function () {
    state.tbody = null;
    state.snapshot = null;
    state.saved = false;
  });

  $modal.on('click', '.ej-idm-save', function () {
    state.saved = true;
    $modal.modal('hide');
  });

  $modal.on('click', '.ej-idm-prev, .ej-idm-next', function () {
    var $rows = itemRows();
    var target = $rows.eq($rows.index(state.tbody) + ($(this).hasClass('ej-idm-next') ? 1 : -1));
    if (target.length) {
      window.ejItemDetails.open(target);
    }
  });

  $modal.on('input', 'input[data-idm]', function () {
    var key = $(this).data('idm');
    if (! FIELDS[key] || ! editable(key)) { return; }
    write(key, FIELDS[key].text ? $(this).val() : num($(this).val()));
    refresh();
  });

  $modal.on('focus', 'input[data-idm]', function () {
    $(this).trigger('select');
    // a hedged document keeps a total typed here as it keeps one typed on the line (layouts/app ejHedgeMakingVat)
    if ($(this).data('idm') === 'total' && state.tbody) { row('total').addClass('ej-item-details-typing'); }
  });

  $modal.on('blur', 'input[data-idm]', function () {
    if ($(this).data('idm') === 'total' && state.tbody) { row('total').removeClass('ej-item-details-typing'); }
    setTimeout(refresh, 0);
  });

  // Enter: on to the next input the line lets you type; in the last one, Save
  $modal.on('keydown', 'input[data-idm]', function (e) {
    if (e.key !== 'Enter') { return; }
    e.preventDefault();
    var $inputs = editableInputs();
    var index = $inputs.index(this);
    if (index < 0 || index >= $inputs.length - 1) {
      $modal.find('.ej-idm-save').first().trigger('click');
    } else {
      $inputs.eq(index + 1).trigger('focus');
    }
  });

  // the page's own handlers (and its 500 ms totals) keep changing the line: the hints and an open pop-up follow
  setInterval(function () {
    window.ejItemDetails.hints();
    if ($modal.hasClass('show') && state.tbody) {
      if (! $.contains(document, state.tbody[0])) {
        state.saved = true;   // its line was removed
        $modal.modal('hide');
        return;
      }
      refresh();
    }
  }, 500);
})(jQuery);
</script>
