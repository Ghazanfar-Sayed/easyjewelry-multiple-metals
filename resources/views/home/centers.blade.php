{{--
  The home page of both UIs, QuickBooks Desktop style: one card per center (App\Support\QuickActions::centers),
  its workflow icons joined by arrows, its lists and reports in a row below. Every icon opens the same
  page or modal as the "+ New" menu. $ui: classic | filament.
--}}
@if ($centers)
  <div class="ej-home ej-hcs">
    @foreach ($centers as $key => $center)
      <section class="ej-hc ej-hc-{{ $key }}" aria-label="{{ $center['title'] }}">
        <header class="ej-hc-head">
          @if ($center['url'])
            <a href="{{ $center['url'] }}">{{ $center['title'] }} <span aria-hidden="true">›</span></a>
          @else
            {{ $center['title'] }}
          @endif
        </header>
        <div class="ej-hc-body">
          @if ($center['flow'])
            <div @class(['ej-hc-flow', 'ej-hc-flow-arrows' => $center['arrows']])>
              @foreach ($center['flow'] as $i => $item)
                @if ($i > 0 && $center['arrows'])
                  <span class="ej-hc-arrow" aria-hidden="true"></span>
                @endif
                @include('home.center-icon', ['item' => $item, 'ui' => $ui, 'main' => true])
              @endforeach
            </div>
          @endif
          @if ($center['extras'])
            <div class="ej-hc-extras">
              @foreach ($center['extras'] as $item)
                @include('home.center-icon', ['item' => $item, 'ui' => $ui, 'main' => false])
              @endforeach
            </div>
          @endif
        </div>
      </section>
    @endforeach
  </div>
@else
  <div class="ej-home ej-home-empty">Welcome. Use the menu to open the pages your role may use.</div>
@endif
