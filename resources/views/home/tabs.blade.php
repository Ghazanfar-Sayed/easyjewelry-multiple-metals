{{--
  "Home | Insights" switch above both pages (QuickBooks Desktop's Home Page / Insights tabs), Classic and
  Filament alike. $active: home | insights; $homeUrl / $insightsUrl; Insights only when the role sees a widget.
--}}
@if ($insightsUrl)
  <nav class="ej-home ej-home-tabs" aria-label="Home page views">
    <a href="{{ $homeUrl }}" @class(['active' => $active === 'home']) @if ($active === 'home') aria-current="page" @endif>Home</a>
    <a href="{{ $insightsUrl }}" @class(['active' => $active === 'insights']) @if ($active === 'insights') aria-current="page" @endif>Insights</a>
  </nav>
@endif
