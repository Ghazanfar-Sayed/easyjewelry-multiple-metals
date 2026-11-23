{{-- One icon of a home page center (resources/views/home/centers.blade.php): a page link or, in Classic, a global modal. --}}
@if ($item['modal'])
  <a @class(['ej-hc-icon', 'ej-hc-icon-main' => $main]) href="#" role="button" data-toggle="modal" data-target="#{{ $item['modal'] }}" data-backdrop="static" data-keyboard="false">
@else
  <a @class(['ej-hc-icon', 'ej-hc-icon-main' => $main]) href="{{ $item['url'] }}">
@endif
  <span class="ej-hc-bubble" aria-hidden="true">
    @if ($ui === 'filament')
      <x-filament::icon :icon="$item['icon']" />
    @else
      <i class="{{ $item['icon'] }}"></i>
    @endif
  </span>
  <span class="ej-hc-label">{{ $item['label'] }}</span>
</a>
