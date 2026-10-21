{{--
  "Revalue Metal" — the panel twin of the classic /metalrevaluation grid.

  The three editable cells are bound to the page's $rows state with wire:model (deferred, so
  typing costs no round trip); every other column is read-only and comes from loadedRows(), which
  is cached per request and therefore stays out of the Livewire snapshot.

  The difference cells and the footer totals are display only and are computed in the browser.
  The writer recomputes all of it server-side on save and never trusts these values.
--}}
<x-filament-panels::page>

    @php
        $rows = $this->loadedRows();
        $weightAccuracy = $this->weightAccuracy();
        $amountAccuracy = $this->amountAccuracy();
        $matchCount = $this->loaded ? $this->matchCount() : 0;
    @endphp

    <style>
        .ej-rv { width: 100%; border-collapse: collapse; font-size: .8125rem; }
        .ej-rv th, .ej-rv td { padding: .3rem .45rem; border: 1px solid rgba(128,128,128,.25); vertical-align: middle; white-space: nowrap; }
        .ej-rv thead th { text-align: left; font-weight: 600; background: rgba(128,128,128,.08); }
        .ej-rv th.ej-rv-in { background: rgba(245, 158, 11, .15); }
        .ej-rv td.ej-rv-in { background: rgba(245, 158, 11, .06); }
        .ej-rv input[type="text"] { width: 7.5rem; padding: .2rem .35rem; border: 1px solid rgba(128,128,128,.35); border-radius: .25rem; background: transparent; color: inherit; text-align: right; }
        .ej-rv input[readonly] { opacity: .7; border-color: transparent; }
        .ej-rv-scroll { overflow-x: auto; }
        .ej-rv-neg { color: #dc2626; font-weight: 600; }
        .ej-rv-pos { color: #2563eb; font-weight: 600; }
        .ej-rv-badge { display: inline-block; padding: 0 .3rem; margin-inline-start: .25rem; font-size: .6875rem; border: 1px solid rgba(245,158,11,.6); border-radius: .25rem; }
        .ej-rv-totals { display: flex; flex-wrap: wrap; gap: 1.25rem; font-size: .8125rem; }
        .ej-rv-totals div span { display: block; font-weight: 700; font-size: .9375rem; }
    </style>

    <form wire:submit.prevent="save">
        {{ $this->form }}
    </form>

    <x-filament::section>
        <x-slot name="heading">Stock in {{ $this->branchName() }}</x-slot>

        @if (! $this->loaded)
            <p class="text-sm">
                Choose a karat, item code or location above (all three are optional) and press
                <strong>Load</strong> to list the pieces in stock.
            </p>
        @elseif ($matchCount > \App\Services\MetalRevaluationWriter::MAX_ROWS)
            <p class="text-sm">
                {{ number_format($matchCount) }} pieces match this filter, and at most
                {{ number_format(\App\Services\MetalRevaluationWriter::MAX_ROWS) }} rows can be
                loaded at once. Narrow the filter by karat, item code or location.
            </p>
        @elseif (count($rows) === 0)
            <p class="text-sm">No in-stock piece matches this filter in {{ $this->branchName() }}.</p>
        @else
            <p class="mb-4 text-sm">
                Leave a row's <strong>New G.Weight</strong> empty to leave that piece alone. Saving
                stores a draft only — stock does not change until the revaluation is approved and
                posted.
            </p>

            <div class="ej-rv-scroll">
                <table class="ej-rv" id="ej-rv-table">
                    <thead>
                        <tr>
                            <th>Barcode</th>
                            <th>Item Code</th>
                            <th>Purity</th>
                            <th>G.Weight</th>
                            <th>G.Weight Tag</th>
                            <th>Unit Making</th>
                            <th>P.Weight</th>
                            <th>Making Amount</th>
                            <th class="ej-rv-in">New G.Weight</th>
                            <th class="ej-rv-in">New G.Weight Tag</th>
                            <th class="ej-rv-in">New Amount</th>
                            <th>Weight Difference</th>
                            <th>Amount Difference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>
                                    <strong>{{ $row->barcode }}</strong>
                                    @if ((int) $row->shopifyid !== 0)
                                        <span class="ej-rv-badge"
                                              title="Listed on Shopify: changing the tag weight will show as a weight mismatch until the next product update">Shopify</span>
                                    @endif
                                </td>
                                <td>{{ $row->item_code }}</td>
                                <td>{{ $row->purity }}</td>
                                <td><input type="text" class="rv-oldgweight" value="{{ number_format((float) $row->gweight, $weightAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                <td><input type="text" value="{{ number_format((float) $row->gweighttag, $weightAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                <td><input type="text" class="rv-unitmaking" value="{{ number_format((float) $row->unitmaking, $amountAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                <td><input type="text" value="{{ number_format((float) $row->pweight, $weightAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                <td><input type="text" class="rv-oldmaking" value="{{ number_format((float) $row->making, $amountAccuracy, '.', '') }}" readonly tabindex="-1"></td>
                                <td class="ej-rv-in">
                                    <input type="text" inputmode="decimal" class="rv-newgweight"
                                           wire:model="rows.{{ $row->id }}.new_gweight">
                                </td>
                                <td class="ej-rv-in">
                                    <input type="text" inputmode="decimal" class="rv-newgweighttag"
                                           wire:model="rows.{{ $row->id }}.new_gweighttag">
                                </td>
                                <td class="ej-rv-in">
                                    <input type="text" inputmode="decimal" class="rv-newamount"
                                           wire:model="rows.{{ $row->id }}.new_amount">
                                </td>
                                <td><span class="rv-wdiff">-</span></td>
                                <td><span class="rv-adiff">-</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="ej-rv-totals mt-4" id="ej-rv-totals">
                <div>Rows changed <span data-total="rows">0</span></div>
                <div>Old G.Weight <span data-total="oldg">0</span></div>
                <div>New G.Weight <span data-total="newg">0</span></div>
                <div>Weight difference <span data-total="wdiff">0</span></div>
                <div>Old Making <span data-total="oldm">0</span></div>
                <div>Amount difference <span data-total="adiff">0</span></div>
            </div>
        @endif
    </x-filament::section>

    <script>
        (function () {
            const WACC = {{ $weightAccuracy }};
            const AACC = {{ $amountAccuracy }};

            function num(el) {
                if (!el) { return null; }
                const v = String(el.value ?? '').trim().replace(/,/g, '');
                return v === '' ? null : Number(v);
            }

            function fmt(v, acc) {
                return Number(v).toLocaleString(undefined, {
                    minimumFractionDigits: acc,
                    maximumFractionDigits: acc,
                });
            }

            function signed(v, acc) {
                return (v > 0 ? '+' : '') + fmt(v, acc);
            }

            function paint(node, value, acc) {
                node.textContent = signed(value, acc);
                node.className = node.className.replace(/\s*ej-rv-(neg|pos)/g, '');
                if (value < 0) { node.classList.add('ej-rv-neg'); }
                if (value > 0) { node.classList.add('ej-rv-pos'); }
            }

            /** Livewire does not see a programmatic .value change without an input event. */
            function setBound(el, value, acc) {
                if (!el) { return; }
                el.value = Number(value).toFixed(acc);
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }

            function recalcRow(tr) {
                const oldG = num(tr.querySelector('.rv-oldgweight')) || 0;
                const oldM = num(tr.querySelector('.rv-oldmaking')) || 0;
                const newG = num(tr.querySelector('.rv-newgweight'));
                const newA = num(tr.querySelector('.rv-newamount'));

                const wNode = tr.querySelector('.rv-wdiff');
                const aNode = tr.querySelector('.rv-adiff');

                // a blank New G.Weight means "untouched", never zero
                if (newG === null) {
                    wNode.textContent = '-';
                    aNode.textContent = '-';
                    wNode.className = 'rv-wdiff';
                    aNode.className = 'rv-adiff';
                    return;
                }

                paint(wNode, newG - oldG, WACC);
                paint(aNode, (newA === null ? 0 : newA) - oldM, AACC);
            }

            function totals() {
                const box = document.getElementById('ej-rv-totals');
                if (!box) { return; }

                let rows = 0, oldG = 0, newG = 0, wdiff = 0, oldM = 0, adiff = 0;

                document.querySelectorAll('#ej-rv-table tbody tr').forEach(function (tr) {
                    const typed = num(tr.querySelector('.rv-newgweight'));
                    if (typed === null) { return; }

                    const o = num(tr.querySelector('.rv-oldgweight')) || 0;
                    const om = num(tr.querySelector('.rv-oldmaking')) || 0;
                    const na = num(tr.querySelector('.rv-newamount'));

                    rows++;
                    oldG += o;
                    newG += typed;
                    wdiff += typed - o;
                    oldM += om;
                    adiff += (na === null ? 0 : na) - om;
                });

                box.querySelector('[data-total="rows"]').textContent = rows;
                box.querySelector('[data-total="oldg"]').textContent = fmt(oldG, WACC);
                box.querySelector('[data-total="newg"]').textContent = fmt(newG, WACC);
                box.querySelector('[data-total="wdiff"]').textContent = signed(wdiff, WACC);
                box.querySelector('[data-total="oldm"]').textContent = fmt(oldM, AACC);
                box.querySelector('[data-total="adiff"]').textContent = signed(adiff, AACC);
            }

            function onInput(e) {
                const el = e.target;
                if (!el.classList) { return; }

                const tr = el.closest('#ej-rv-table tbody tr');
                if (!tr) { return; }

                // Step 4: the New G.Weight drives the tag and the amount; both can be overridden.
                if (el.classList.contains('rv-newgweight')) {
                    const newG = num(el);
                    if (newG !== null) {
                        setBound(tr.querySelector('.rv-newgweighttag'), newG, WACC);
                        const unit = num(tr.querySelector('.rv-unitmaking')) || 0;
                        setBound(tr.querySelector('.rv-newamount'), unit * newG, AACC);
                    }
                }

                if (el.classList.contains('rv-newgweight')
                    || el.classList.contains('rv-newamount')
                    || el.classList.contains('rv-newgweighttag')) {
                    recalcRow(tr);
                    totals();
                }
            }

            document.addEventListener('input', onInput);
            document.addEventListener('livewire:navigated', totals);
            totals();
        })();
    </script>

</x-filament-panels::page>
