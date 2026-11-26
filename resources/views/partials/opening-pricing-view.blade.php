{{--
  Added after the port — the Fix / Unfix, Hedge and rate of a saved Metal Opening, read-only (viewopening):
  App\Support\OpeningPricing. $opening: the tbl_opening row.
--}}
@php
  $isfix = \App\Support\OpeningPricing::isFix($opening);
  $ishedged = \App\Support\OpeningPricing::isHedged($opening);
  $ra = (int) cfg('exchange_rate_accuracy', 4);
  $aa = (int) cfg('amount_accuracy');
  $wa = (int) cfg('weight_accuracy');
  $cur = fetchcurrencyabb(1);
  $hedgefixings = $ishedged ? \Illuminate\Support\Facades\DB::table('tbl_fix_metal')->where('opening_id', (int) $opening->id)->orderBy('id')->get(['id', 'metal_type_id', 'pweight', 'amount']) : collect();
@endphp
<div class="row mt-3">
  <div class="col-md-2">
    <label>Type</label>
    <input type="text" class="form-control" value="{{ \App\Support\OpeningPricing::TYPES[\App\Support\OpeningPricing::type($opening->openingtype ?? null)] }}" readonly>
  </div>
  <div class="col-md-2">
    <label>Hedge</label>
    <input type="text" class="form-control" value="{{ \App\Support\OpeningPricing::HEDGES[\App\Support\OpeningPricing::hedge($opening->openingtype ?? null, $opening->openinghedgetype ?? null)] }}" readonly>
  </div>
  @if ($isfix || $ishedged)
  <div class="col-md-2">
    <label>Rate (Ounce)</label>
    <div class="input-group"><input type="text" class="form-control" value="{{ number_format((float) $opening->metalozrate, $ra) }}" readonly><div class="input-group-append"><span class="input-group-text"><b>$</b></span></div></div>
  </div>
  <div class="col-md-2">
    <label>Rate (g)</label>
    <div class="input-group"><input type="text" class="form-control" value="{{ number_format((float) $opening->metalgrate, $ra) }}" readonly><div class="input-group-append"><span class="input-group-text"><b>AED</b></span></div></div>
  </div>
  <div class="col-md-4">
    <label>{{ $isfix ? 'Metal Value (owed in money)' : 'Metal Value (fixed by the hedge)' }}</label>
    <div class="input-group"><input type="text" class="form-control" value="{{ number_format((float) $opening->totalmetalvalue, $aa) }}" readonly><div class="input-group-append"><span class="input-group-text"><b>{{ $cur }}</b></span></div></div>
  </div>
  @endif
</div>
<p class="text-muted mt-2 mb-0"><i class="fas fa-user-tie"></i>
  @if ($isfix)
    The shareholder is owed {{ $cur }} {{ number_format((float) $opening->totalmaking + (float) $opening->totalmetalvalue, $aa) }} (metal value + making), no grams.
  @elseif ($ishedged)
    The shareholder is owed the making and the grams, fixed into money by
    @foreach ($hedgefixings as $f)
      <a href="{{ url('/editfixing?id='.$f->id) }}">Fixing #{{ $f->id }}</a> ({{ \App\Support\Metal::label($f->metal_type_id) }} {{ number_format((float) $f->pweight, $wa) }} g = {{ $cur }} {{ number_format((float) $f->amount, $aa) }}){{ $loop->last ? '.' : ',' }}
    @endforeach
  @else
    The shareholder is owed the grams ({{ number_format((float) $opening->totalpweight, $wa) }} g pure) and {{ $cur }} {{ number_format((float) $opening->totalmaking, $aa) }} making.
  @endif
</p>
