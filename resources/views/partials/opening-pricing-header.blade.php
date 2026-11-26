{{--
  Added after the port — Fix / Unfix and Hedge of a Metal Opening (App\Support\OpeningPricing), the two
  header selects of Enter Bill (billtype / billhedgetype) placed the same way in the card header.
  Unfix (default) = the shareholder in "From" is owed the grams + the making; Fix = the metal is priced at
  the Rate (Ounce) and the shareholder is owed money, no grams; Hedge (Unfix only) = one Metal Fixing per
  metal fixes the shareholder's grams into money at the rate. $opening: the edited row, or null (new).
--}}
@php
  $openingtype = \App\Support\OpeningPricing::type($opening->openingtype ?? null);
  $openinghedgetype = \App\Support\OpeningPricing::hedge($openingtype, $opening->openinghedgetype ?? null);
@endphp
<div class="col-md-2">
  <select class="form-control" name="openingtype" id="openingtype" title="Unfix: the shareholder is owed the grams and the making. Fix: the metal is priced at the Rate (Ounce), the shareholder is owed money." required>
    <option value="" disabled>Select Type</option>
    @foreach (\App\Support\OpeningPricing::TYPES as $value => $label)
      <option value="{{ $value }}" @selected($openingtype === $value)>{{ $label }}</option>
    @endforeach
  </select>
</div>
<div class="col-md-2 ej-opening-hedge" @style(['display:none' => $openingtype === \App\Support\OpeningPricing::FIX])>
  <select class="form-control" name="openinghedgetype" id="openinghedgetype" title="Hedge: one Metal Fixing per metal fixes the shareholder's grams into money at the rate." required>
    <option value="" disabled>Select Type</option>
    @foreach (\App\Support\OpeningPricing::HEDGES as $value => $label)
      <option value="{{ $value }}" @selected($openinghedgetype === $value)>{{ $label }}</option>
    @endforeach
  </select>
</div>
