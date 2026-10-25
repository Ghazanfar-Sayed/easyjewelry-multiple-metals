{{--
  Modal of the Gold Obligations "Movements" row action (GoldObligations::movementsData()): every
  obligation movement of one party, oldest first, with what settled it and what is still open.
--}}
<div class="ej-gl-stack">
    <p class="ej-gl-note" style="margin-top: 0">
        Balance {!! $record['balance'] !!} &middot; {{ $record['direction'] }}.
        + the party owes the company, &minus; the company owes the party. The movements up to the report date are listed; what is still open counts every settlement made since.
    </p>

    @if ($movements === [])
        <p class="ej-gl-note">No movement.</p>
    @else
        <div style="overflow-x: auto">
            <table class="ej-rt">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Kind</th>
                        <th>Reference</th>
                        <th class="num">Pure g</th>
                        <th class="num">Settled</th>
                        <th class="num">Still open</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td>{{ $movement['date'] }}</td>
                            <td>{{ $movement['kind'] }}</td>
                            <td>
                                @if ($movement['url'])
                                    <a href="{{ $movement['url'] }}" target="_blank" class="ej-gl-link">{{ $movement['reference'] }}</a>
                                @else
                                    {{ $movement['reference'] }}
                                @endif
                            </td>
                            <td class="num {{ $movement['positive'] ? 'ej-rt-pos' : 'ej-rt-neg' }}">{!! $movement['qty'] !!}</td>
                            <td class="num">{!! $movement['settled'] !!}</td>
                            <td class="num" @if ($movement['is_open']) style="font-weight: 700" @endif>{!! $movement['open'] !!}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
