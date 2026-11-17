{{-- The home page's quick-action tiles (App\Support\QuickActions::tiles), Classic and Filament alike. --}}
@if ($tiles)
  <div class="ej-home ej-home-tiles" role="navigation" aria-label="Quick actions">
    @foreach ($tiles as $tile)
      @if ($tile['modal'])
        <a class="ej-home-tile" href="#" role="button" data-toggle="modal" data-target="#{{ $tile['modal'] }}" data-backdrop="static" data-keyboard="false">
      @else
        <a class="ej-home-tile" href="{{ $tile['url'] }}">
      @endif
        @if ($ui === 'filament')
          <x-filament::icon :icon="$tile['icon']" />
        @else
          <i class="{{ $tile['icon'] }}" aria-hidden="true"></i>
        @endif
        <span>{{ $tile['tile'] }}</span>
      </a>
    @endforeach
  </div>
@endif
