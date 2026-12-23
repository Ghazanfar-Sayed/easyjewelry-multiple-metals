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

  $('#payment_mode').closest('form').on('submit', function (e) {
    var party = $('#party').val();
    var bank = $('#expense_account').val();
    var error = '';
    if (cpIsCredit() && (party === null || party === '' || party == '0')) {
      error = 'Select the party to credit (Payment terms: Credit).';
    } else if (!cpIsCredit() && (bank === null || bank === '' || bank == '0')) {
      error = 'Select the bank or cash account it is paid from.';
    }
    if (error !== '') {
      e.preventDefault();
      $('#loader').hide();
      swal("Please try again !", error, "error");
      return false;
    }
  });

  cpApply();
