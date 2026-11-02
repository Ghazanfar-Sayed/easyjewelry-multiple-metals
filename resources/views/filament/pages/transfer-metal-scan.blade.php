{{--
  The scan box of Transfer Multiple Barcodes (App\Filament\Pages\TransferMetal::scanBarcode()). Not a form field:
  the box empties itself as each code is sent, so a Livewire response cannot put an old value back while the next
  code is being read, and Enter adds the barcode instead of submitting the form.
--}}
<div class="fi-fo-field" wire:ignore>
    <label class="fi-fo-field-label" for="transfer-metal-scan" style="display:block;margin-bottom:.5rem">
        <span class="fi-fo-field-label-content" style="font-size:.875rem;font-weight:500">Scan or type a barcode</span>
    </label>
    <x-filament::input.wrapper>
        <x-filament::input
            id="transfer-metal-scan"
            type="text"
            autocomplete="off"
            placeholder="Scan, or type the barcode and press Enter"
            x-on:keydown.enter.prevent="const code = $el.value; $el.value = ''; $wire.scanBarcode(code)"
        />
    </x-filament::input.wrapper>
</div>
