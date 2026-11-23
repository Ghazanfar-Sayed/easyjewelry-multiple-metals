{{-- Home dashboard, Gold rate & stock (App\Services\HomeDashboard::goldAndStock), Classic and Filament alike. --}}
<div class="ej-home">
  <div class="ej-home-split">
    <div>
      <div class="ej-home-label">Gold {{ $d['primaryKarat'] }}K today</div>
      <div class="ej-home-big">{{ \App\Services\HomeDashboard::rate($d['primaryRate']) }} <span class="ej-home-unit">{{ $d['base'] }}/g</span></div>
    </div>
    <div>
      <div class="ej-home-label">Spot</div>
      <div class="ej-home-mid">{{ \App\Services\HomeDashboard::rate($d['spot']) }} <span class="ej-home-unit">USD/oz</span></div>
    </div>
  </div>
  @if (count($d['rates']) > 1)
    <div class="ej-home-chips">
      @foreach ($d['rates'] as $karat => $rate)
        <span class="ej-home-chip">{{ is_numeric($karat) ? $karat.'K' : $karat }} · {{ \App\Services\HomeDashboard::rate($rate) }}</span>
      @endforeach
    </div>
  @endif
  <div class="ej-home-caption" style="margin-top:.35rem">Rates are set in the top bar.</div>

  <div class="ej-home-sep"></div>

  <div class="ej-home-label">Stock value at today's rates</div>
  <div class="ej-home-big">{{ \App\Services\HomeDashboard::amount($d['total']['value']) }} <span class="ej-home-unit">{{ $d['base'] }}</span></div>
  <div class="ej-home-caption">{{ \App\Services\HomeDashboard::weight($d['total']['gweight']) }} g gross · {{ \App\Services\HomeDashboard::weight($d['total']['pweight']) }} g pure</div>

  <div class="ej-home-scroll" style="margin-top:.5rem">
    <table class="ej-home-table">
      <thead><tr><th></th><th class="ej-home-num">Pcs</th><th class="ej-home-num">Gross g</th><th class="ej-home-num">Pure g</th><th class="ej-home-num">Value {{ $d['base'] }}</th></tr></thead>
      <tbody>
        @foreach (['barcode' => 'Barcode', 'nonbarcode' => 'Non-barcode', 'total' => 'Total'] as $kind => $label)
          <tr @class(['ej-home-total' => $kind === 'total'])>
            <td>{{ $label }}</td>
            <td class="ej-home-num">{{ number_format($d[$kind]['quantity']) }}</td>
            <td class="ej-home-num">{{ \App\Services\HomeDashboard::weight($d[$kind]['gweight']) }}</td>
            <td class="ej-home-num">{{ \App\Services\HomeDashboard::weight($d[$kind]['pweight']) }}</td>
            <td class="ej-home-num">{{ \App\Services\HomeDashboard::amount($d[$kind]['value']) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <div class="ej-home-caption" style="margin-top:.35rem">
    Value = gross weight × today's rate of its karat.
    @if ($d['unpriced'] > 0) {{ \App\Services\HomeDashboard::weight($d['unpriced']) }} g at karats without a rate are not valued. @endif
  </div>

  @if ($d['links'])
    <div class="ej-home-chips">
      <span class="ej-home-caption">Stock pages:</span>
      @foreach ($d['links'] as $link)
        <a class="ej-home-chip" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
      @endforeach
    </div>
  @endif
</div>
