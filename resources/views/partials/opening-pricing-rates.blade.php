{{--
  Added after the port — the rates of a Fix or hedged Metal Opening (App\Support\OpeningPricing), Enter
  Bill's Rate (Ounce) (with its Karat Rates / Manual Rate switch, partials/karat-link), Rate (g) and the
  hidden $/AED rate, shown only while the opening is priced (Fix, or Unfix With Hedge). The Metal Value
  and "owed" figures are a preview worked out like Enter Bill prices a line (a Gold line at its karat's
  navbar rate while connected, else pure weight / grams_per_ounce_rate x Rate (Ounce); another metal at its
  own rate per pure gram, divided by the shareholder's currency rate); the server prices the lines again
  on save (OpeningPricing::sync()). $opening: the edited row, or null (new); $branch.
--}}
@php
  $pricedrow = $opening !== null && \App\Support\OpeningPricing::priced($opening->openingtype ?? null, $opening->openinghedgetype ?? null);
  $ozrate = $pricedrow ? (float) $opening->metalozrate : ($opening === null ? (float) fetchgoldrate() : 0.0);
  $exrate = $pricedrow && (float) $opening->metalexchangerate > 0 ? (float) $opening->metalexchangerate : (float) cfg('usd_aed_rate');
  $grate = $pricedrow ? (float) $opening->metalgrate : \App\Filament\Support\BillMath::gramRateFromOzRate($ozrate, $exrate);
  $pricingitems = \App\Support\Metal::whereTraded(\Illuminate\Support\Facades\DB::table('tbl_item'), $branch)->get(['id', 'metal_type_id', 'karat'])
      ->mapWithKeys(fn ($i) => [(int) $i->id => [\App\Support\Metal::normalise($i->metal_type_id), trim((string) $i->karat)]])->all();
  $pricingparties = collect(\App\Models\Party::shareholderOptions($branch))->keys()
      ->mapWithKeys(fn ($p) => [(int) $p => \App\Support\OpeningPricing::partyRate((int) $p)])->all();
  $rateaccuracy = (int) cfg('exchange_rate_accuracy', 4);
@endphp
<div class="row ej-opening-rates mt-3" @style(['display:none' => ! $pricedrow])>
  <div class="col-md-4">
    <label>Rate (Ounce)</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
    <div class="input-group">
      <input type="text" class="form-control" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)" autocomplete="off" value="{{ $ozrate > 0 ? number_format($ozrate, $rateaccuracy, '.', '') : '' }}">
      <div class="input-group-append">
        <span class="input-group-text"><b>$</b></span>
        {{-- connect / disconnect the navbar karat rates for this opening (layouts/app: .ej-karat-link) --}}
        @include('partials.karat-link')
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <label>Rate (g)</label>
    <div class="input-group">
      <input type="text" class="form-control" name="metalgrate" id="metalgrate" placeholder="Rate (g)" autocomplete="off" value="{{ $grate > 0 ? number_format($grate, $rateaccuracy, '.', '') : '' }}">
      <div class="input-group-append"><span class="input-group-text"><b>AED</b></span></div>
    </div>
    <input type="hidden" name="metalexchangerate" id="metalexchangerate" value="{{ number_format($exrate, $rateaccuracy, '.', '') }}">
  </div>
  <div class="col-md-4">
    <label><span class="ej-opening-value-label">Metal Value</span></label>
    <div class="input-group">
      <input type="text" class="form-control" id="openingmetalvalue" readonly>
      <div class="input-group-append"><span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span></div>
    </div>
  </div>
</div>
<p class="text-muted mt-2 mb-0"><i class="fas fa-user-tie"></i> <span id="openingowed"></span></p>

