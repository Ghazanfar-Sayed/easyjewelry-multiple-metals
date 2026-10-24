{{-- Kind switch of the metal transaction forms (entertransactionm / edittransactionm), included inside the
     page's $(document).ready after $(".party,.toparty").selectize(). App\Support\MetalTransactionKind:
     a normal transaction asks Type + Party (the company is the other side, .normal-only); a P2P asks
     From Party (#party) -> To Party (#toparty, .p2p-only), which must be two different parties: the To
     list never offers the From party, and the save is stopped if To is still empty or the same.
     The disabled fields of the other kind are not posted; the controller checks it all again. --}}
  var mtParty = $('#party')[0].selectize;
  var mtToParty = $('#toparty')[0].selectize;
  var mtHiddenTo = null; // the From party's option, kept out of the To list

  function mtIsP2p() {
    return $('#kind').val() == '{{ \App\Support\MetalTransactionKind::P2P }}';
  }

  function mtSyncToParty() {
    if (mtHiddenTo !== null) {
      mtToParty.addOption(mtHiddenTo);
      mtHiddenTo = null;
    }
    var from = mtParty.getValue();
    if (from !== '' && mtToParty.options[from]) {
      if (mtToParty.getValue() == from) {
        mtToParty.clear(true);
      }
      mtHiddenTo = $.extend({}, mtToParty.options[from]);
      mtToParty.removeOption(from, true);
    }
  }

  function mtApplyKind() {
    var p2p = mtIsP2p();
    $('.normal-only').toggle(!p2p);
    $('.p2p-only').toggle(p2p);
    $('#type').prop('disabled', p2p).prop('required', !p2p);
    if (p2p) {
      mtToParty.enable();
    } else {
      mtToParty.clear(true);
      mtToParty.disable();
    }
    $('#partylabel').text(p2p ? 'From Party' : 'Party');
  }

  $('#kind').on('change', mtApplyKind);
  $('#party').on('change', mtSyncToParty);

  $('#party').closest('form').on('submit', function (e) {
    if (!mtIsP2p()) {
      return;
    }
    var to = mtToParty.getValue();
    var error = (to === '' || to == '0') ? 'Select To Party' : (to == mtParty.getValue() ? 'Same Party Selected' : '');
    if (error !== '') {
      e.preventDefault();
      $('#loader').hide();
      swal("Please try again !", error, "error");
      return false;
    }
  });

  mtApplyKind();
  mtSyncToParty();
