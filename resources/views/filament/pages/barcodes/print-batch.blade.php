{{--
  barcodeitemsshow.php / barcodeitemsshow1.php (?variant=1).

  The rows are real <input>/<select> elements carrying the legacy classes
  (.eachbarcode, .eachgweight, .eachgweighttag, .eachremarks, .eachitem_code,
  .itemsubdetaillocation) so the Zebra ZPL generator of
  includes/barcodeprintingsetup.php works unchanged; their values are bound to the
  page's $rows state (deferred, so typing costs nothing) and written by Save.
--}}
<x-filament-panels::page>
    @include('filament.pages.barcodes.zebra-print', ['printScope' => '#ej-labels'])

    @php
        $groups = $this->groups();
        $variant = $this->isVariant();
        $locationOptions = $variant ? [] : $this->locationOptions();
        $weightAccuracy = (int) cfg('weight_accuracy');
        $document = $this->document();
    @endphp

    @if (! $document)
        <x-filament::section>
            <p class="text-sm">No document found for this link.</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">Barcode Items</x-slot>

            <div class="mb-4 flex flex-wrap gap-4 text-sm">
                <div><span class="font-semibold">{{ $this->documentLabel() }} #</span> {{ $document->id }}</div>
                <div><span class="font-semibold">Date</span> {{ date('d/m/Y', strtotime((string) $document->date)) }}</div>
            </div>

            @if (count($groups) === 0)
                <p class="text-sm">This document has no barcodes.</p>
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
                                <th>Gross Weight (g)</th>
                                @unless ($variant)
                                    <th>Gross Weight Tag (g)</th>
                                    <th>Remarks</th>
                                    <th>Location</th>
                                @endunless
                            </tr>
                        </thead>

                        @foreach ($groups as $group)
                            <tbody>
                                @foreach ($group['rows'] as $row)
                                    <tr>
                                        <td><input type="checkbox" class="ej-label-check" checked tabindex="-1"></td>
                                        <td>{{ $row['count'] }}</td>
                                        <td>
                                            {{ $row['item_code'] }}
                                            <input type="hidden" class="eachitem_code" value="{{ $row['item_code'] }}">
                                        </td>
                                        <td>{{ $row['description'] }}</td>
                                        <td>
                                            <b>{{ $row['barcode'] }}</b>
                                            <input type="hidden" class="eachbarcode" value="{{ $row['barcode'] }}">
                                        </td>
                                        <td>
                                            <input type="text" class="eachgweight" inputmode="decimal"
                                                wire:model="rows.{{ $row['id'] }}.gweight"
                                                @if ($row['readonly']) readonly tabindex="-1" @endif>
                                        </td>
                                        @unless ($variant)
                                            <td>
                                                <input type="text" class="eachgweighttag" inputmode="decimal"
                                                    wire:model="rows.{{ $row['id'] }}.gweighttag"
                                                    @if ($row['readonly']) readonly tabindex="-1" @endif>
                                            </td>
                                            <td>
                                                <input type="text" class="eachremarks"
                                                    wire:model="rows.{{ $row['id'] }}.remarks"
                                                    @if ($row['readonly']) readonly tabindex="-1" @endif>
                                            </td>
                                            <td>
                                                <select class="itemsubdetaillocation"
                                                    wire:model="rows.{{ $row['id'] }}.location"
                                                    @if ($row['readonly']) disabled tabindex="-1" @endif>
                                                    @foreach ($locationOptions as $optionId => $optionLabel)
                                                        <option value="{{ $optionId }}">{{ $optionLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        @endunless
                                    </tr>
                                @endforeach

                                <tr class="ej-bt-total">
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td class="ej-bt-right">Line G.Weight</td>
                                    <td>{{ number_format((float) $group['detailgweight'], $weightAccuracy) }} <b>g</b></td>
                                    <td>{{ number_format((float) $group['tgweight'], $weightAccuracy) }} <b>g</b></td>
                                    @unless ($variant)
                                        <td></td>
                                        <td></td>
                                        <td></td>
                                    @endunless
                                </tr>
                            </tbody>
                        @endforeach
                    </table>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    @include('filament.pages.barcodes.zebra-controls')
                </div>
            @endif
        </x-filament::section>
    @endif

    <script>
        // barcodeitemsshow.php: changing Gross Weight copied the value into Gross Weight Tag.
        document.addEventListener('input', function (event) {
            var input = event.target;
            if (!input.classList || !input.classList.contains('eachgweight')) {
                return;
            }
            var row = input.closest('tr');
            var tag = row ? row.querySelector('.eachgweighttag') : null;
            if (tag && !tag.readOnly) {
                tag.value = input.value;
                tag.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    </script>
</x-filament-panels::page>
