{{-- The centred heading of one statement: company, title, period. Expects $title and $asOf (a Balance Sheet is "as of" To). --}}
<div class="ej-fs-head">
    <div class="ej-fs-company">{{ $fs['company'] }}</div>
    <div class="ej-fs-title">{{ $title }}</div>
    <div class="ej-fs-period">
        {{ $asOf ? 'As of '.$day($fs['to']) : $day($fs['from']).' – '.$day($fs['to']) }}
        <br><small>
            {{ $fs['branch'] }} &middot; amounts in {{ $fs['currency'] }}
            @if ($cmp)
                &middot; compared with {{ mb_strtolower($fs['compare_label']) }}
                ({{ $asOf ? 'as of '.$day($fs['compare_period']['to']) : $day($fs['compare_period']['from']).' – '.$day($fs['compare_period']['to']) }})
            @endif
        </small>
    </div>
</div>
