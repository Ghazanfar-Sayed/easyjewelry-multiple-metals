{{-- PORT-ERA ADDITION (FTA plan F3, App\Support\PartyTax): the party's tax profile in the classic
     add / edit party modals. $s is the field-name suffix ("addparty" / "editparty"); the edit modal is
     filled by viewparties from ajaxedit. Keep on any re-port of modaladdparty.php / modaleditparty.php.
     E-invoicing W0 adds the buyer data block (App\Support\PartyEInvoice). --}}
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

{{-- E-invoicing W0 (App\Support\PartyEInvoice, PINT-AE terms): the buyer data an e-invoice needs. The street is
     the KYC "Address"; the Peppol ID and the "E-invoice ready" badge are worked out from the fields. --}}
<div class="col-md-12" style="margin-top:6px"><b>E-invoicing</b>
  <span class="badge" id="einvoiceready{{ $s }}" style="margin-left:6px"></span>
  <small style="color:#6c757d">— a party with a TRN gets e-invoices: it needs the address (street = <i>Address</i> below), city, emirate and a legal registration.</small>
</div>
<div class="col-md-4">
  <label>City</label>
  <input class="form-control" name="city{{ $s }}" id="city{{ $s }}" maxlength="{{ \App\Support\PartyEInvoice::CITY_MAX }}" autocomplete="off">
</div>
<div class="col-md-4">
  <label>Legal Registration Type</label>
  <select class="form-control" name="legalregtype{{ $s }}" id="legalregtype{{ $s }}">
    <option value="">—</option>
    @foreach (\App\Support\EInvoiceCodes::LEGAL_REGISTRATION_TYPES as $legalCode => $legalName)
      <option value="{{ $legalCode }}">{{ $legalName }}</option>
    @endforeach
  </select>
</div>
<div class="col-md-4">
  <label>Registration Number</label>
  <input class="form-control" name="legalregid{{ $s }}" id="legalregid{{ $s }}" maxlength="{{ \App\Support\PartyEInvoice::LEGAL_ID_MAX }}" autocomplete="off" placeholder="Licence / Emirates ID / passport no.">
</div>
<div class="col-md-4 legalauthoritywrap{{ $s }}">
  <label>Issuing Authority</label>
  <input class="form-control" name="legalregauthority{{ $s }}" id="legalregauthority{{ $s }}" maxlength="128" autocomplete="off" placeholder="e.g. Dubai Economy and Tourism">
</div>
<div class="col-md-4 legalcountrywrap{{ $s }}">
  <label>Passport Issued By</label>
  <select class="form-control" name="legalregcountry{{ $s }}" id="legalregcountry{{ $s }}">
    <option value="">—</option>
    @foreach (\App\Support\Countries::LIST as $passportCode => $passportName)
      <option value="{{ $passportCode }}">{{ $passportName }}</option>
    @endforeach
  </select>
</div>
<div class="col-md-4">
  <label>Peppol ID</label>
  <input class="form-control" id="peppolid{{ $s }}" readonly tabindex="-1" placeholder="0235: + first 10 digits of the TRN">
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
      einvoice();
    }
    // E-invoicing W0: the Peppol ID (0235: + the TIN, the first 10 TRN digits) and the readiness badge,
    // the same rules as App\Support\PartyEInvoice::missing()
    function einvoice() {
      var trn = $.trim($('#trn' + s).val() || ''), type = $('#legalregtype' + s).val() || '';
      $('.legalauthoritywrap' + s).toggle(type === 'TL');
      $('.legalcountrywrap' + s).toggle(type === 'PAS');
      $('#peppolid' + s).val(/^\d{15}$/.test(trn) ? '0235:' + trn.substr(0, 10) : '');
      var badge = $('#einvoiceready' + s).removeClass('badge-success badge-warning');
      if (trn === '') { badge.text('').hide(); return; }
      var missing = [];
      if (!/^\d{15}$/.test(trn)) { missing.push('a 15-digit TRN'); }
      if ($.trim($('#address' + s).val() || '') === '') { missing.push('the address'); }
      if ($.trim($('#city' + s).val() || '') === '') { missing.push('the city'); }
      if ($('#country' + s).val() === 'AE' && !$('#emirate' + s).val()) { missing.push('the emirate'); }
      if (type === '' || $.trim($('#legalregid' + s).val() || '') === '') { missing.push('the legal registration'); }
      else if (type === 'PAS' && !$('#legalregcountry' + s).val()) { missing.push('the passport country'); }
      else if (type === 'TL' && $.trim($('#legalregauthority' + s).val() || '') === '') { missing.push('the issuing authority'); }
      badge.show().addClass(missing.length ? 'badge-warning' : 'badge-success')
        .text(missing.length ? 'E-invoice data missing' : 'E-invoice ready')
        .attr('title', missing.length ? 'Missing: ' + missing.join(', ') : 'Peppol ID 0235:' + trn.substr(0, 10));
    }
    $(document).on('change keyup', '#trn' + s + ', #address' + s + ', #city' + s + ', #emirate' + s + ', #legalregtype' + s + ', #legalregid' + s + ', #legalregauthority' + s + ', #legalregcountry' + s, einvoice);
    $(document).on('change', '#country' + s + ', #vatregistered' + s + ', .type' + s, sync);
    // the edit modal is filled by ajax: viewparties triggers "change" after setting the values
    sync();
  });
</script>
