{{--
  Home dashboard, Gold rate & stock (App\Services\HomeDashboard::goldAndStock), Classic and Filament alike.
  A branch trading Gold only: the card as before the metal types. More than one metal ("Metal rates &
  stock"): a rate line and a stock row per metal, each valued at its own rate (Metal::value()), the
  values added up in money — grams of different metals are never added.
--}}
@php
  $hd = \App\Services\HomeDashboard::class;
@endphp
<div class="ej-home">
  @if ($d['goldOnly'])
    <div class="ej-home-split">
      <div>
        <div class="ej-home-label">Gold {{ $d['primaryKarat'] }}K today</div>
        <div class="ej-home-big">{{ $hd::rate($d['primaryRate']) }} <span class="ej-home-unit">{{ $d['base'] }}/g</span></div>
      </div>
      <div>
        <div class="ej-home-label">Spot</div>
        <div class="ej-home-mid">{{ $hd::rate($d['spot']) }} <span class="ej-home-unit">USD/oz</span></div>
      </div>
    </div>
    @if (count($d['rates']) > 1)
      <div class="ej-home-chips">
        @foreach ($d['rates'] as $karat => $rate)
          <span class="ej-home-chip">{{ is_numeric($karat) ? $karat.'K' : $karat }} · {{ $hd::rate($rate) }}</span>
        @endforeach
      </div>
    @endif
    <div class="ej-home-caption" style="margin-top:.35rem">Rates are set in the top bar.</div>

    <div class="ej-home-sep"></div>

    <div class="ej-home-label">Stock value at today's rates</div>
    <div class="ej-home-big">{{ $hd::amount($d['total']['value']) }} <span class="ej-home-unit">{{ $d['base'] }}</span></div>
    <div class="ej-home-caption">{{ $hd::weight($d['total']['gweight']) }} g gross · {{ $hd::weight($d['total']['pweight']) }} g pure</div>

    <div class="ej-home-scroll" style="margin-top:.5rem">
      <table class="ej-home-table">
        <thead><tr><th></th><th class="ej-home-num">Pcs</th><th class="ej-home-num">Gross g</th><th class="ej-home-num">Pure g</th><th class="ej-home-num">Value {{ $d['base'] }}</th></tr></thead>
        <tbody>
          @foreach (['barcode' => 'Barcode', 'nonbarcode' => 'Non-barcode', 'total' => 'Total'] as $kind => $label)
            <tr @class(['ej-home-total' => $kind === 'total'])>
              <td>{{ $label }}</td>
              <td class="ej-home-num">{{ number_format($d[$kind]['quantity']) }}</td>
              <td class="ej-home-num">{{ $hd::weight($d[$kind]['gweight']) }}</td>
              <td class="ej-home-num">{{ $hd::weight($d[$kind]['pweight']) }}</td>
              <td class="ej-home-num">{{ $hd::amount($d[$kind]['value']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="ej-home-caption" style="margin-top:.35rem">
      Value = gross weight × today's rate of its karat.
      @if ($d['unpriced'] > 0) {{ $hd::weight($d['unpriced']) }} g at karats without a rate are not valued. @endif
    </div>
  @else
    @php
      $goldMetal = collect($d['metals'])->firstWhere('gold', true);
      $others = collect($d['metals'])->where('gold', false);
      // other metals holding stock without a rate: not valued (never counted as unpriced gold)
      $noRate = $others->filter(fn ($m) => $m['rate'] <= 0 && ($m['total']['gweight'] != 0 || $m['total']['pweight'] != 0));
    @endphp

    @if ($goldMetal)
      <div class="ej-home-split">
        <div>
          <div class="ej-home-label">{{ $goldMetal['name'] }} {{ $d['primaryKarat'] }}K today</div>
          <div class="ej-home-big">{{ $hd::rate($d['primaryRate']) }} <span class="ej-home-unit">{{ $d['base'] }}/g</span></div>
        </div>
        <div>
          <div class="ej-home-label">Spot</div>
          <div class="ej-home-mid">{{ $hd::rate($d['spot']) }} <span class="ej-home-unit">USD/oz</span></div>
        </div>
      </div>
      @if (count($d['rates']) > 1)
        <div class="ej-home-chips">
          @foreach ($d['rates'] as $karat => $rate)
            <span class="ej-home-chip">{{ is_numeric($karat) ? $karat.'K' : $karat }} · {{ $hd::rate($rate) }}</span>
          @endforeach
        </div>
      @endif
    @endif
    <div class="ej-home-chips" data-metal-rates>
      @foreach ($others as $m)
        <span class="ej-home-chip">
          {{ $m['name'] }} ·
          @if ($m['rate'] > 0)
            {{ $hd::rate($m['rate']) }} {{ $d['base'] }} / g pure
          @else
            no rate set
          @endif
        </span>
      @endforeach
    </div>
    <div class="ej-home-caption" style="margin-top:.35rem">
      @if ($goldMetal) Gold rates are set in the top bar, other metals' on Metal Types. @else Rates are set on Metal Types. @endif
    </div>

    <div class="ej-home-sep"></div>

    <div class="ej-home-label">Stock value at today's rates</div>
    <div class="ej-home-big">{{ $hd::amount($d['value']) }} <span class="ej-home-unit">{{ $d['base'] }}</span></div>

    <div class="ej-home-scroll" style="margin-top:.5rem">
      <table class="ej-home-table">
        <thead><tr><th></th><th class="ej-home-num">Pcs</th><th class="ej-home-num">Gross g</th><th class="ej-home-num">Pure g</th><th class="ej-home-num">Value {{ $d['base'] }}</th></tr></thead>
        <tbody>
          @foreach ($d['metals'] as $m)
            <tr data-metal="{{ $m['id'] }}">
              <td>{{ $m['name'] }}</td>
              <td class="ej-home-num">{{ number_format($m['total']['quantity']) }}</td>
              <td class="ej-home-num">{{ $hd::weight($m['total']['gweight']) }}</td>
              <td class="ej-home-num">{{ $hd::weight($m['total']['pweight']) }}</td>
              <td class="ej-home-num">{{ $m['gold'] || $m['rate'] > 0 ? $hd::amount($m['total']['value']) : '—' }}</td>
            </tr>
          @endforeach
          {{-- money only: grams of different metals are never added --}}
          <tr class="ej-home-total">
            <td>Total</td>
            <td class="ej-home-num"></td>
            <td class="ej-home-num"></td>
            <td class="ej-home-num"></td>
            <td class="ej-home-num">{{ $hd::amount($d['value']) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="ej-home-caption" style="margin-top:.35rem">
      @if ($goldMetal) Value: Gold = gross weight × today's rate of its karat; @else Value: @endif
      other metals = pure weight × their rate per pure gram.
      @if ($d['unpriced'] > 0) {{ $hd::weight($d['unpriced']) }} g of Gold at karats without a rate are not valued. @endif
      @foreach ($noRate as $m) {{ $m['name'] }} has no rate set and is not valued. @endforeach
    </div>
  @endif

  @if ($d['links'])
    <div class="ej-home-chips">
      <span class="ej-home-caption">Stock pages:</span>
      @foreach ($d['links'] as $link)
        <a class="ej-home-chip" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
      @endforeach
    </div>
  @endif
</div>
