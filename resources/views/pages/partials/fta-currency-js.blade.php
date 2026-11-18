{{-- PORT-ERA ADDITION (user decision 2026-11-18): a VAT payment to / refund from the Federal Tax Authority (party 0)
     in a foreign currency, on Enter / Edit Transaction (currency). Included inside the page's $(document).ready() after
     pages.partials.payment-rate-js (it calls refreshPaymentRate()).

     Another party brings its own currency (ajaxgetpartybal), read-only, and the bank must be in it ("Wrong Bank
     Selected"). The FTA has no currency of its own: the payment is made in the currency of the bank account used, so
     the Currency box becomes a dropdown (#ftacurrency, AED when the FTA is chosen) and a bank in another currency
     switches the payment to the bank's currency instead of being refused. Changing the currency clears the bank. --}}
  function isFtaParty() {
      var pid = $('.party').val();
      return pid !== null && pid !== undefined && String(pid) === '0';
  }

  function showFtaCurrency(on) {
      $('#ftacurrency').toggle(on);
      $('#currencyabb').toggle(!on);
  }

  // sets the payment's currency (#currency), its abbreviation everywhere and refreshes the Exchange Rate field
  function setPaymentCurrency(currency) {
      var previousCurrency = $('#currency').val();
      var abb = $('#ftacurrency option[value="' + parseInt(currency, 10) + '"]').text();
      $('#currency').val(currency);
      $('#ftacurrency').val(String(currency));
      $('#currencyabb').val(abb);
      $('.currency_abbchange').html('<b>' + abb + '</b>');
      refreshPaymentRate(previousCurrency, abb);
  }

  $('#ftacurrency').on('change', function () {
      setPaymentCurrency($(this).val());
      $('.bank_account').data('selectize').setValue('', true);
  });
