{{-- Filament replacement for generalset.php: the form (tabs + its Save footer) is defined in App\Filament\Pages\GeneralSettings::form(). --}}
<x-filament-panels::page>
    <style>
        /* the tab list on the left; on phones it becomes one row above the tab that scrolls sideways */
        .gs-tabs.fi-vertical .fi-tabs { min-width: 13rem; }
        .gs-tabs .fi-tabs-item { white-space: nowrap; }
        @media (max-width: 767.98px) {
            .gs-tabs.fi-sc-tabs.fi-vertical { flex-direction: column; }
            .gs-tabs .fi-tabs.fi-vertical { flex-direction: row; overflow-x: auto; overflow-y: hidden; min-width: 0; max-width: 100%; }
            .gs-tabs .fi-tabs.fi-vertical .fi-tabs-item { flex: 0 0 auto; }
            .gs-tabs.fi-sc-tabs.fi-vertical .fi-sc-tabs-tab.fi-active { margin-inline-start: 0; margin-top: 1rem; min-width: 0; }
        }
        @media (min-width: 768px) {
            .gs-tabs.fi-sc-tabs.fi-vertical .fi-sc-tabs-tab.fi-active { min-width: 0; }
        }
    </style>

    {{ $this->form }}
</x-filament-panels::page>
