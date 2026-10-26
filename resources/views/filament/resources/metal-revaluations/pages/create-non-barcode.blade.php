{{--
  "Revalue Non-Barcoded Metal" — the panel twin of the classic /metalrevaluationnonbarcode grid,
  and the sibling of pages/create.blade.php.

  A row here is one AGGREGATE per item + branch, not a piece: non-barcoded stock has no per-piece
  identity, so there is no barcode, no printed tag weight, no location and no Shopify badge — but
  there is a piece count, and a badge when the stock is spread over several balance rows.

  The three editable cells are bound to $rows with wire:model.blur, keyed by tbl_item.id. Every
  other column is read-only and comes from loadedRows(), cached per request so it stays out of the
  Livewire snapshot. The bulk making adjustment is a server action (applyBulk()) because it
  rewrites cells bound with a deferred model.

  The CSS is deliberately the same block as the barcode grid, including the dark-mode <select>
  fix — keep the two in step.
--}}
<x-filament-panels::page>

    @php
        $rows = $this->visibleRows();
        $allRows = $this->loadedRows();
        $weightAccuracy = $this->weightAccuracy();
        $amountAccuracy = $this->amountAccuracy();
        $matchCount = $this->loaded ? $this->matchCount() : 0;
        $totals = $this->totals();
        $signed = fn ($v, $acc) => ($v > 0 ? '+' : '').number_format((float) $v, $acc);
    @endphp

    <style>
        /* Filament toggles dark mode with a .dark class on <html>. */
        :root { --ej-field-bg: #ffffff; --ej-field-fg: #111827; --ej-scheme: light; }
        .dark { --ej-field-bg: #1f2937; --ej-field-fg: #f9fafb; --ej-scheme: dark; }

        .ej-rv { width: 100%; border-collapse: collapse; font-size: .8125rem; }
        .ej-rv th, .ej-rv td { padding: .3rem .45rem; border: 1px solid rgba(128,128,128,.25); vertical-align: middle; white-space: nowrap; }
        .ej-rv thead th { text-align: left; font-weight: 600; background: rgba(128,128,128,.08); }
        .ej-rv th.ej-rv-w { background: rgba(245, 158, 11, .14); }
        .ej-rv th.ej-rv-m { background: rgba(245, 158, 11, .26); }
        .ej-rv td.ej-rv-in { background: rgba(245, 158, 11, .06); }
        .ej-rv input[type="text"] { width: 7rem; padding: .2rem .35rem; border: 1px solid rgba(128,128,128,.35); border-radius: .25rem; background-color: var(--ej-field-bg); color: var(--ej-field-fg); text-align: right; }
        .ej-rv input[readonly] { opacity: .7; border-color: transparent; background-color: transparent; }
        .ej-rv-scroll { overflow-x: auto; max-height: 70vh; }
        .ej-rv-neg { color: #dc2626; font-weight: 600; }
        .ej-rv-pos { color: #2563eb; font-weight: 600; }
        .ej-rv-badge { display: inline-block; padding: 0 .3rem; margin-inline-start: .25rem; font-size: .6875rem; border: 1px solid rgba(245,158,11,.6); border-radius: .25rem; }
        .ej-rv-totals { display: flex; flex-wrap: wrap; gap: 1.25rem; font-size: .8125rem; }
        .ej-rv-totals div span { display: block; font-weight: 700; font-size: .9375rem; }
        .ej-rv-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; }
        .ej-rv-bar label { display: block; font-size: .75rem; font-weight: 600; margin-bottom: .15rem; }
        .ej-rv-bar input, .ej-rv-bar select {
            padding: .35rem .5rem; border: 1px solid rgba(128,128,128,.35); border-radius: .375rem;
            background-color: var(--ej-field-bg); color: var(--ej-field-fg);
        }
        /*
         * A native <select> popup is drawn by the browser from the element's own colours. With a
         * transparent background it fell back to white while the options inherited the dark
         * theme's light text - white on white. Give the control and its options a real colour,
         * and tell the browser which scheme to paint its native widgets in.
         */
        .ej-rv-bar select option { background-color: var(--ej-field-bg); color: var(--ej-field-fg); }
        .ej-rv-bar select, .ej-rv-bar input, .ej-rv input[type="text"] { color-scheme: var(--ej-scheme); }
    </style>

    <form wire:submit.prevent="save">
        {{ $this->form }}
    </form>

    @if ($this->loaded && $allRows !== [])
        <x-filament::section>
            <x-slot name="heading">Change making in bulk</x-slot>
            <x-slot name="description">
                Raise or lower the making charge of the ticked rows, or of every row shown. A
                negative figure lowers it. Nothing is written until you save the draft.
                A percentage cannot lift a rate of <strong>0</strong>, and non-barcoded stock has no
                rate until a document gives it one — so set a first rate with
                <strong>Fixed amount, per gram</strong>. <strong>Per item</strong> adds the figure
                once per row, and a row here is the item's whole stock in this branch, not one piece.
            </x-slot>

            <div class="ej-rv-bar">
                <div>
                    <label>Change making by</label>
                    <input type="text" inputmode="decimal" wire:model="bulkValue" placeholder="e.g. 10">
                </div>

                <div>
                    <label>How</label>
                    <select wire:model.live="bulkMode">
                        <option value="{{ \App\Services\MetalRevaluationWriter::BULK_PERCENT }}">Percentage (%)</option>
                        <option value="{{ \App\Services\MetalRevaluationWriter::BULK_FIXED }}">Fixed amount</option>
                    </select>
                </div>

                @if ($this->bulkMode === \App\Services\MetalRevaluationWriter::BULK_FIXED)
                    <div>
                        <label>Applied</label>
                        <select wire:model="bulkBasis">
                            <option value="{{ \App\Services\MetalRevaluationWriter::BASIS_PER_GRAM }}">per gram (the rate)</option>
                            <option value="{{ \App\Services\MetalRevaluationWriter::BASIS_PER_ITEM }}">per item (the total)</option>
                        </select>
                    </div>
                @endif

                <div>
                    <label>To</label>
                    <select wire:model="bulkScope">
                        <option value="selected">Ticked rows ({{ $this->selectedCount() }})</option>
                        <option value="visible">All rows shown ({{ count($rows) }})</option>
                    </select>
                </div>

                <div>
                    <x-filament::button type="button" color="warning" wire:click="applyBulk">
                        Apply
                    </x-filament::button>
                </div>

                <div>
                    <x-filament::button type="button" color="gray" wire:click="tickAllShown">
                        Tick all shown
                    </x-filament::button>
                </div>

                <div>
                    <x-filament::button type="button" color="gray" wire:click="untickAll">
                        Clear ticks
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">
            @if ($this->branch > 0)
                Non-barcoded stock in {{ $this->branchName() }}
            @else
                Non-barcoded stock
            @endif
        </x-slot>

        @if ($this->branch <= 0)
            <p class="text-sm">
                Choose a <strong>Branch</strong> above first — stock is held per branch, so a
                revaluation has to name one.
            </p>
        @elseif (! $this->loaded)
            <p class="text-sm">
                Optionally narrow by karat or item code, then press <strong>Load</strong> to list
                the non-barcoded items with stock on hand.
            </p>
        @elseif ($matchCount > \App\Services\MetalRevaluationWriter::MAX_ROWS)
            <p class="text-sm">
                {{ number_format($matchCount) }} items match this filter, and at most
                {{ number_format(\App\Services\MetalRevaluationWriter::MAX_ROWS) }} rows can be
                loaded at once. Narrow the filter by karat or item code.
            </p>
        @elseif ($allRows === [])
            <p class="text-sm">
                No non-barcoded item has stock on hand matching this filter in {{ $this->branchName() }}.
            </p>
        @else
            <div class="mb-4 flex flex-wrap items-end gap-3">
                <div class="ej-rv-bar">
                    <div>
                        <label>Search item / description</label>
                        <input type="text" wire:model.live.debounce.300ms="search" placeholder="type to filter">
                    </div>
                </div>
                <p class="text-sm">
                    Showing {{ number_format(count($rows)) }} of {{ number_format(count($allRows)) }} items.
                    <strong>Making can be changed on its own — a new weight is optional.</strong>
                </p>
            </div>

            @if ($rows === [])
                <p class="text-sm">No loaded item matches that search.</p>
            @else
                <div class="ej-rv-scroll">
                    <table class="ej-rv">
                        <thead>
                            <tr>
                                <th></th>
                                <th>Item Code</th>
                                <th>Karat</th>
                                <th>Description</th>
                                <th>Purity</th>
                                <th>Qty</th>
                                <th>G.Weight</th>
                                <th>Unit Making</th>
                                <th>P.Weight</th>
                                <th>Making Amount</th>
                                <th class="ej-rv-w">New G.Weight</th>
                                <th class="ej-rv-m">New Unit Making</th>
                                <th class="ej-rv-m">New Amount</th>
                                <th>Weight Difference</th>
                                <th>Amount Difference</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php($diff = $this->rowDiff($row))
                                {{-- rvnb-, never rv-: tbl_item.id and tbl_item_barcode.id overlap --}}
                                <tr wire:key="rvnb-{{ $row->id }}">
                                    <td>
                                        <input type="checkbox" wire:model.live="selected.{{ $row->id }}">
                                    </td>
                                    <td>
                                        <strong>{{ $row->item_code }}</strong>
                                        @if ((int) $row->stock_rows > 1)
                                            <span class="ej-rv-badge"
                                                  title="This item's stock in this branch is held in {{ (int) $row->stock_rows }} rows, so the change is applied as a signed difference">
                                                {{ (int) $row->stock_rows }} rows
                                            </span>
                                        @endif
                                    </td>
                                    <td>{{ $row->karat }}</td>
                                    <td>{{ $row->description }}</td>
                                    <td>{{ $row->purity }}</td>
                                    <td>{{ number_format((int) $row->quantity) }}</td>
                                    <td><input type="text" value="{{ number_format((float) $row->gweight, $weightAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                    <td><input type="text" value="{{ number_format((float) $row->unitmaking, $amountAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                    <td><input type="text" value="{{ number_format((float) $row->pweight, $weightAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                    <td><input type="text" value="{{ number_format((float) $row->making, $amountAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                    <td class="ej-rv-in">
                                        <input type="text" inputmode="decimal" wire:model.blur="rows.{{ $row->id }}.new_gweight" placeholder="New G.Weight">
                                    </td>
                                    <td class="ej-rv-in">
                                        <input type="text" inputmode="decimal" wire:model.blur="rows.{{ $row->id }}.new_unitmaking" placeholder="New Unit Making">
                                    </td>
                                    <td class="ej-rv-in">
                                        <input type="text" inputmode="decimal" wire:model.blur="rows.{{ $row->id }}.new_amount" placeholder="New Amount">
                                    </td>
                                    <td>
                                        @if ($diff['touched'])
                                            <span class="{{ $diff['weight'] < 0 ? 'ej-rv-neg' : ($diff['weight'] > 0 ? 'ej-rv-pos' : '') }}">
                                                {{ $signed($diff['weight'], $weightAccuracy) }}
                                            </span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>
                                        @if ($diff['touched'])
                                            <span class="{{ $diff['amount'] < 0 ? 'ej-rv-neg' : ($diff['amount'] > 0 ? 'ej-rv-pos' : '') }}">
                                                {{ $signed($diff['amount'], $amountAccuracy) }}
                                            </span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="ej-rv-totals mt-4">
                    <div>Rows changed <span>{{ number_format($totals['rows']) }}</span></div>
                    <div>Old G.Weight <span>{{ number_format($totals['old_gweight'], $weightAccuracy) }}</span></div>
                    <div>New G.Weight <span>{{ number_format($totals['new_gweight'], $weightAccuracy) }}</span></div>
                    <div>Old Making <span>{{ number_format($totals['old_making'], $amountAccuracy) }}</span></div>
                    <div>New Making <span>{{ number_format($totals['new_making'], $amountAccuracy) }}</span></div>
                    <div>Amount difference
                        <span class="{{ $totals['amount_difference'] < 0 ? 'ej-rv-neg' : ($totals['amount_difference'] > 0 ? 'ej-rv-pos' : '') }}">
                            {{ $signed($totals['amount_difference'], $amountAccuracy) }}
                        </span>
                    </div>
                </div>
            @endif
        @endif
    </x-filament::section>

</x-filament-panels::page>
