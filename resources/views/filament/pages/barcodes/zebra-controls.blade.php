{{--
  The footer controls of the legacy barcode pages: the Zebra Browser Print device
  picker (<select id="selected_device" onchange=onDeviceSelected(this)>) and the
  "Print" button that calls generatezplandprint().
--}}
<div class="ej-zebra">
    <select id="selected_device" onchange="onDeviceSelected(this)"></select>

    <x-filament::button type="button" color="warning" icon="heroicon-o-printer" onclick="generatezplandprint()">
        Print
    </x-filament::button>
</div>
