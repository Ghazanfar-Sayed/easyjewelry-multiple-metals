{{--
  A metal's trading summary in partials/year-end-statement: the priced (Fix) metal sold / bought /
  difference in pure g and money, next to the making. Gold: "Gold (Fix)", Silver: "Silver (Fix)".

  Expects: $t (YearEndStatementService trading: gold, making, position), $mName / $mLower (the
  metal's name), $currency and the parent's $fmt, $cls, $g, $gc.
--}}
<div class="ej-ye-two">
    <table class="ej-ye-t">
        <thead><tr><th>{{ $mName }} (Fix)</th><th class="num">Pure g</th><th class="num">{{ $currency }}</th></tr></thead>
        <tbody>
            <tr><td>Sold</td><td class="num">{{ $g($t['gold']['sales']['pure']) }}</td><td class="num">{{ $fmt($t['gold']['sales']['amount']) }}</td></tr>
            <tr><td>Bought</td><td class="num">{{ $g($t['gold']['purchase']['pure']) }}</td><td class="num">{{ $fmt($t['gold']['purchase']['amount']) }}</td></tr>
            <tr class="sum">
                <td>Difference</td>
                <td class="{{ $gc($t['gold']['difference']['pure']) }}">{{ $g($t['gold']['difference']['pure']) }}</td>
                <td class="{{ $cls($t['gold']['difference']['amount']) }}">{{ $fmt($t['gold']['difference']['amount']) }}</td>
            </tr>
        </tbody>
    </table>
    <table class="ej-ye-t">
        <thead><tr><th>Making</th><th class="num">{{ $currency }}</th></tr></thead>
        <tbody>
            <tr><td>Making charged</td><td class="num">{{ $fmt($t['making']['sell']) }}</td></tr>
            <tr><td>Making cost</td><td class="num">{{ $fmt($t['making']['cost']) }}</td></tr>
            <tr class="sum"><td>Making profit</td><td class="{{ $cls($t['making']['pnl']) }}">{{ $fmt($t['making']['pnl']) }}</td></tr>
        </tbody>
    </table>
</div>
<p class="ej-ye-foot">
    Difference: pure g is bought − sold (priced {{ $mLower }} still held), {{ $currency }} is sold − bought (the {{ $mLower }} margin).
    @unless ($t['position']['balanced'])
        {{ $g(abs($t['position']['difference'])) }} g was priced on one side only, so part of the {{ $mLower }} margin is an open position, not a realised result.
    @endunless
</p>
