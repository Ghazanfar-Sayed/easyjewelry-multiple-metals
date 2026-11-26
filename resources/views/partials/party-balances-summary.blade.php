{{--
  Party Balances: the summary strip of the open tab, shared by the Classic page and the Filament page
  (App\Support\PartyBalanceDisplay::summary(); styles in public/css/ej-party-balances.css).
  Hero = the report's own GRAND TOTAL in money with its direction; then the money to receive and to pay
  with their parties; then each metal on its own (never grams of different metals added).
  Expects $summary, $baseCurrency, $amountAccuracy, $weightAccuracy, $showZero.
--}}
@use('App\Support\PartyBalanceDisplay', 'PB')
@php
  $s = $summary;
  $plural = fn (int $n): string => $n.' '.($n === 1 ? 'party' : 'parties');
  $netText = number_format(abs($s['net']), $amountAccuracy);
@endphp
<section class="ej-pb ej-pb-summary" aria-label="Summary of the party balances">
  <div class="ej-pb-hero">
    <p class="ej-pb-eyebrow">Net balance · {{ $plural($s['parties']) }} listed</p>
    <p class="ej-pb-hero-line">
      <span class="ej-pb-hero-fig ej-pb-amt--{{ $s['net_direction'] }}" aria-hidden="true"><span class="ej-pb-num">{{ $netText }}</span><span class="ej-pb-unit">{{ $baseCurrency }}</span></span>
      {!! PB::chip($s['net_direction']) !!}
      <span class="ej-pb-sr">Net balance: {{ PB::label($s['net_direction']) }} {{ $netText }} {{ $baseCurrency }}</span>
    </p>
  </div>

  <div class="ej-pb-tiles">
    @foreach ([
        PB::RECEIVE => ['To receive', $s['receive'], $s['receive_count'], $plural($s['receive_count']).($s['receive_count'] === 1 ? ' owes you' : ' owe you')],
        PB::PAY => ['To pay', $s['pay'], $s['pay_count'], 'you owe '.$plural($s['pay_count'])],
      ] as $dir => [$title, $value, $count, $who])
      @php($full = number_format($value, $amountAccuracy).' '.$baseCurrency)
      <div class="ej-pb-tile ej-pb-tile--{{ $dir }}">
        <p class="ej-pb-eyebrow"><span class="ej-pb-chip-ico" aria-hidden="true">{{ PB::icon($dir) }}</span> {{ $title }}</p>
        <p class="ej-pb-tile-fig" title="{{ $full }}" aria-label="{{ $title }}: {{ $full }}, {{ $who }}"><span class="ej-pb-num">{{ PB::compact($value, $amountAccuracy) }}</span><span class="ej-pb-unit">{{ $baseCurrency }}</span></p>
        <p class="ej-pb-tile-meta" aria-hidden="true">{{ $who }}</p>
      </div>
    @endforeach
    <div class="ej-pb-tile ej-pb-tile--settled">
      <p class="ej-pb-eyebrow">Settled <span class="ej-pb-chip-ico" aria-hidden="true">{{ PB::icon(PB::SETTLED) }}</span></p>
      <p class="ej-pb-tile-fig"><span class="ej-pb-num">{{ $s['settled_count'] }}</span><span class="ej-pb-unit">{{ $s['settled_count'] === 1 ? 'party' : 'parties' }}</span></p>
      <p class="ej-pb-tile-meta">{{ $s['settled_count'] > 0 ? 'nothing owed either way' : 'shown with Show Zero' }}</p>
    </div>
  </div>

  @if ($s['parties'] === 0)
    {{-- nothing listed: every party settled (Show Zero off) or no party at all --}}
    <p class="ej-pb-empty" role="status">
      @if (! ($showZero ?? false))
        <strong>All settled ✓</strong> — no party owes you and you owe no party. Turn on Show Zero to list every party.
      @else
        <strong>No parties yet.</strong> Customers and suppliers you add will be listed here with their balances.
      @endif
    </p>
  @endif

  @if (count($s['metals']) > 0)
    <div class="ej-pb-metals" role="list" aria-label="Grams per metal">
      @foreach ($s['metals'] as $metal => $m)
        @php($net = number_format(abs($m['net']), $weightAccuracy))
        <div class="ej-pb-metal" role="listitem">
          <p class="ej-pb-eyebrow">{{ $metal }}</p>
          <p class="ej-pb-metal-line">
            <span class="ej-pb-metal-fig ej-pb-amt--{{ $m['direction'] }}" aria-hidden="true"><span class="ej-pb-num">{{ $net }}</span><span class="ej-pb-unit">g</span></span>
            {!! PB::chip($m['direction']) !!}
            <span class="ej-pb-sr">{{ $metal }}, net: {{ PB::label($m['direction']) }} {{ $net }} g; to receive {{ number_format($m['receive'], $weightAccuracy) }} g, to pay {{ number_format($m['pay'], $weightAccuracy) }} g</span>
          </p>
          <p class="ej-pb-tile-meta" aria-hidden="true">↓ {{ number_format($m['receive'], $weightAccuracy) }} g · ↑ {{ number_format($m['pay'], $weightAccuracy) }} g</p>
        </div>
      @endforeach
    </div>
  @endif
</section>
