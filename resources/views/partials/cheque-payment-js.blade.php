{{-- Payment switch of the cheque forms (enterexpense / editexpense / viewexpense), included inside the
     page's $(document).ready after $(".expense_account").selectize(). App\Support\ChequePayment:
     Buy and Pay shows and requires the Bank; Credit Party hides and disables it (a disabled field is not
     posted, so no bank is stored) and asks for the Party instead. The controller checks it all again. --}}
  var cpBank = $('#expense_account')[0].selectize;

  function cpIsCredit() {
    return $('#payment_mode').val() == '{{ \App\Support\ChequePayment::CREDIT_PARTY }}';
  }

  function cpApply() {
    var credit = cpIsCredit();
    $('.cheque-bank').toggle(!credit);
    $('.cheque-party-required').toggle(credit);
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
      error = 'Select the party to credit (Credit Party).';
    } else if (!cpIsCredit() && (bank === null || bank === '' || bank == '0')) {
      error = 'Select the bank the cheque is paid from (Buy and Pay).';
    }
    if (error !== '') {
      e.preventDefault();
      $('#loader').hide();
      swal("Please try again !", error, "error");
      return false;
    }
  });

  cpApply();
