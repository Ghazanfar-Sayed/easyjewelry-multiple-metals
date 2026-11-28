{{-- The Debited / Credited "amount in words" rows of the wholesale sheet.

     Branches on tbl_invoice.invoicetype exactly as the built-in sheet does. ucwords() is applied
     only on a left-to-right page: it is byte-based, so on Persian spellout output it is at best a
     no-op and at worst meaningless. $fmt is guarded so a caller that forgets it degrades to a
     blank cell rather than a 500 on a print path.

     A hedged Unfix invoice (App\Support\HedgePrint) debits the ledger figures and adds its hedge rate row.

     Expects: $tpl, $ctxBase, $rowinvoice, $fmt (a NumberFormatter SPELLOUT). --}}
@use('App\Support\PrintLocale')

@php
    $currencyabb = $ctxBase['currencyabb'];
    $aacc = $ctxBase['aacc'];
    $wacc = $ctxBase['wacc'];

    $inWords = function (mixed $value) use ($fmt) {
        if (! isset($fmt)) {
            return '';
        }

        $words = $fmt->format((float) $value);

        return PrintLocale::rtl() ? $words : ucwords($words);
    };

    // Legacy: invoicetype 1 prints the making amount and the pure weight as Debited; anything else
    // prints the invoice total as a single Debited row.
    // A hedged Unfix invoice debits what the party ledger holds (App\Support\HedgePrint): making + fixing
    // amount, the un-hedged grams, and says at which rate it was hedged. Preview / other rows: as before.
    $hedge = isset($rowinvoice->id) ? \App\Support\HedgePrint::for('invoice', $rowinvoice) : null;
    $partymoney = $hedge?->money ?? (float) ($rowinvoice->totalmaking ?? 0);
    $partygrams = $hedge?->grams ?? (float) ($rowinvoice->totalpweight ?? 0);
    $rows = ((int) ($rowinvoice->invoicetype ?? 0) === 1)
        ? [
            [pt('Debited :currency', ['currency' => $currencyabb]), number_format($partymoney, $aacc), $inWords($partymoney)],
            [pt('Debited GOLD(g)'), number_format($partygrams, $wacc), $inWords($partygrams)],
        ]
        : [
            [pt('Debited :currency', ['currency' => $currencyabb]), number_format((float) ($rowinvoice->total ?? 0), $aacc), $inWords($rowinvoice->total ?? 0)],
        ];
@endphp

<table class="tpl-table tpl-words" style="margin-top:-1px">
    @foreach ($rows as [$label, $figure, $words])
        <tr>
            <td class="tpl-label" style="width:25%">{{ $label }}</td>
            <td class="tpl-end" style="width:20%">{{ $figure }}</td>
            <td class="tpl-start" style="font-size:.85em">{{ $words }}</td>
        </tr>
    @endforeach
    @if ($hedge)
        <tr>
            <td class="tpl-start" colspan="3" style="font-size:.85em">{!! $hedge->rateHtml() !!}</td>
        </tr>
    @endif
</table>
