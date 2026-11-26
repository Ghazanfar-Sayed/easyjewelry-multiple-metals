{{--
  The metal tabs of a Classic report (App\Support\MetalTabs): Gold | Silver | Platinum … — or "All
  metals" first on a money report — as AdminLTE nav-tabs. Each tab is a link to the same page with
  the current query string and ?metal=<key>, so the dates and filters stay. Nothing when only one
  metal applies; never on paper.

  @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
--}}
@if ($metalTabs->show())
  <style>@media print { .metal-tabs { display: none !important; } }</style>
  <ul class="nav nav-tabs metal-tabs mb-3">
    @foreach ($metalTabs->tabs as $key => [$label])
      <li class="nav-item">
        <a class="nav-link @if ($metalTabs->current === $key) active @endif"
           href="{{ url()->current().'?'.http_build_query(array_merge(request()->query(), ['metal' => $key])) }}">{{ $label }}</a>
      </li>
    @endforeach
  </ul>
@endif
