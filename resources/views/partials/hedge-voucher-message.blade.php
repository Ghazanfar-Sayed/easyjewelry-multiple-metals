{{-- PORT-ERA ADDITION: "Message on hedge voucher" — the customer message printed in a box on this document's
     / fixing's Sales or Purchase Fixing Hedge Voucher (App\Support\HedgeVoucherMessage). It starts with what
     would print (the saved message, else the Settings > Printing default); clearing it prints no message.
     The controller stores it after the save (HedgeVoucherMessage::storeFromRequest): only that column.

     $hedge   the Hedge select (#invoicehedgetype, #billhedgetype, #openinghedgetype): the field shows only
              while it is Hedge (1); null = always shown (a stand-alone fixing)
     $stored  the saved print_message (null on a new document) --}}
@php
    $hedge ??= null;
    $stored ??= null;
@endphp
<div class="row ej-hedge-voucher-message" @if ($hedge) data-hedge="{{ $hedge }}" style="display:none" @endif>
  <div class="col-md-12 form-group">
    <label for="print_message">Message on hedge voucher</label>
    <textarea class="form-control" name="print_message" id="print_message" rows="3" maxlength="{{ \App\Support\HedgeVoucherMessage::MAX_LENGTH }}">{{ \App\Support\HedgeVoucherMessage::fill($stored) }}</textarea>
    <small class="text-muted">Printed in a box on the hedge voucher. Leave it as it is to follow Settings &rsaquo; Printing; clear it to print no message.</small>
  </div>
</div>
@if ($hedge)
<script>
  window.addEventListener('load', function () {
    var box = document.querySelector('.ej-hedge-voucher-message[data-hedge]');
    if (!box || !window.jQuery) { return; }
    var sel = box.getAttribute('data-hedge');
    var sync = function () { box.style.display = String(jQuery(sel).val()) === '1' ? '' : 'none'; };
    jQuery(document).on('change', sel, sync);
    sync();
    setTimeout(sync, 300); // edit pages set the select's value in their own ready handlers
  });
</script>
@endif
