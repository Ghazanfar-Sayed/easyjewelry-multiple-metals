{{-- PORT-ERA ADDITION: the contact number of the classic party modals with its dialling-code picker
     (App\Support\Countries::DIAL_CODES, App\Support\PhoneNumber): "🇦🇪 +971" by default on add, the
     digits after the code beside it. The controller saves "+971501234567" (App\Support\PartyContact).
     $s is the field-name suffix ("addparty" / "editparty"); $edit adds "No code" for a number saved
     before the codes (viewparties fills it from ajaxedit's contact_country / contact_local). This
     replaces the legacy intl-tel-input box: the list and the check are the server's own. --}}
@php($edit = $edit ?? false)
<label>Contact Number</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
<div class="input-group ej-phone">
  <div class="ej-phone-code">
    <select name="contact_country{{ $s }}" id="contact_country{{ $s }}" autocomplete="off">
      @if ($edit)
        <option value="" data-data='{"dial":"","flag":""}'>No code (as saved)</option>
      @endif
      @foreach (\App\Support\Countries::DIAL_CODES as $dialCountry => $dialCode)
        <option value="{{ $dialCountry }}" data-data='@json(['dial' => $dialCode, 'flag' => \App\Support\Countries::flag($dialCountry)])'
          @selected(! $edit && $dialCountry === \App\Support\PhoneNumber::DEFAULT_COUNTRY)>{{ \App\Support\Countries::flag($dialCountry) }} +{{ $dialCode }} {{ \App\Support\Countries::LIST[$dialCountry] }}</option>
      @endforeach
    </select>
  </div>
  <input type="tel" class="form-control" name="contact_number{{ $s }}" id="contact_number{{ $s }}" inputmode="tel" maxlength="20"
    placeholder="50 123 4567" pattern="[0-9 ()+.\-]{4,20}" title="The number after the dialling code (digits)" autocomplete="off" required>
  <div class="input-group-append">
    <span class="input-group-text"><i class="fas fa-phone" style="color:black"></i></span>
  </div>
</div>

@once
<style>
  .ej-phone { flex-wrap: nowrap; }
  .ej-phone .ej-phone-code { flex: 0 0 120px; }
  .ej-phone .ej-phone-code .selectize-input { border-top-right-radius: 0; border-bottom-right-radius: 0; white-space: nowrap; }
  .ej-phone .ej-phone-code .selectize-dropdown { min-width: 300px; }
  .ej-phone > .form-control { border-top-left-radius: 0; border-bottom-left-radius: 0; }
</style>
<script>
  // the dialling-code pickers of the party modals: the flag and code in the box, the country in the list
  window.ejDialCodePicker = function (select) {
    return $(select).selectize({
      allowEmptyOption: true,
      searchField: ['text'],
      render: {
        item: function (item, escape) {
          return item.dial ? '<div>' + escape(item.flag) + ' +' + escape(item.dial) + '</div>' : '<div>No code</div>';
        },
        option: function (item, escape) {
          return '<div>' + escape(item.text) + '</div>';
        }
      }
    })[0].selectize;
  };
</script>
@endonce
<script>
  $(function () { window.ejDialCodePicker('#contact_country{{ $s }}'); });
</script>
