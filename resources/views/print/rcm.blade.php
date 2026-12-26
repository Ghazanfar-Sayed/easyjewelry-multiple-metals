{{-- The RCM (reverse charge) print of a sales invoice / purchase bill, ?format=rcm (App\Support\RcmPrint, which
     works every figure out). One sheet for both UIs: /admin/print/{invoice|bill}/{id}?format=rcm
     (Print\InvoiceController, Print\BillController) and the Classic /invoice?id=&format=rcm, /bill?id=&format=rcm.
     Port-era document (no legacy print); the layout follows the Tax Invoice + Purchase Hedging sheets of the
     Dubai gold wholesalers: page 1 the document with its VAT Summary and the declarations of Cabinet Decision
     127 of 2024, page 2 (a hedged document) what was bought or sold back and fixed.
     $rcmProblem: why the document has no RCM print; then only that is shown.
     Labels through pt(), dates through pdate(), logical CSS so the sheet mirrors itself right to left. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@section('title', $number ?? pt('RCM'))
@section('toolbar-title', isset($number) ? pt($title).' '.$number.' · RCM' : 'RCM')

@push('toolbar')
    @if (empty($rcmProblem))
    <button type="button" id="stampbtn">{{ pt('Stamp') }}</button>
    @endif
    @if ($usualUrl ?? null)
    <a href="{{ $usualUrl }}" title="The everyday print in your existing layout">{{ pt('Usual print') }}</a>
    @endif
@endpush

@push('head')
<style>
    body { margin: 0; background: #DBD8D6; font: 8.5pt/1.3 Arial, Helvetica, sans-serif; color: #111; }
    * { box-sizing: border-box; }
    .rcm-note { max-width: 210mm; margin: 6mm auto 0; padding: 3mm 4mm; border: 1px solid #d97706; border-radius: 4px; background: #fffbeb; color: #78350f; font-size: 10pt; }
    .rcm-note div + div { margin-top: 1.5mm; }

    .rcm-page { width: 210mm; min-height: 297mm; margin: 8mm auto; padding: 9mm 11mm; background: #fff; border: 1px solid #D3D3D3;
        box-shadow: 0 0 5px rgba(0, 0, 0, .1); display: flex; flex-direction: column; }
    @page {
        size: A4;
        margin: 8mm 0 9mm;
        @bottom-right { content: "{{ pt('Page') }} " counter(page) " {{ pt('of') }} " counter(pages); font: 7.5pt Arial, Helvetica, sans-serif; margin-inline-end: 11mm; }
    }
    @media print {
        body { background: #fff; }
        .rcm-page { width: auto; min-height: 278mm; margin: 0; padding: 0 11mm; border: 0; box-shadow: none; }
        .rcm-page + .rcm-page { break-before: page; }
    }

    .rcm-company .name { font-size: 15pt; font-weight: bold; line-height: 1.2; text-transform: uppercase; }
    .rcm-company b { display: block; }
    .rcm-title { margin: 1mm 0 0; text-align: center; font: bold 18pt/1.2 "Times New Roman", Times, serif; text-transform: uppercase; }
    .rcm-title span { border-bottom: 1.5pt solid #111; }
    .rcm-subtitle { display: flex; align-items: flex-end; margin-bottom: 1mm; min-height: 5mm; text-transform: uppercase; }
    .rcm-subtitle > * { flex: 1 1 0; }
    .rcm-subtitle .mid { flex: 2 1 0; text-align: center; font-size: 9pt; }
    .rcm-subtitle .copy { text-align: end; }

    .rcm-blocks { display: flex; justify-content: space-between; align-items: stretch; }
    .rcm-box { border: 1px solid #111; border-radius: 2mm; overflow: hidden; }
    .rcm-party { flex: 0 0 57%; display: flex; flex-direction: column; }
    .rcm-party div { flex: 1 1 auto; padding: .7mm 1.5mm; min-height: 4.8mm; border-top: 1px solid #111; }
    .rcm-party div:first-child { border-top: 0; font-size: 10pt; }
    .rcm-party .strong { font-weight: bold; }
    .rcm-doc { flex: 0 0 36%; }
    .rcm-doc table { width: 100%; height: 100%; border-collapse: collapse; }
    .rcm-doc th, .rcm-doc td { height: 4.8mm; padding: .5mm 1.5mm; text-align: start; border-top: 1px solid #111; }
    .rcm-doc tr:first-child > * { border-top: 0; }
    .rcm-doc th { width: 44%; border-inline-end: 1px solid #111; white-space: nowrap; }

    .rcm-lines { width: 100%; border-collapse: collapse; margin-top: 1mm; }
    .rcm-lines th, .rcm-lines td { border-inline: 1px solid #111; padding: .7mm 1mm; vertical-align: top; }
    .rcm-lines thead th { border: 1px solid #111; vertical-align: middle; line-height: 1.15; }
    .rcm-lines tfoot { display: table-row-group; } /* the totals once, after the last line, not on every page */
    .rcm-lines tfoot td { border: 1px solid #111; font-weight: bold; }
    .rcm-lines .c { text-align: center; }
    .num { text-align: end; white-space: nowrap; }

    .rcm-sums { display: flex; justify-content: space-between; align-items: flex-start; }
    .rcm-sums table { border-collapse: collapse; }
    .rcm-sums td, .rcm-sums th { border: 1px solid #111; padding: .7mm 1.2mm; height: 5mm; }
    .rcm-sums tr:first-child > * { border-top: 0; }
    .rcm-vat { width: 49%; }
    .rcm-vat table { width: 100%; }
    .rcm-vat small, .rcm-rounded small { display: block; font-size: 7pt; line-height: 1.2; margin-top: .5mm; }
    .rcm-total { width: 49%; }
    .rcm-total .sign { width: 8mm; text-align: center; }
    .rcm-total .due td { font-weight: bold; font-size: 9.5pt; }

    .rcm-entries-title { margin-top: 1.5mm; font-style: italic; font-size: 8pt; }
    .rcm-entries { width: 100%; border-collapse: collapse; }
    .rcm-entries td { border: 1px solid #111; padding: .9mm 1.2mm; height: 5mm; }
    .rcm-entries td:first-child { width: 27%; font-weight: bold; white-space: nowrap; }
    .rcm-entries td + td { font-size: 7.5pt; }

    .rcm-remarks { margin-top: 1mm; font-size: 8pt; white-space: pre-line; }
    .rcm-text { margin-top: 1.5mm; font-size: 7pt; line-height: 1.28; }
    .rcm-text p { margin: 0 0 .8mm; }
    .rcm-text ol { margin: 0; padding-inline-start: 4mm; }
    .rcm-law { direction: ltr; text-align: left; } /* the wording of the law: English in every print language */

    .rcm-signs { margin-top: auto; padding-top: 2mm; break-inside: avoid; }
    .rcm-signs .names { display: flex; justify-content: space-between; min-height: 17mm; }
    .rcm-signs .company { position: relative; text-align: end; }
    .rcm-stamp { display: none; position: absolute; inset-inline-end: 4mm; top: 1mm; }
    .rcm-stamp img { width: 31mm; opacity: .85; }
    .rcm-stamped .rcm-stamp { display: block; }
    .rcm-signs .row { display: flex; justify-content: space-between; gap: 8mm; font-weight: bold; text-transform: uppercase; }
    .rcm-signs .row div { flex: 1 1 0; border-top: 1px solid #111; padding-top: .8mm; text-align: center; }
    .rcm-doctype { margin-top: 1mm; text-align: center; font-size: 7pt; }

    .rcm-deal { margin-top: 7mm; border: 1px solid #111; background: #f0f0f0; padding: 5mm 7mm; min-height: 62mm; font-size: 12pt; }
    .rcm-deal p { margin: 0 0 6mm; font-weight: bold; }
    .rcm-deal p.plain { font-weight: normal; }
    .rcm-hedge .rcm-entries-title { margin-top: 7mm; }
    .rcm-hedge .rcm-signs { margin-top: 12mm; }
    .rcm-hedge .rcm-signs .names { min-height: 30mm; }
</style>
@endpush

@section('content')
@if (! empty($rcmProblem))
<div class="rcm-note"><div><b>{{ pt('No RCM print for this document') }}</b></div><div>{{ $rcmProblem }}</div></div>
@else
@php
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $money = fn ($v) => number_format((float) $v, $amountaccuracy);
    $grams = fn ($v) => number_format((float) $v, $weightaccuracy);
    $percent = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $currency = $tax->currency;
    $bill = $kind === 'bill';
    $noun = $bill ? 'bill' : 'invoice';
    // * carries the VAT, ** is under the reverse charge; with no VAT at all the making is part of the RCM too
    $makingMark = $rates === [] ? '**' : '*';
    // the empty body of the lines table (mm): the script below stretches it so the sheet fills its page exactly
    $filler = max(4, 45 - 4.6 * count($lines));
@endphp
@if ($warnings !== [])
<div class="rcm-note no-print">
    @foreach ($warnings as $warning)<div>⚠ {{ $warning }}</div>@endforeach
</div>
@endif

{{-- ---------------------------------------------------------------- page 1: the document --}}
<div class="rcm-page">
    @include('print.partials.rcm-head', ['heading' => $title, 'copyLabel' => $copy,
        'subheading' => pt(($fix ? 'Fixed ' : 'Unfixed ').$metal).($rate !== '' ? ' @ '.$rate : ''),
        'facts' => array_filter([
            'Document No' => $number,
            'Date' => pdate($document->date, 'd/m/Y'),
            'Date of Supply' => $tax->supplyDate ? pdate($tax->supplyDate, 'd/m/Y') : null,
            'Credit Days' => $creditDays,
            ($bill ? 'Purchaser' : 'Salesman') => $person,
            'Currency' => $currency,
            'Exchange Rate' => number_format((float) $tax->exchangeRate, 6),
            'Txn Mode' => pt($mode),
            'Party Reference' => $reference,
        ], fn ($fact) => $fact !== null)])

    <table class="rcm-lines">
        <thead>
            <tr>
                <th rowspan="2" style="width:7mm">{{ pt('No.') }}</th>
                <th rowspan="2">{{ pt('Description') }}</th>
                <th rowspan="2" style="width:9mm">{{ pt('Pcs') }}</th>
                <th rowspan="2" style="width:18mm">{{ pt('Gross Wt Grams') }}</th>
                @if ($hasStones)<th rowspan="2" style="width:15mm">{{ pt('Stone Wt') }}</th>@endif
                <th rowspan="2" style="width:13mm">{{ pt('Purity') }}</th>
                <th rowspan="2" style="width:18mm">{{ pt('Pure Wt Grams') }}</th>
                <th colspan="2">{{ pt('Making Charges') }}</th>
                <th rowspan="2" style="width:23mm">{{ pt($metal === 'Gold' ? 'Gold Value' : 'Metal Value') }}**</th>
                @if ($hasStones)<th rowspan="2" style="width:18mm">{{ pt('Stone Value') }}</th>@endif
                <th rowspan="2" style="width:24mm">{{ pt('Amount') }} {{ $currency }}</th>
            </tr>
            <tr><th style="width:13mm">{{ pt('Rate/Gr.') }}</th><th style="width:19mm">{{ pt('Amount') }}{{ $makingMark }}</th></tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
            <tr>
                <td class="c">{{ $loop->iteration }}</td>
                <td>{{ $line['description'] }}</td>
                <td class="num">{{ $line['pcs'] != 0 ? $percent($line['pcs']) : '' }}</td>
                <td class="num">{{ $grams($line['gweight']) }}</td>
                @if ($hasStones)<td class="num">{{ $grams($line['stone_weight']) }}</td>@endif
                <td class="num">{{ number_format($line['purity'], max(3, $weightaccuracy)) }}</td>
                <td class="num">{{ $grams($line['pweight']) }}</td>
                <td class="num">{{ $money($line['rate']) }}</td>
                <td class="num">{{ $money($line['making']) }}</td>
                <td class="num">{{ $noGold ? '—' : $money($line['gold']) }}</td>
                @if ($hasStones)<td class="num">{{ $money($line['stones']) }}</td>@endif
                <td class="num">{{ $money($line['amount']) }}</td>
            </tr>
            @endforeach
            <tr aria-hidden="true"><td id="rcm-filler" style="height:{{ $filler }}mm"></td><td></td><td></td><td></td>@if ($hasStones)<td></td>@endif<td></td><td></td><td></td><td></td><td></td>@if ($hasStones)<td></td>@endif<td></td></tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">{{ pt('TOTALS') }}</td>
                <td class="num">{{ $quantity != 0 ? $percent($quantity) : '' }}</td>
                <td class="num">{{ $grams($gweight) }}</td>
                @if ($hasStones)<td class="num">{{ $grams($stoneWeight) }}</td>@endif
                <td></td>
                <td class="num">{{ $grams($pweight) }}</td>
                <td></td>
                <td class="num">{{ $money($making) }}</td>
                <td class="num">{{ $noGold ? '—' : $money($gold) }}</td>
                @if ($hasStones)<td class="num">{{ $money($stones) }}</td>@endif
                <td class="num">{{ $money($amount) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="rcm-sums">
        <div class="rcm-vat">
            <table>
                <tr><th colspan="5">{{ pt('VAT Summary') }}</th></tr>
                <tr><th>{{ pt('TAX') }}</th><th>{{ pt('Net Amount') }}</th><th colspan="2">{{ pt('VAT') }}</th><th>{{ pt('Gross Amount') }}</th></tr>
                @foreach ($summary as $row)
                <tr>
                    <td>{{ $row['mark'] }}{{ $row['label'] }}</td>
                    <td class="num">{{ $row['net'] === null ? '—' : $money($row['net']) }}</td>
                    <td class="num">{{ $row['rate'] === null ? '' : $money($row['vat']) }}</td>
                    <td class="num" style="width:10mm">{{ $row['rate'] === null ? '' : $percent($row['rate']).' %' }}</td>
                    <td class="num">{{ $row['gross'] === null ? '—' : $money($row['gross']) }}</td>
                </tr>
                @endforeach
                <tr>
                    <th style="text-align:start">{{ pt('TOTALS') }}</th>
                    <th class="num">{{ $money($amount) }}</th>
                    <th class="num">{{ $money($vat) }}</th>
                    <th></th>
                    <th class="num">{{ $money($amount + $vat) }}</th>
                </tr>
            </table>
            <small>**{{ pt('RCM - Reverse Charge Mechanism: the VAT on this value is reported by the recipient, a VAT registered dealer, as per the note below.') }}</small>
            @if ($noGold)<small>{{ pt('Gold value not included (Unfix: the metal is settled in grams)') }}</small>@endif
        </div>
        <table class="rcm-total">
            <tr><td>{{ pt('Sub Total') }}</td><td class="sign"></td><td class="num">{{ $money($amount) }}</td></tr>
            @forelse ($rates as $rate => $rateVat)
            <tr><td>*{{ pt('VAT') }} @ {{ $percent($rate) }}%</td><td class="sign">(+)</td><td class="num">{{ $money($rateVat) }}</td></tr>
            @empty
            <tr><td>{{ pt('VAT') }}</td><td class="sign"></td><td class="num">{{ $money(0) }}</td></tr>
            @endforelse
            @if ($rounding != 0)
            <tr><td>{{ pt('Round Off') }}</td><td class="sign">({{ $rounding < 0 ? '−' : '+' }})</td><td class="num">{{ $money(abs($rounding)) }}</td></tr>
            @endif
            @if ($inGrams != 0)
            <tr><td>{{ pt('Metal value, settled in grams') }}</td><td class="sign">({{ $inGrams > 0 ? '−' : '+' }})</td><td class="num">{{ $money(abs($inGrams)) }}</td></tr>
            @endif
            <tr class="due"><td>{{ pt('TOTAL AMOUNT DUE') }}</td><td class="sign">{{ $currency }}</td><td class="num">{{ $money($due) }}</td></tr>
            @if ($tax->foreignCurrency)
            <tr><td>{{ pt('In :currency', ['currency' => $tax->baseCurrency]) }}: {{ pt('VAT') }} {{ $money($tax->aed($vat)) }}</td><td class="sign">{{ $tax->baseCurrency }}</td><td class="num">{{ $money($tax->aed($due)) }}</td></tr>
            @endif
        </table>
    </div>

    @include('print.partials.rcm-entries', ['rows' => $entries])

    @if ($remarks !== '')<div class="rcm-remarks"><b>{{ pt('Remarks') }}:</b> {{ $remarks }}</div>@endif

    <div class="rcm-text">
        <p><i>{{ pt('Note') }}:
            @if ($fix)
            {{ pt('This is a Fixed Metal '.ucfirst($noun).'. The above spot metal rate and metal amount are taken to calculate the value of the metal.') }}
            {{ $bill ? pt("In the supplier's account the Making Value, VAT Amount & Metal Value are credited.") : pt("In the customer's account the Making Value, VAT Amount & Metal Value are debited.") }}
            @else
            {{ pt('This is an Unfixed Metal '.ucfirst($noun).'. The above spot metal rate only states the value of the metal.') }}
            {{ $bill ? pt("In the supplier's account the Making Value & VAT Amount are credited in money, the metal in pure grams.") : pt("In the customer's account the Making Value & VAT Amount are debited in money, the metal in pure grams.") }}
            @endif
            @if ($hedgings !== [])
            {{ pt('The metal is hedged by :number, next page.', ['number' => implode(', ', array_column($hedgings, 'number'))]) }}
            @endif
        </i></p>
        <div class="rcm-law">
        <p><b>{{ pt('Declaration Note') }}: {{ pt('This '.$noun.' contains the following declarations as defined in Article (2) of Cabinet Decision No. (127) of 2024, effective from 26 February 2025, on the Reverse Charge Mechanism for precious metals and precious stones among registrants in the State.') }}</b></p>
        <ol>
            <li>{{ pt('The acquisition of the Goods is for the purpose of resale or use to produce or manufacture any of the Goods by the Recipient Registered in the State.') }}</li>
            <li>{{ pt('The Recipient is registered on the date of supply.') }}</li>
            <li>{{ pt('The Recipient shall calculate Tax on the value of the Goods supplied to him.') }}</li>
            <li>{{ pt('The Recipient of the Goods shall calculate the Tax on the value of the Goods supplied to him and shall be responsible for all applicable Tax obligations related to the supply and for calculating the Due Tax in respect of such supplies.') }}</li>
            <li>
                @if ($rates !== [])
                {{ pt('This '.$noun.' contains VAT liability only towards the making charges (identified and charged separately). It contains VAT on the making charges only as per the RCM, and the above conditions are satisfied and hereby accepted and acknowledged by the Recipient Registered in the State.') }}
                @else
                {{ pt('This '.$noun.' does not contain any VAT liability, as the above conditions are satisfied and hereby accepted and acknowledged by the Recipient Registered in the State.') }}
                @endif
            </li>
        </ol>
        </div>
    </div>

    @include('print.partials.rcm-signs', ['lines' => [$bill ? "Supplier's Name & Signature" : "Customer's Name & Signature", 'Checked By', 'Authorised Signatory'],
        'doctype' => true])
</div>

{{-- ---------------------------------------------------------------- page 2: its hedging --}}
@foreach ($hedgings as $hedging)
<div class="rcm-page rcm-hedge">
    @include('print.partials.rcm-head', ['heading' => $hedging['title'], 'copyLabel' => $hedging['copy'],
        'subheading' => pt('Fixing').' '.$hedging['metals'],
        'facts' => [
            'Document No' => $hedging['number'],
            'Date' => pdate($hedging['date'], 'd/m/Y'),
            'Time' => $hedging['time'],
            ($bill ? 'Purchaser' : 'Salesman') => $person,
            'Currency' => $hedging['currency'],
            'Hedging for' => $number,
        ]])

    <div class="rcm-deal">
        <p class="plain">{{ mb_strtoupper(pt('We have')) }}</p>
        @foreach ($hedging['deals'] as $deal)
        <p>{{ mb_strtoupper(pt($hedging['did'].' pure gms')) }}{{ $deal['metal'] !== 'Gold' || count($hedging['deals']) > 1 ? ' '.mb_strtoupper(pt($deal['metal'])) : '' }} . . . . . {{ $deal['grams'] }}</p>
        @if ($deal['rate'] !== '')<p>{{ mb_strtoupper(pt('Fixed')) }} @ . . . . . {{ $deal['rate'] }}</p>@endif
        <p>{{ mb_strtoupper(pt('Equivalent value')) }} . . . . . {{ $deal['value'] }}</p>
        @endforeach
    </div>

    @include('print.partials.rcm-entries', ['rows' => $hedging['entries']])
    <div class="rcm-remarks">({{ pt('Remarks') }}: {{ mb_strtoupper($hedging['remarks']) }})</div>

    @include('print.partials.rcm-signs', ['lines' => [$hedging['signature'], 'Entered By', 'Checked By', 'Authorised Signatory']])
</div>
@endforeach
@endif
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn')?.addEventListener('click', function () {
        document.body.classList.toggle('rcm-stamped');
    });
    // page 1 on one A4 sheet: the empty body of the lines table takes what the rest leaves (276 mm of content per page)
    (function () {
        var filler = document.getElementById('rcm-filler');
        if (!filler) { return; }
        var page = filler.closest('.rcm-page');
        var mm = page.offsetWidth / 210;
        filler.style.height = '4mm';
        var signs = page.querySelector('.rcm-signs');
        var used = signs.previousElementSibling.getBoundingClientRect().bottom - page.getBoundingClientRect().top - 9 * mm + signs.offsetHeight;
        filler.style.height = Math.max(4, 4 + 276 - used / mm) + 'mm';
    })();
</script>
@endpush
