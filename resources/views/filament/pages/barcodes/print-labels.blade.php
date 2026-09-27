{{--
  The print half of viewbarcodes.php: the rows the legacy JavaScript scraped
  (.eachbarcode / .eachgweighttag / .eachremarks / .eachitem_code) plus the Zebra
  Browser Print device picker and the Print button.
--}}
<x-filament-panels::page>
    @include('filament.pages.barcodes.zebra-print', ['printScope' => '#ej-labels'])

    @php
        $labels = $this->labels();
    @endphp

    <x-filament::section>
        <x-slot name="heading">Labels</x-slot>
        <x-slot name="description">
            {{ count($labels) }} barcode(s) selected. Untick a row to leave it out of the print job.
        </x-slot>

        @if (count($labels) === 0)
            <p class="fi-color-gray text-sm">
                No barcode selected. Pick the rows in
                <a class="fi-link" href="{{ \App\Filament\Resources\Barcodes\BarcodeResource::getUrl('index') }}">Metal Barcodes</a>
                and use the "Print labels" bulk action.
            </p>
        @else
            <div class="mb-4">
                <x-filament::button type="button" color="gray" value="1" onclick="ejToggleLabelChecks(this)">
                    Deselect all
                </x-filament::button>
            </div>

            <div class="ej-bt-scroll" id="ej-labels">
                <table class="ej-bt">
                    <thead>
                        <tr>
                            <th>Print</th>
                            <th>#</th>
                            <th>Item Code</th>
                            <th>Description</th>
                            <th>Barcode</th>
                            <th>G.Weight Tag</th>
                            <th>Remarks</th>
                            <th>Location</th>
                            <th>Branch</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($labels as $label)
                            <tr>
                                <td><input type="checkbox" class="ej-label-check" checked tabindex="-1"></td>
                                <td>{{ $label['count'] }}</td>
                                <td>
                                    {{ $label['item_code'] }}
                                    <input type="hidden" class="eachitem_code" value="{{ $label['item_code'] }}">
                                </td>
                                <td>{{ $label['description'] }}</td>
                                <td>
                                    <b>{{ $label['barcode'] }}</b>
                                    <input type="hidden" class="eachbarcode" value="{{ $label['barcode'] }}">
                                </td>
                                <td>
                                    {{ $label['gweighttag_display'] }} <b>g</b>
                                    <input type="hidden" class="eachgweighttag" value="{{ $label['gweighttag'] }}">
                                </td>
                                <td>
                                    {{ $label['remarks'] }}
                                    <input type="hidden" class="eachremarks" value="{{ $label['remarks'] }}">
                                </td>
                                <td>{{ $label['location'] }}</td>
                                <td><b>{{ $label['branch'] }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                @include('filament.pages.barcodes.zebra-controls')
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
