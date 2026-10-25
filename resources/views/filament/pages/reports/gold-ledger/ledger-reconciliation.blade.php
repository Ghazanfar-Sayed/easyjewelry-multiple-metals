{{--
  Ledger Reconciliation (App\Filament\Pages\Reports\GoldLedger\LedgerReconciliation): status and runs,
  the review counts per kind (a click filters the list), and the last "Run verification" result.
  The review items themselves are the table underneath. Everything is already formatted.
--}}
<div class="ej-gl-stack">
    <div class="ej-gl-grid">
        <x-filament::section>
            <x-slot name="heading">Status</x-slot>

            @if ($live)
                <p class="ej-rt-pos" style="font-weight: 700; font-size: 1.1rem">Live</p>
                <p class="ej-gl-note">A go-live run is done: a priced disposal short of priced grams, or an edit that would take back grams a later document used, is refused.</p>
            @else
                <p class="ej-rt-neg" style="font-weight: 700; font-size: 1.1rem">Soft mode</p>
                <p class="ej-gl-note">No go-live run yet: what would be refused is posted and recorded for review below. Work through the list, verify, then run <code>php artisan ej:ledger-golive</code>.</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">To review by kind</x-slot>
            <x-slot name="description">{{ number_format($total) }} open &middot; click a kind to list it.</x-slot>

            <table class="ej-rt">
                <tbody>
                    @foreach ($counts as $count)
                        <tr @if ($count['active']) style="font-weight: 700" @endif>
                            <td>
                                <a href="#" class="ej-gl-link" wire:click.prevent="$set('filters.kind', {{ $count['active'] ? 'null' : "'".$count['kind']."'" }})">{{ $count['label'] }}</a>
                            </td>
                            <td class="num {{ $count['count'] > 0 ? 'ej-rt-neg' : '' }}">{{ number_format($count['count']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    </div>

    <x-filament::section collapsible>
        <x-slot name="heading">Last runs</x-slot>

        @if ($runs === [])
            <p class="ej-gl-note">No rebuild or go-live has been run yet (<code>php artisan ej:ledger-rebuild</code>).</p>
        @else
            <div style="overflow-x: auto">
                <table class="ej-rt">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Run</th>
                            <th>Status</th>
                            <th>Started</th>
                            <th>Finished</th>
                            <th class="num">Documents</th>
                            <th class="num">Flagged for review</th>
                            <th>User</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($runs as $run)
                            <tr>
                                <td>{{ $run['id'] }}</td>
                                <td>{{ $run['kind'] }}</td>
                                <td class="{{ $run['failed'] ? 'ej-rt-neg' : '' }}">{{ $run['status'] }}</td>
                                <td>{{ $run['started'] }}</td>
                                <td>{{ $run['finished'] }}</td>
                                <td class="num">{{ $run['documents'] }}</td>
                                <td class="num">{{ $run['flagged'] }}</td>
                                <td>{{ $run['user'] }}</td>
                                <td>{{ $run['note'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Verification</x-slot>
        <x-slot name="description">
            @if ($verification)
                Run at {{ $verification['ran_at'] }} &mdash; {{ $verification['ok'] ? 'consistent' : 'differences found' }}.
            @else
                Not run yet on this page: use "Run verification" above (it re-plans every document, so it only runs on demand).
            @endif
        </x-slot>

        @if ($verification)
            <div class="ej-gl-stack">
                <div class="ej-gl-grid">
                    <div>
                        <p style="font-weight: 600">Stale documents: {{ count($verification['stale']) }}</p>
                        <p class="ej-gl-note">The document as it is now no longer matches what the ledger posted for it (<code>ej:ledger-verify --repair</code> reposts them).</p>
                        @if ($verification['stale'] !== [])
                            <ul style="margin-top: .4rem; list-style: disc; padding-left: 1.2rem">
                                @foreach ($verification['stale'] as $doc)
                                    <li>
                                        @if ($doc['url'])
                                            <a href="{{ $doc['url'] }}" target="_blank" class="ej-gl-link">{{ $doc['reference'] }}</a>
                                        @else
                                            {{ $doc['reference'] }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div>
                        <p style="font-weight: 600">Layers that don't add up: {{ count($verification['layers']) }}</p>
                        <p class="ej-gl-note">Grams in &ne; grams allocated + grams left.</p>
                        @if ($verification['layers'] !== [])
                            <table class="ej-rt" style="margin-top: .4rem">
                                <thead><tr><th>Layer</th><th class="num">In</th><th class="num">Allocated</th><th class="num">Left</th></tr></thead>
                                <tbody>
                                    @foreach ($verification['layers'] as $layer)
                                        <tr>
                                            <td>#{{ $layer['layer_id'] }}</td>
                                            <td class="num">{!! $layer['qty'] !!}</td>
                                            <td class="num">{!! $layer['used'] !!}</td>
                                            <td class="num">{!! $layer['remaining'] !!}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>

                    <div>
                        <p style="font-weight: 600">Barcodes without making: {{ count($verification['pieces']) }}</p>
                        <p class="ej-gl-note">Pieces in stock with no making layer (the first 500).</p>
                        @if ($verification['pieces'] !== [])
                            <table class="ej-rt" style="margin-top: .4rem">
                                <thead><tr><th>Barcode</th><th>Item</th></tr></thead>
                                <tbody>
                                    @foreach ($verification['pieces'] as $piece)
                                        <tr><td>{{ $piece['barcode'] }}</td><td>{{ $piece['item_code'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>

                <div>
                    <p style="font-weight: 600">Metal reconciliation (pure g)</p>
                    <p class="ej-gl-note">
                        Expected physical = priced left &minus; sold uncovered &minus; net Unfix obligations + what exchanges and revaluations added;
                        "unexplained" is physical &minus; expected. Party openings are shown as a memo.
                    </p>
                    @if ($verification['metals'] === [])
                        <p class="ej-gl-note">No metal in stock or in the ledger.</p>
                    @else
                        <div style="overflow-x: auto; margin-top: .4rem">
                            <table class="ej-rt">
                                <thead>
                                    <tr>
                                        <th>Metal</th>
                                        <th class="num">Physical</th>
                                        <th class="num">Priced left</th>
                                        <th class="num">Sold uncovered</th>
                                        <th class="num">Obligations</th>
                                        <th class="num">Party openings</th>
                                        <th class="num">Exchanges</th>
                                        <th class="num">Revaluations</th>
                                        <th class="num">Expected</th>
                                        <th class="num">Unexplained</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($verification['metals'] as $row)
                                        <tr>
                                            <td>{{ $row['metal'] }}</td>
                                            <td class="num">{!! $row['physical'] !!}</td>
                                            <td class="num">{!! $row['priced'] !!}</td>
                                            <td class="num">{!! $row['uncovered'] !!}</td>
                                            <td class="num">{!! $row['obligations'] !!}</td>
                                            <td class="num">{!! $row['party_openings'] !!}</td>
                                            <td class="num">{!! $row['exchanges'] !!}</td>
                                            <td class="num">{!! $row['revaluations'] !!}</td>
                                            <td class="num">{!! $row['expected'] !!}</td>
                                            <td class="num {{ $row['tone'] === 'ej-rt-zero' ? '' : 'ej-rt-neg' }}" style="font-weight: 700">{!! $row['unexplained'] !!}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </x-filament::section>
</div>
