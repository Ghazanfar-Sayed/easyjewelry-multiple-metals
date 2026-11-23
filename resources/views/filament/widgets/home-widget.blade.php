{{-- App\Filament\Widgets\Home\HomeWidget: one home widget, the same partial as the Classic home page --}}
<x-filament-widgets::widget>
    <x-filament::section :heading="$title" style="height:100%">
        @include('home.widgets.'.$key, ['d' => $d, 'ui' => $ui])
    </x-filament::section>
</x-filament-widgets::widget>
