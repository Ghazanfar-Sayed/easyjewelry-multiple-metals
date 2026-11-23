{{-- PORT-ERA ADDITION (user decision 2026-11-18): the Exchange Rate field of Enter / Edit Transaction (currency),
     included inside the page's $(document).ready() after exchange_rate_accuracy is set. The page passes $currencyRates
     (App\Support\PaymentRate::rates(): today's rate of every currency) and calls refreshPaymentRate(previousCurrency, abb)
     each time it sets #currency from the party: a new currency refills the rate, the same currency keeps the rate typed
     (or, on the edit page, the stored one); the base currency (id 1) is 1 and read-only. --}}
  var currencyRates = @json($currencyRates ?? []);
  var baseCurrencyAbb = @json((string) fetchcurrencyabb(1));

  AutoNumeric.multiple(".autonumericexchangerate", null, {
      modifyValueOnWheel: false,
      unformatOnSubmit: true,
      minimumValue: 0,
      decimalPlaces: exchange_rate_accuracy,
  });

  function refreshPaymentRate(previousCurrency, abb) {
      var currency = String($('#currency').val() || '');
      var rate = AutoNumeric.getAutoNumericElement('#exchangerate');
      if (!rate) {
          return;
      }
      var base = currency === '' || parseInt(currency, 10) <= 1;

      $('#exchangerate').prop('readonly', base);
      if (base) {
          rate.set(1);
          $('.exchangerate_hint').text('');
          return;
      }
      if (String(previousCurrency || '') !== currency || !(rate.getNumber() > 0)) {
          rate.set(currencyRates[currency] || 1);
      }
      $('.exchangerate_hint').text(baseCurrencyAbb + ' per 1 ' + (abb || ''));
  }
