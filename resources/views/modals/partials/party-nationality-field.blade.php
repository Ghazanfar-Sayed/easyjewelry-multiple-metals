{{-- PORT-ERA ADDITION: the nationality of the classic party modals, a searchable list of the countries
     (App\Support\Countries::nationalityOptions()), the United Arab Emirates on add. tbl_party.nationality
     keeps the country name, which the KYC print and the By Nationality reports show as stored. $s is the
     field-name suffix; on edit viewparties adds a value typed before the list as its own option. --}}
@php($edit = $edit ?? false)
<label>Nationality</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
<div class="input-group">
  <div style="flex:1 1 auto;min-width:0">
    <select name="nationality{{ $s }}" id="nationality{{ $s }}" autocomplete="off">
      <option value="">Select Nationality</option>
      @foreach (\App\Support\Countries::nationalityOptions() as $nationalityName)
        <option value="{{ $nationalityName }}" @selected(! $edit && $nationalityName === \App\Support\Countries::LIST[\App\Support\Countries::UAE])>{{ $nationalityName }}</option>
      @endforeach
    </select>
  </div>
  <div class="input-group-append">
    <span class="input-group-text"><i class="fas fa-flag" style="color:black"></i></span>
  </div>
</div>
<script>
  $(function () { $('#nationality{{ $s }}').selectize({ allowEmptyOption: true, searchField: ['text'] }); });
</script>
