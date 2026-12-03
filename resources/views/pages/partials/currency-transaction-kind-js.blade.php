{{-- PORT-ERA ADDITION: the Kind switch of Enter / Edit Transaction (currency), App\Support\CurrencyTransactionKind.
     Included at the end of the page's $(document).ready, after payment-rate-js (currencyRates, refreshPaymentRate)
     and after the page's own selectize / stored values. Pass $storedToParty / $storedToAmount on the edit page.
     Normal: Type, Method, cheque, Bank and Exchange Rate (.normal-only) as before. P2P: From Party (#party)
     -> To Party (#toparty, .p2p-only), which must differ (the To list never offers the From party; the save
     is stopped if To is empty or the same, or From is the Federal Tax Authority); no Type / Method / Bank
     (disabled, so not posted). The To amount follows amount x rate; typing it works the rate out instead;
     with one currency on both sides the rate is 1 and hidden. The controller checks it all again. --}}
  $('#toparty').selectize();
  var ctParty = $('#party')[0].selectize;
  var ctToParty = $('#toparty')[0].selectize;
  var ctBank = $('#bank_account')[0].selectize;
  var ctHiddenTo = null; // the From party's option, kept out of the To list
  var ctPair = null;     // "from currency-to currency" the rate was last set for
  var ctAmount = AutoNumeric.getAutoNumericElement('#amount');
  var ctRate = AutoNumeric.getAutoNumericElement('#p2prate');
  var ctToAmount = AutoNumeric.getAutoNumericElement('#to_amount');

  function ctIsP2p() {
    return $('#kind').val() == '{{ \App\Support\CurrencyTransactionKind::P2P }}';
  }

  function ctSyncToParty() {
    if (ctHiddenTo !== null) {
      ctToParty.addOption(ctHiddenTo);
      ctHiddenTo = null;
    }
    var from = ctParty.getValue();
    if (from !== '' && ctToParty.options[from]) {
      if (ctToParty.getValue() == from) {
        ctToParty.clear(true);
      }
      ctHiddenTo = $.extend({}, ctToParty.options[from]);
      ctToParty.removeOption(from, true);
    }
  }

  function ctSameCurrency() {
    return String($('#currency').val() || '') === String($('#to_currency').val() || '');
  }

  // To amount = amount x rate (the rate is 1 with one currency on both sides)
  function ctFromRate() {
    if (!ctIsP2p()) {
      return;
    }
    var amount = ctAmount.getNumber() || 0;
    var rate = ctSameCurrency() ? 1 : (ctRate.getNumber() || 0);
    ctToAmount.set(amount * rate);
  }

  // the To amount typed: the rate it gives
  function ctFromToAmount() {
    var amount = ctAmount.getNumber() || 0;
    if (amount > 0 && !ctSameCurrency()) {
      ctRate.set((ctToAmount.getNumber() || 0) / amount);
    }
  }

  function ctRefreshPair() {
    var from = String($('#currency').val() || '');
    var to = String($('#to_currency').val() || '');
    var same = ctSameCurrency();
    $('.p2p-rate').toggle(!same && to !== '');
    $('#to_amount').prop('readonly', same);
    var abb = $('#currencyabb').val() || '';
    var toabb = $('#to_currencyabb').val() || '';
    $('.p2p_rate_hint').text(same || to === '' ? '' : toabb + ' per 1 ' + abb);
    if (from + '-' + to !== ctPair) {
      var firstPair = ctPair === null;
      ctPair = from + '-' + to;
      // the edit page opens with the stored To amount: its rate is worked out from it, not today's
      if (firstPair && ctStoredToAmount !== null) {
        ctToAmount.set(ctStoredToAmount);
        ctFromToAmount();
        return;
      }
      var fromRate = parseFloat(currencyRates[from] || 1);
      var toRate = parseFloat(currencyRates[to] || 1);
      ctRate.set(same ? 1 : fromRate / toRate);
      ctFromRate();
    }
  }

  var ctStoredToAmount = {!! isset($storedToAmount) && $storedToAmount !== null ? json_encode((float) $storedToAmount) : 'null' !!};

  function ctApplyKind() {
    var p2p = ctIsP2p();
    $('.normal-only').toggle(!p2p);
    $('.p2p-only').toggle(p2p);
    $('#type,#method,#chequedate,#chequenumber,#exchangerate').prop('disabled', p2p);
    $('#type,#method,#bank_account').prop('required', !p2p);
    $('#to_amount,#p2prate').prop('disabled', !p2p);
    if (p2p) {
      ctBank.clear(true);
      ctBank.disable();
      ctToParty.enable();
      $('#toparty').prop('required', true);
      ctRefreshPair();
    } else {
      ctBank.enable();
      ctToParty.clear(true);
      ctToParty.disable();
      $('#toparty').prop('required', false);
    }
    $('#partylabel').text(p2p ? 'From Party' : 'Party');
  }

  // the From party's currency is set by the page's own party handler (refreshPaymentRate): follow it
  var ctPaymentRateRefresh = refreshPaymentRate;
  refreshPaymentRate = function (previousCurrency, abb) {
    ctPaymentRateRefresh(previousCurrency, abb);
    if (ctIsP2p()) {
      ctRefreshPair();
    }
  };

  $('#toparty').on('change', function () {
    var to = ctToParty.getValue();
    if (to === '') {
      $('#to_currency').val('');
      $('#to_currencyabb').val('');
      $('.to_currency_abbchange').html('');
      ctRefreshPair();
      return;
    }
    $.ajax({
      url: "{{ url('/ajax/ajaxgetpartybal') }}",
      method: "get",
      data: {id: to},
      success: function (data) {
        $('#to_currency').val(data[3]);
        $('#to_currencyabb').val(data[4]);
        $('.to_currency_abbchange').html('<b>' + data[4] + '</b>');
        ctRefreshPair();
      },
      dataType: "json"
    });
  });

  $('#kind').on('change', ctApplyKind);
  $('#party').on('change', ctSyncToParty);
  $('#amount').on('keyup change', ctFromRate);
  $('#p2prate').on('keyup change', ctFromRate);
  $('#to_amount').on('keyup change', ctFromToAmount);

  $('#party').closest('form').on('submit', function (e) {
    if (!ctIsP2p()) {
      return;
    }
    var from = ctParty.getValue();
    var to = ctToParty.getValue();
    var error = '';
    if (from === '' || from == '0') {
      error = 'Select a From Party (not the Federal Tax Authority)';
    } else if (to === '' || to == '0') {
      error = 'Select To Party';
    } else if (to == from) {
      error = 'Same Party Selected';
    } else if (!((ctToAmount.getNumber() || 0) > 0)) {
      error = 'The To amount must be above 0';
    }
    if (error !== '') {
      e.preventDefault();
      e.stopImmediatePropagation();
      $('#loader').hide();
      swal("Please try again !", error, "error");
      return false;
    }
  });

  ctApplyKind();
  ctSyncToParty();
  @if (! empty($storedToParty))
  // the stored To party (its currency is set by the page already; the change handler fetches it again)
  ctToParty.setValue({{ (int) $storedToParty }}, true);
  ctRefreshPair();
  @endif
