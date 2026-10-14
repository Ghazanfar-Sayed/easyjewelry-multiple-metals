{{--
  The footer controls of the legacy barcode pages: the Zebra Browser Print device
  picker (<select id="selected_device" onchange=onDeviceSelected(this)>) and the
  "Print" button that calls generatezplandprint().
--}}
<div class="ej-zebra">
    {{-- filled in the browser (printers or a status line): keep Livewire re-renders from emptying it --}}
    <select id="selected_device" onchange="onDeviceSelected(this)" wire:ignore></select>

    <x-filament::button type="button" color="warning" icon="heroicon-o-printer" onclick="generatezplandprint()">
        Print
    </x-filament::button>
</div>
