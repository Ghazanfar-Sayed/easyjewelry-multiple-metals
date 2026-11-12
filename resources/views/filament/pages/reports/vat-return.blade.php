{{--
    FTA plan F12: the VAT 201 return (App\Filament\Pages\Reports\VatReturn) — filters, warnings, the box
    table and the drill-down are the page's content schema. The shared partials.vat-return-table is
    styled inline; only its hand-entered inputs get a class, styled here (no Tailwind in custom views).
--}}
<x-filament-panels::page>
    <style>
        .ej-vr-input {
            padding: .25rem .5rem;
            border: 1px solid rgba(128, 128, 128, .4);
            border-radius: .375rem;
            background: transparent;
            color: inherit;
            font-size: .875rem;
        }
        .ej-vr-input:focus { outline: 2px solid var(--primary-500); outline-offset: 0; border-color: transparent; }
        .dark .ej-vr-input { color-scheme: dark; }
    </style>

    {{ $this->content }}
</x-filament-panels::page>
