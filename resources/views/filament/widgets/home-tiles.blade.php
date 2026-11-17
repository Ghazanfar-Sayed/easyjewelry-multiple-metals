{{-- App\Filament\Widgets\Home\QuickActionTiles --}}
<x-filament-widgets::widget>
    <x-filament::section heading="Quick actions">
        @include('home.tiles', ['tiles' => $tiles, 'ui' => 'filament'])
    </x-filament::section>
</x-filament-widgets::widget>
