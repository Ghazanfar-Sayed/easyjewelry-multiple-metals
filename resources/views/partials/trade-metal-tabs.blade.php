{{--
  The metal tabs of a Classic Sales / Purchase Report page (App\Services\TradeReportMetal::classic()):
  "All metals" (money only) | Gold | Silver …, and on a metal tab the note that only that metal's
  document lines are counted. Nothing when the branch trades a single metal.

  @include('partials.trade-metal-tabs')   with $metalTabs and $metal from the controller
--}}
@include('partials.metal-tabs', ['metalTabs' => $metalTabs])
@if ($metal !== null)
  <p class="text-muted small metal-tabs">{{ \App\Services\TradeReportMetal::NOTE }}</p>
@endif
