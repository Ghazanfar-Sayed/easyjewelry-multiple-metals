{{--
  Modal of the Gold Trading P&L "FIFO layers" / Making P&L "Cost layers" row action
  (EventPnlPage::layersData()): the cost layers one line consumed, oldest first.
--}}
<div class="ej-gl-stack">
    <table class="ej-rt">
        <tbody>
            <tr>
                <td>
                    {{ $record['kind_label'] }} &middot; {{ $record['date'] }}
                    @if ($record['item_code'] !== '') &middot; {{ $record['item_code'] }} @endif
                    @if ($record['barcode'] !== '') &middot; {{ $record['barcode'] }} @endif
                </td>
                <td class="num">{!! $record[$labels['line']] !!}</td>
                <td class="num">Revenue {!! $record['revenue'] !!}</td>
                <td class="num">Cost {!! $record['cost'] !!}</td>
                <td class="num {{ $record['realized_negative'] ? 'ej-rt-neg' : 'ej-rt-pos' }}">Result {!! $record['realized'] !!}</td>
            </tr>
        </tbody>
    </table>

    @if ($layers === [])
        <p class="ej-gl-note">
            @if ($deemed)
                No making layer was left for this line: its cost was estimated at the item's last making cost (deemed).
            @elseif ($uncovered)
                No priced gold covered this line: it is excluded from the realised result.
            @else
                This line consumed no cost layer (a cost adjustment, a variance or a return putting stock back).
            @endif
        </p>
    @else
        <div style="overflow-x: auto">
            <table class="ej-rt">
                <thead>
                    <tr>
                        <th>Source document</th>
                        <th>Layer date</th>
                        <th>Barcode</th>
                        <th class="num">{{ $labels['unit'] }}</th>
                        <th class="num">{{ $labels['grams'] }}</th>
                        <th class="num">Cost</th>
                        <th>Basis</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($layers as $layer)
                        <tr>
                            <td>
                                @if ($layer['url'])
                                    <a href="{{ $layer['url'] }}" target="_blank" class="ej-gl-link">{{ $layer['reference'] }}</a>
                                @else
                                    {{ $layer['reference'] }}
                                @endif
                                @if ($layer['repointed'])
                                    <span class="ej-gl-tag ej-gl-tag-info" title="Taken over from an edited or deleted document, at the cost frozen when it was first taken">re-homed</span>
                                @endif
                            </td>
                            <td>{{ $layer['date'] }}</td>
                            <td>{{ $layer['barcode'] }}</td>
                            <td class="num">{!! $layer['unit_cost'] !!}</td>
                            <td class="num">{!! $layer['qty'] !!}</td>
                            <td class="num">{!! $layer['cost'] !!}</td>
                            <td>{{ $layer['basis'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4">Total</th>
                        <th class="num">{!! $totals['qty'] !!}</th>
                        <th class="num">{!! $totals['cost'] !!}</th>
                        <th>&nbsp;</th>
                    </tr>
                </tfoot>
            </table>
        </div>
        @if ($deemed)
            <p class="ej-gl-note">Part of this line had no making layer left: that part was costed at the item's last making cost (deemed).</p>
        @endif
    @endif

    <p class="ej-gl-note">{{ $labels['note'] }}</p>
</div>
