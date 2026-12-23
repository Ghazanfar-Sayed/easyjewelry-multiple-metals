{{-- Payment switch of the cheque forms (enterexpense / editexpense / viewexpense), included inside the
     page's $(document).ready after $(".expense_account").selectize(). App\Support\ChequePayment:
     Credit hides and disables the Bank, which every other term requires (a disabled field is not
     posted, so no bank is stored) and asks for the Party instead. The controller checks it all again. --}}
  var cpBank = $('#expense_account')[0].selectize;

  function cpIsCredit() {
    return $('#payment_mode').val() == '{{ \App\Support\ChequePayment::CREDIT_PARTY }}';
  }

  function cpApply() {
    var credit = cpIsCredit();
    $('.cheque-bank').toggle(!credit);
    $('.cheque-party-required').toggle(credit);
    $('.cheque-number').toggle($('#payment_mode').val() == '{{ \App\Support\ChequePayment::BUY_AND_PAY }}');
    $('#expense_account').prop('required', !credit);
    if (credit) {
      cpBank.clear(true);
      cpBank.disable();
    } else {
      cpBank.enable();
    }
  }

  $('#payment_mode').on('change', cpApply);

  /* Cheque date: later than the voucher's date is a post dated cheque (App\Support\PostDatedCheque) */
  function cpDay(selector) {
    var d = $.trim($(selector).val()).split('/');
    return d.length === 3 ? d[2] + d[1] + d[0] : '';
  }

  function cpDateHint() {
    $('#chequedatehint').text(cpDay('#chequedate') > cpDay('#date')
      ? 'Post dated: the bank goes down on this date.'
      : 'Leave empty if the cheque has the date of the voucher.');
  }

  if (!$('#chequedate').prop('readonly') && !$('#chequedate').prop('disabled')) {
    $('#chequedate').datepicker({ todayBtn: "linked", autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });
  }
  $('#chequedate,#date').on('change changeDate', cpDateHint);
  setTimeout(cpDateHint, 0); // the page fills #date below

  $('#payment_mode').closest('form').on('submit', function (e) {
    var party = $('#party').val();
    var bank = $('#expense_account').val();
    var error = '';
    if (cpIsCredit() && (party === null || party === '' || party == '0')) {
      error = 'Select the party to credit (Payment terms: Credit).';
    } else if (!cpIsCredit() && (bank === null || bank === '' || bank == '0')) {
      error = 'Select the bank or cash account it is paid from.';
    } else if ($('#payment_mode').val() == '{{ \App\Support\ChequePayment::BUY_AND_PAY }}' && cpDay('#chequedate') !== '' && cpDay('#chequedate') < cpDay('#date')) {
      error = 'The cheque date cannot be before the date of the voucher.';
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
    if ($('#payment_mode').val() != '{{ \App\Support\ChequePayment::BUY_AND_PAY }}' || number === '' || cpAsked === key) {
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
