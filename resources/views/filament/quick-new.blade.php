{{--
  The panel topbar's "+ New" menu (QuickBooks style), the same list as the Classic navbar's
  (App\Support\QuickActions; resources/views/partials/quick-new.blade.php). Esc and a click away
  close it; on a phone it is a full-width sheet (css/ej-home.css).
--}}
@php
    $quickMenu = \App\Support\QuickActions::menu(\App\Support\QuickActions::FILAMENT);
@endphp
@if ($quickMenu)
    <x-filament::dropdown placement="bottom-end" class="ej-quicknew-fi" max-height="80vh">
        <x-slot name="trigger">
            <x-filament::button size="sm" icon="heroicon-m-plus" label="Create something new">New</x-filament::button>
        </x-slot>

        <div class="ej-home ej-quicknew-grid">
            @foreach ($quickMenu as $group => $items)
                <div role="group" aria-label="{{ $group }}">
                    <div class="ej-quicknew-head">{{ $group }}</div>
                    <x-filament::dropdown.list>
                        @foreach ($items as $item)
                            <x-filament::dropdown.list.item tag="a" :href="$item['url']" :icon="$item['icon']">
                                {{ $item['label'] }}
                            </x-filament::dropdown.list.item>
                        @endforeach
                    </x-filament::dropdown.list>
                </div>
            @endforeach
        </div>
    </x-filament::dropdown>
@endif
