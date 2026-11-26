{{--
  A metal's grams in partials/year-end-statement (YearEndStatementService sheet): physical stock and
  the parties' account — brought forward, in, out, at the year end — and the company's own metal.

  Expects: $sheet (['sides', 'own']), $mName / $mLower (the metal's name), $to (the year end) and the
  parent's $g, $gc.
--}}
<p class="ej-ye-sub">Pure grams, as on the {{ $mName }} sheet of the Trial Balance. Parties' account: positive is {{ $mLower }} the company holds for parties, negative is {{ $mLower }} parties owe it.</p>
<table class="ej-ye-t">
    <thead><tr><th></th><th class="num">Brought forward</th><th class="num">In</th><th class="num">Out</th><th class="num">At {{ date('j M Y', strtotime($to)) }}</th></tr></thead>
    <tbody>
        @foreach ($sheet['sides'] as $side)
            <tr>
                <td>{{ $side['label'] }}</td>
                <td class="{{ $gc($side['opening']) }}">{{ $g($side['opening']) }}</td>
                <td class="num">{{ $g($side['in']) }}</td>
                <td class="num">{{ $g($side['out']) }}</td>
                <td class="{{ $gc($side['closing']) }}">{{ $g($side['closing']) }}</td>
            </tr>
        @endforeach
        <tr class="big">
            <td colspan="4">Company's own {{ $mLower }} (physical − parties' account)</td>
            <td class="{{ $gc($sheet['own']) }}">{{ $g($sheet['own']) }}</td>
        </tr>
    </tbody>
</table>
