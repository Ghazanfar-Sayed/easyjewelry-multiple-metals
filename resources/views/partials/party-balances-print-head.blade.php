{{--
  Party Balances on paper (both UIs): the company, the report and what it shows — hidden on screen, the first
  thing printed (Print button or Ctrl+P; styles in public/css/ej-party-balances.css, @media print).
  Expects $title (the report title, with the metal of a metal tab), $tab (the open tab's label, null without
  a tab bar), $asOf (the To date, d/M/Y), $showZero, $printedBy (user name or null).
--}}
<div class="ej-pb-print-head" aria-hidden="true">
  <div class="ej-pb-print-company">{{ cfg('company_name') }}</div>
  @if (filled(cfg('trn')))
    <div class="ej-pb-print-trn">TRN {{ cfg('trn') }}</div>
  @endif
  <div class="ej-pb-print-title">{{ $title }}</div>
  <div class="ej-pb-print-meta">
    @if (filled($tab ?? null))<span>Tab: {{ $tab }}</span> · @endif
    <span>As of {{ $asOf }}</span>
    · <span>{{ $showZero ? 'Zero balances shown' : 'Zero balances hidden' }}</span>
    · <span>Printed {{ date('d/M/Y h:i A') }}@if (filled($printedBy ?? null)) by {{ $printedBy }}@endif</span>
  </div>
  <div class="ej-pb-print-legend">A figure without a sign: the party owes you · with a minus (-): you owe the party · Last change: when the party's balance was last saved</div>
</div>
