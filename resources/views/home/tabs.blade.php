{{--
  "Home | Insights | Post Dated Transactions" switch above the home pages (QuickBooks Desktop's Home Page /
  Insights tabs), Classic and Filament alike. $active: home | insights | postdated; $homeUrl / $insightsUrl /
  $postDatedUrl; a tab the role may not open has no URL and is not shown.
--}}
@if ($insightsUrl || $postDatedUrl)
  <nav class="ej-home ej-home-tabs" aria-label="Home page views">
    @foreach (['home' => ['Home', $homeUrl], 'insights' => ['Insights', $insightsUrl], 'postdated' => ['Post Dated Transactions', $postDatedUrl]] as $tab => [$label, $url])
      @if ($url)
        <a href="{{ $url }}" @class(['active' => $active === $tab]) @if ($active === $tab) aria-current="page" @endif>{{ $label }}</a>
      @endif
    @endforeach
  </nav>
@endif