@push('scripts')
<script>
$(function () {
  var FIX = {{ \App\Support\OpeningPricing::FIX }}, HEDGE = {{ \App\Support\OpeningPricing::HEDGE }}, NO_HEDGE = {{ \App\Support\OpeningPricing::NO_HEDGE }};
  var gramsPerOunceRate = {{ (float) cfg('grams_per_ounce_rate') }};
  var gramsPerOunce = {{ (float) cfg('grams_per_ounce', 31.1035) }};
  var defaultRate = {{ (float) fetchgoldrate() }};
  var items = @json((object) $pricingitems);
  var partyRates = @json((object) $pricingparties);
  var amountAccuracy = {{ (int) cfg('amount_accuracy') }};
  var weightAccuracy = {{ (int) cfg('weight_accuracy') }};
  var currency = @json((string) fetchcurrencyabb(1));
  var num = function (v) { return window.ejNum ? window.ejNum(v) : (parseFloat(String(v || '').replace(/,/g, '')) || 0); };
  var fmt = function (v, d) { return Number(v).toLocaleString('en-US', {minimumFractionDigits: d, maximumFractionDigits: d}); };

  function type() { return Number($('#openingtype').val()) === FIX ? FIX : 1; }
  function hedged() { return type() !== FIX && Number($('#openinghedgetype').val()) === HEDGE; }
  function priced() { return type() === FIX || hedged(); }

  function apply() {
    if (type() === FIX) {
      $('#openinghedgetype').val(NO_HEDGE);
    }
    $('.ej-opening-hedge').toggle(type() !== FIX);
    $('.ej-opening-rates').toggle(priced());
    $('#metalozrate').prop('required', priced());
    if (priced() && ! (num($('#metalozrate').val()) > 0) && defaultRate > 0) {
      $('#metalozrate').val(defaultRate.toFixed({{ $rateaccuracy }})).trigger('change');
    }
    $('.ej-opening-value-label').text(type() === FIX ? 'Metal Value (owed in money)' : 'Metal Value (fixed by the hedge)');
    recompute();
  }

  // Enter Bill's line price (KaratPricing / BillMath), in the shareholder's currency
  function lineValue($row) {
    var item = items[$row.find('select.pid').val()] || null;
    var oz = num($('#metalozrate').val());
    if (! item || ! (oz > 0)) {
      return 0;
    }
    var pweight = num($row.find('.ppweight').val());
    var value;
    if (Number(item[0]) !== Number(window.ejGoldMetal || 1)) {
      value = pweight * Number((window.ejMetalTypeRates || {})[String(item[0])] || 0);
    } else {
      var karat = window.ejKaratRatesLinked && window.ejKaratRate ? window.ejKaratRate(item[1]) : 0;
      value = karat > 0 ? num($row.find('.pgweight').val()) * karat : (pweight / gramsPerOunceRate) * oz;
    }
    var rate = Number(partyRates[$('#from_party').val()] || 1);
    return rate > 0 ? value / rate : value;
  }

  function recompute() {
    var making = 0, value = 0, grams = {};
    $('#table tbody').each(function () {
      making += num($(this).find('.ptotalmaking').val());
      if (priced()) {
        value += lineValue($(this));
      }
      var item = items[$(this).find('select.pid').val()] || [1];
      grams[item[0]] = (grams[item[0]] || 0) + num($(this).find('.ppweight').val());
    });
    $('#openingmetalvalue').val(fmt(value, amountAccuracy));
    var text;
    if (type() === FIX) {
      text = 'The shareholder is owed ' + currency + ' ' + fmt(making + value, amountAccuracy) + ' (metal value + making), no grams.';
    } else if (hedged()) {
      text = 'The shareholder is owed ' + currency + ' ' + fmt(making + value, amountAccuracy) + ': the making, and the grams fixed into money by one fixing per metal.';
    } else {
      var g = Object.keys(grams).map(function (m) { return fmt(grams[m], weightAccuracy) + ' g'; }).join(' · ');
      text = 'The shareholder is owed the grams (' + (g || '0 g') + ' pure) and ' + currency + ' ' + fmt(making, amountAccuracy) + ' making.';
    }
    $('#openingowed').text(text);
  }

  $(document).on('change', '#openingtype, #openinghedgetype', apply);
  $(document).on('change keyup', '#metalozrate', function () {
    var ex = num($('#metalexchangerate').val());
    $('#metalgrate').val(ex > 0 ? ((num($(this).val()) / gramsPerOunce) * ex).toFixed({{ $rateaccuracy }}) : '');
    recompute();
  });
  $(document).on('change keyup', '#metalgrate', function () {
    var ex = num($('#metalexchangerate').val());
    $('#metalozrate').val(ex > 0 ? ((num($(this).val()) * gramsPerOunce) / ex).toFixed({{ $rateaccuracy }}) : '');
    recompute();
  });
  $(document).on('change keyup', '.pgweight, .ppurity, .ptotalmaking, .punitmaking, select.pid, #from_party', function () { setTimeout(recompute, 0); });
  $(document).on('click', '.ej-karat-link', function () { setTimeout(recompute, 0); });
  setInterval(recompute, 1000);   // the rows are filled by AJAX and AutoNumeric (as totalcalc() does)

  apply();
});
</script>
@endpush
