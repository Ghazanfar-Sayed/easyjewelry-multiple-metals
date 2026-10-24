{{--
  "Barcode History" (App\Filament\Pages\Barcodes\BarcodeHistory): the search box, where the
  piece is now, then every transaction from App\Services\BarcodeHistoryService.
--}}
<x-filament-panels::page>
    <style>
        .ej-bh-search { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        .ej-bh-search > div:first-child { flex: 1 1 16rem; max-width: 26rem; }
        .ej-bh-facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr)); gap: 1rem 1.5rem; font-size: .875rem; }
        .ej-bh-facts dt { font-weight: 600; opacity: .7; }
    </style>

    <form wire:submit="find" class="ej-bh-search" autocomplete="off">
        <div>
            <x-filament::input.wrapper>
                <x-filament::input type="text" wire:model="search" placeholder="Scan or type a barcode" autofocus />
            </x-filament::input.wrapper>
        </div>
        <x-filament::button type="submit" icon="heroicon-o-magnifying-glass">Show history</x-filament::button>
    </form>

    @php($history = $this->history())

    @if (filled($this->barcode) && ! $history)
        <x-filament::section>
            No barcode <b>{{ $this->barcode }}</b> was found in your branch.
        </x-filament::section>
    @endif

    @if ($history)
        @php($s = $history['summary'])

        <x-filament::section>
            <x-slot name="heading">{{ $history['barcode'] }} &nbsp;{{ $s['item_code'] }}</x-slot>
            <x-slot name="description">{{ $s['description'] }}</x-slot>
            <x-slot name="afterHeader">
                <x-filament::badge :color="\App\Filament\Pages\Barcodes\BarcodeHistory::TONES[$s['status_tone']]" size="lg">
                    {{ $s['status'] }}
                </x-filament::badge>
            </x-slot>

            <dl class="ej-bh-facts">
                <div><dt>Branch</dt><dd>{{ $s['branch'] }}</dd></div>
                <div><dt>Location</dt><dd>{{ $s['location'] }}</dd></div>
                <div><dt>G.Weight</dt><dd>{{ $s['gweight'] }}</dd></div>
                <div><dt>G.Weight Tag</dt><dd>{{ $s['gweighttag'] }}</dd></div>
                <div><dt>P.Weight</dt><dd>{{ $s['pweight'] }}</dd></div>
                <div><dt>Purity</dt><dd>{{ $s['purity'] }}</dd></div>
                <div><dt>Unit Making</dt><dd>{{ $s['unitmaking'] }}</dd></div>
                <div><dt>Shopify</dt><dd>{{ $s['shopify'] }}</dd></div>
                @if ($s['remarks'] !== '')
                    <div><dt>Remarks</dt><dd>{{ $s['remarks'] }}</dd></div>
                @endif
            </dl>
        </x-filament::section>

        {{ $this->table }}
    @endif
</x-filament-panels::page>
