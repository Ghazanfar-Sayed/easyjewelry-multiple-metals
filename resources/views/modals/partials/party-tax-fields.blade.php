{{-- PORT-ERA ADDITION (FTA plan F3, App\Support\PartyTax): the party's tax profile in the classic
     add / edit party modals. $s is the field-name suffix ("addparty" / "editparty"); the edit modal is
     filled by viewparties from ajaxedit. Keep on any re-port of modaladdparty.php / modaleditparty.php. --}}
<div class="col-md-12"><hr style="margin:6px 0"><b>Tax</b>
  <small style="color:#6c757d">— where the party is and whether it is VAT registered (tax codes, VAT return, FTA Audit File).</small>
</div>

<div class="col-md-4">
  <label>Country</label>
  <select class="form-control country{{ $s }}" name="country{{ $s }}" id="country{{ $s }}">
    @foreach (\App\Support\Countries::LIST as $countryCode => $countryName)
      <option value="{{ $countryCode }}" @selected($countryCode === \App\Support\Countries::UAE)>{{ $countryName }}</option>
    @endforeach
  </select>
</div>

<div class="col-md-4 emiratewrap{{ $s }}">
  <label>Emirate</label>
  <select class="form-control" name="emirate{{ $s }}" id="emirate{{ $s }}">
    <option value="">—</option>
    @foreach (\App\Support\Emirates::LIST as $emirateCode => $emirateName)
      <option value="{{ $emirateCode }}">{{ $emirateName }}</option>
    @endforeach
  </select>
</div>

<div class="col-md-4" style="padding-top:32px">
  <input type="hidden" name="vatregistered{{ $s }}" value="0">
  <label style="font-weight:normal"><input type="checkbox" name="vatregistered{{ $s }}" id="vatregistered{{ $s }}" value="1"> VAT registered (needs its 15-digit TRN)</label>
</div>

<div class="col-md-12 rcwrap{{ $s }}" style="color:#6c757d;margin-top:6px">
  <b>Reverse-charge declaration</b> — gold, silver, platinum, diamonds and precious stones bought by a registered dealer to resell (Cabinet Decision 127/2024). Upload the signed copy as an attachment of the party.
</div>
<div class="col-md-4 rcwrap{{ $s }}">
  <label>Signed On</label>
  <input type="date" class="form-control" name="rcdeclarationdate{{ $s }}" id="rcdeclarationdate{{ $s }}" autocomplete="off">
</div>
<div class="col-md-4 rcwrap{{ $s }}">
  <label>Valid Until</label>
  <input type="date" class="form-control" name="rcdeclarationexpiry{{ $s }}" id="rcdeclarationexpiry{{ $s }}" autocomplete="off">
  <small style="color:#6c757d">Blank = until withdrawn.</small>
</div>
<div class="col-md-4 rcwrap{{ $s }}">
  <label>Reference</label>
  <input class="form-control" name="rcdeclarationref{{ $s }}" id="rcdeclarationref{{ $s }}" maxlength="100" autocomplete="off">
</div>

<div class="col-md-12" style="color:#6c757d;margin-top:6px">
  <b>Self-billing agreement</b> — only for a supplier whose purchases you invoice yourself.
</div>
<div class="col-md-4">
  <label>Agreement / FTA Approval Ref</label>
  <input class="form-control" name="selfbillingref{{ $s }}" id="selfbillingref{{ $s }}" maxlength="100" autocomplete="off">
</div>
<div class="col-md-4">
  <label>From</label>
  <input type="date" class="form-control" name="selfbillingfrom{{ $s }}" id="selfbillingfrom{{ $s }}" autocomplete="off">
</div>
<div class="col-md-4">
  <label>To</label>
  <input type="date" class="form-control" name="selfbillingto{{ $s }}" id="selfbillingto{{ $s }}" autocomplete="off">
</div>

<script>
  $(document).ready(function () {
    var s = @json($s);
    function sync() {
      var uae = $('#country' + s).val() === 'AE';
      // "No TRN" party types (Retail) are not VAT registered
      var noTrn = $('.type' + s).find('option:selected').data('notrn') == 1;
      if (noTrn) { $('#vatregistered' + s).prop('checked', false); }
      $('#vatregistered' + s).prop('disabled', noTrn);
      var registered = $('#vatregistered' + s).is(':checked');
      $('.emiratewrap' + s).toggle(uae);
      $('.rcwrap' + s).toggle(uae && registered);
    }
    $(document).on('change', '#country' + s + ', #vatregistered' + s + ', .type' + s, sync);
    // the edit modal is filled by ajax: viewparties triggers "change" after setting the values
    sync();
  });
</script>
