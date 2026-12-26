{{-- The cheque forms (enterexpense / editexpense / viewexpense), included inside the page's $(document).ready after
     $(".expense_account").selectize(). App\Support\ChequePayment: Paid from and every line are an account or a party
     ("P-<id>"); the cheque number and date follow the Payment terms; VAT is charged on the expense and income lines only,
     money moved to a bank, to cash or to a party has none. The controller checks it all again. --}}
  var cpVatRate = {{ (float) $vat_rate }};
  var cpVatFree = {{ \Illuminate\Support\Js::from(\App\Support\ChequePayment::vatFreeAccounts()) }};

  function cpIsParty(value) {
    return /^{{ \App\Support\ChequePayment::PARTY_PREFIX }}\d+$/.test(value || '');
  }

  function cpIsPdc() {
    return $('#payment_mode').val() == '{{ \App\Support\ChequePayment::PDC }}';
  }

  /* Cheque or PDC: it has a cheque number */
  function cpIsCheque() {
    return cpIsPdc() || $('#payment_mode').val() == '{{ \App\Support\ChequePayment::BUY_AND_PAY }}';
  }

  function cpApply() {
    var party = cpIsParty($('#expense_account').val());
    $('.cheque-from-party').toggle(party);
    $('.cheque-from-account').toggle(!party);
    $('.cheque-number').toggle(cpIsCheque());
    $('.cheque-date').toggle(cpIsPdc());
  }

  $('#payment_mode, #expense_account').on('change', cpApply);

  /* Whether the line of this .pto select carries no VAT */
  function cpLineVatFree(select) {
    var value = $(select).val();
    return cpIsParty(value) || cpVatFree.indexOf(parseInt(value, 10)) !== -1;
  }

  /* "VAT recoverable" says nothing about a line without VAT */
  function cpMarkLines() {
    $('select.pto').each(function () {
      var free = cpLineVatFree(this);
      var recoverable = $(this).closest('tr').find('.vatrecoverable');
      if (free) { recoverable.val('1'); }
      recoverable.css('visibility', free ? 'hidden' : 'visible');
    });
  }

  function cpTotals() {
    var subtotal = 0;
    var taxed = 0;
    $('.amount').each(function () {
      var amount = Number($(this).val().replace(/,/g, ''));
      subtotal += amount;
      if (!cpLineVatFree($(this).closest('tr').find('select.pto'))) { taxed += amount; }
    });
    var vat = $('#taxtype').val() == 2 ? 0 : taxed * (cpVatRate / 100);

    AutoNumeric.getAutoNumericElement('.subtotal').set(subtotal);
    AutoNumeric.getAutoNumericElement('.vat').set(vat);
    AutoNumeric.getAutoNumericElement('.total').set(subtotal + vat);
  }

  $(document).on('change keyup', '.amount, #taxtype', cpTotals);
  $(document).on('change', 'select.pto', function () { cpMarkLines(); cpTotals(); });
  $(document).on('click', '.btnremove', function () {
    $(this).closest('tbody').remove();
    cpTotals();
  });

  /* The cheque date of a PDC (App\Support\PostDatedCheque) */
  function cpDay(selector) {
    var d = $.trim($(selector).val()).split('/');
    return d.length === 3 ? d[2] + d[1] + d[0] : '';
  }

  if (!$('#chequedate').prop('readonly') && !$('#chequedate').prop('disabled')) {
    $('#chequedate').datepicker({ todayBtn: "linked", autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });
  }

  $('#payment_mode').closest('form').on('submit', function (e) {
    var from = $('#expense_account').val();
    var error = '';
    if (from === null || from === '' || from == '0') {
      error = 'Select the account or party it is paid from.';
    } else if ($('select.pto').filter(function () { return $(this).val() === from; }).length) {
      error = 'The same account or party is what the cheque is paid from and what a line charges. Choose another one for the line.';
    } else if (cpIsPdc() && cpDay('#chequedate') <= cpDay('#date')) {
      error = @json(\App\Support\PostDatedCheque::DATE_ERROR);
    }
    if (error !== '') {
      e.preventDefault();
      $('#loader').hide();
      swal("Please try again !", error, "error");
      return false;
    }
    return cpNumberFree(this, e);
  });

  /* A cheque number already used on the bank stops the save and asks, like QuickBooks (App\Support\ChequeNumberCheck).
     "Use it anyway" presses the same Save button again, so the page's other checks (closing date, single save) run as
     always; the server checks it too. */
  var cpField = '{{ \App\Support\ChequeNumberCheck::FIELD }}';
  var cpAsking = false;
  var cpAsked = null;

  function cpNumberFree(form, e) {
    var number = $.trim($('#chequenumber').val());
    var key = parseInt($('#expense_account').val(), 10) + ':' + number;
    if (!cpIsCheque() || number === '' || cpIsParty($('#expense_account').val()) || cpAsked === key) {
      cpAsked = null;
      return true;
    }

    e.preventDefault();
    $('#loader').hide();
    if (cpAsking) { return false; }
    cpAsking = true;
    var button = (e.originalEvent && e.originalEvent.submitter) || $(form).find(':submit').get(0);

    function save(anyway) {
      $(form).find('input[name="' + cpField + '"]').remove();
      if (anyway) { $('<input type="hidden">').attr('name', cpField).val(key).appendTo(form); }
      cpAsked = key;
      button.click();
    }

    $.ajax({
      url: '{{ url('/ajax/ajaxchequenumberused') }}',
      dataType: 'json',
      data: { bank: $('#expense_account').val(), number: number, id: {{ (int) ($roweditexpense->id ?? 0) }} },
    }).done(function (r) {
      if (!r.warning) { cpAsking = false; save(false); return; }
      swal({
        title: 'Cheque number already used',
        text: r.warning,
        icon: 'warning',
        buttons: ['Go back', 'Use it anyway'],
        dangerMode: true,
        closeOnClickOutside: false,
      }).then(function (anyway) {
        cpAsking = false;
        if (anyway) { save(true); } else { $('#chequenumber').focus(); }
      });
    }).fail(function () {
      cpAsking = false;
      save(false); // the server still stops a used number
    });

    return false;
  }

  cpApply();
