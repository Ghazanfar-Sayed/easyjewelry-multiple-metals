{{-- /admin/print/credit-note/{id} and /admin/print/debit-note/{id} (App\Http\Controllers\Print\ReturnNoteController):
     a Metal Sales Return printed as a (Tax) Credit Note, a Metal Purchase Return as a Debit Note.

     Same shell and look as print/invoice.blade.php (logo row, gold rule, stamp toggle), without the
     memo box and the KYC page. The controller passes the document-specific words: $title,
     $titleArabic, $numberLabel, $number, $partyLabel, $originalLabel, $partySignature, and
     $credited (credit note) or not (debit note). --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $companytrn = cfg('trn');
    $companywebsite = cfg('website');
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($row->currency);
    $showvat = PrintLocale::showVat($row->vat);
    $originalSupplierRef ??= '';
    // the return's metal rate class (App\Support\SalesReturnMetalRate / PurchaseReturnMetalRate)
    $metalRateClass = $credited ? \App\Support\SalesReturnMetalRate::class : \App\Support\PurchaseReturnMetalRate::class;
    // the reason is one of App\Support\ReturnNote's fixed texts (translated), the details free text
    $reason = implode(' — ', array_filter([pt(trim((string) $row->reason)), trim((string) $row->reason_details)], 'strlen'));

    $money = fn ($v) => number_format((float) $v, $amountaccuracy);
    $weight = fn ($v) => number_format((float) $v, $weightaccuracy);
    $words = fn ($v, int $accuracy) => ucwords((string) $fmt->format(round((float) $v, $accuracy)));

    // What the party's account moves by — the same figures as the party statement.
    $movement = $credited ? 'Credited' : 'Debited';
    $settlement = $unfix
        ? [
            [pt($movement.' Metal (g)'), $weight($row->totalpweight).' '.pt('g'), $words($row->totalpweight, $weightaccuracy)],
            [pt($movement.' :currency', ['currency' => $currencyabb]), $money($row->totalmaking).' '.$currencyabb, $words($row->totalmaking, $amountaccuracy)],
        ]
        : [
            [pt($movement.' :currency', ['currency' => $currencyabb]), $money($row->total).' '.$currencyabb, $words($row->total, $amountaccuracy)],
        ];

    $sum = fn (string $column) => $details->sum(fn ($d) => (float) $d->{$column});
    $linecolumns = $showvat ? 9 : 7;
@endphp

@section('title'){{ $number }} {{ $rowparty->party_name ?? '' }}@endsection

@section('toolbar-title'){{ pt($title) }}@endsection

@push('head')
<style>
    body {
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        background-color: #DBD8D6;
        font: 11pt "Tahoma";
    }
    * {
        box-sizing: border-box;
        -moz-box-sizing: border-box;
    }
    .page {
        width: 210mm;
        min-height: 297mm;
        padding: 10mm;
        margin: 10mm auto;
        border: 1px #D3D3D3 solid;
        border-radius: 5px;
        background: white;
        box-shadow: 0 0 5px rgba(0, 0, 0, 0.1);
    }

    @page { size: A4; margin: 0; }

    @media print {
        html, body {
            width: 210mm;
            height: 297mm;
        }
        .page {
            margin: 0;
            border: initial;
            border-radius: initial;
            width: initial;
            min-height: initial;
            box-shadow: initial;
            page-break-after: always;
        }
    }

    .column { float: inline-start; }

    .columntype {
        float: inline-start;
        width: 36%;
        text-align: center;
        color: #222;
        font-size: 23px;
        font-weight: bold;
        margin-top: 3%;
        font-family: Arial;
    }

    .row { display: block; }
    .row:after {
        content: "";
        display: table;
        clear: both;
    }

    hr {
        box-sizing: border-box;
        height: 5px;
        border: 2px solid black;
        border-radius: 10px;
        background: linear-gradient(to left, gold, goldenrod);
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    .party {
        width: 48%;
        border: 2px solid black;
        border-radius: 6px;
        padding: 1% 2%;
        line-height: 1.6;
    }
    .party hr { height: 3px; border-width: 1px; }

    .facts { width: 48%; margin-inline-start: 4%; }
    .facts td { padding: 3px 0; vertical-align: top; }
    .facts td:first-child { width: 42%; font-weight: bold; }

    .boxed td { border: 1px solid black; padding: 5px 8px; line-height: 1.5; }
    .boxed .label { background-color: Gainsboro; font-weight: bold; width: 20%; text-align: center; }

    .lines { font-size: 90%; }
    .lines td { border: 1px solid black; padding: 5px 4px; text-align: center; }
    .lines .head td { background-color: Gainsboro; font-weight: bold; }
    .lines .sum td { background-color: Gainsboro; font-weight: bold; }
    .lines .grand td { font-size: 110%; font-weight: bold; }
    .lines .grand td:last-child { white-space: nowrap; }
</style>
@endpush

@push('toolbar')
    <button type="button" id="stampbtn">STAMP</button>
    @include('print.partials.format-switch', ['ftaKind' => $credited ? 'salesreturn' : 'purchasereturn'])
@endpush

@section('content')
    <div class="book">

    <div class="page">

        <div class="row">

            <div class="column" style="width:32%">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            <div class="columntype" @if (! $arlogoexists) style="width:64%" @endif>
                @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $titleArabic }}</div>@endif
                <div>{{ pt($title) }}</div>
            </div>

            @if ($arlogoexists)
                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>
            @endif

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column party">
                <b>{{ pt($partyLabel) }}</b>
                <hr>
                <div>{{ $rowparty->party_name ?? '' }}</div>
                @if (($rowparty->address ?? '') != '')<div>{{ $rowparty->address }}</div>@endif
                @if (($rowparty->contact_number ?? '') != '')<div>{{ $rowparty->contact_number }}</div>@endif
                @if (($rowparty->email ?? '') != '')<div>{{ $rowparty->email }}</div>@endif
                @if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')<div>{{ pt('TRN') }} : {{ $rowparty->trn }}</div>@endif
            </div>

            <table class="column facts">
                <tr><td>{{ pt($numberLabel) }}</td><td>: {{ $number }}</td></tr>
                <tr><td>{{ pt('Date') }}</td><td>: {{ pdate($row->date, 'd/M/Y') }}</td></tr>
                <tr><td>{{ pt('Type') }}</td><td>: {{ pt($unfix ? 'Unfix' : 'Fix') }}</td></tr>
                {{-- a return of one metal other than Gold (App\Support\ReturnMetal): its metal and its own rate per pure gram,
                     "<Metal> Rate @ AED x/pure g" as on the bill / invoice prints; a Gold / Mixed return prints as before --}}
                @if ($metalRateClass::applies($row->metal_type_id ?? null))
                    <tr><td>{{ pt('Metal') }}</td><td>: {{ \App\Support\Metal::label($row->metal_type_id) }}</td></tr>
                    <tr><td>{{ \App\Support\Metal::label($row->metal_type_id) }} {{ pt('Rate @') }}</td><td>: {{ $metalRateClass::currency() }} {{ number_format((float) $metalRateClass::of($row), $amountaccuracy) }}/{{ pt('pure g') }}</td></tr>
                @else
                    {{-- a Gold / Mixed return: the gold rate in ounce and per gram, as on the bill / invoice prints --}}
                    <tr><td>{{ pt('Gold Rate @') }}</td><td>: $ {{ number_format((float) $row->metalozrate, $amountaccuracy) }}/{{ pt('Oz') }} &nbsp; AED {{ number_format(\App\Support\PrintGoldRate::gram($row), $amountaccuracy) }}/{{ pt('g') }}</td></tr>
                @endif
                @if (PrintLocale::vat() && ($companytrn ?? '') != '')
                    <tr><td>{{ pt('TRN') }}</td><td>: {{ $companytrn }}</td></tr>
                @endif
                @if ($originalNumber)
                    <tr><td>{{ pt($originalLabel) }}</td><td>: {{ $originalNumber }} ({{ pdate($originalDate, 'd/M/Y') }})</td></tr>
                @endif
                @if ($originalSupplierRef !== '')
                    <tr><td>{{ pt('Supplier Invoice #') }}</td><td>: {{ $originalSupplierRef }}</td></tr>
                @endif
                @if (trim($reference) !== '')
                    <tr><td>{{ pt('Reference') }}</td><td>: {{ $reference }}</td></tr>
                @endif
            </table>

        </div>

        <br>

        @if ($reason !== '')
            <table class="boxed">
                <tr>
                    <td class="label">{{ pt('Reason') }}</td>
                    <td>{{ $reason }}</td>
                </tr>
            </table>
            <br>
        @endif

        <table class="lines">

            <tr class="head">
                <td>{{ pt('S/N') }}</td>
                <td>{{ pt('Description') }}</td>
                <td>{{ pt('Purity') }}</td>
                <td>{{ pt('Quantity') }}</td>
                <td>{{ pt('Gross Weight') }}</td>
                <td>{{ pt('Pure Weight') }}</td>
                @if ($showvat)
                    <td>{{ pt('Amount') }}</td>
                    <td>{{ pt('VAT') }}</td>
                @endif
                <td>{{ pt('Total') }}</td>
            </tr>

            @foreach ($details as $i => $d)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td style="text-align:start">{{ $d->description }}</td>
                    <td>{{ $weight($d->purity) }}</td>
                    <td>{{ (float) $d->quantity == 0 ? '-' : number_format((float) $d->quantity) }}</td>
                    <td>{{ $weight($d->gweight) }} {{ pt('g') }}</td>
                    <td>{{ $weight($d->pweight) }} {{ pt('g') }}</td>
                    @if ($showvat)
                        <td>{{ $money($d->subtotal) }}</td>
                        <td>{{ $money($d->vat) }}</td>
                    @endif
                    <td>{{ $money($d->total) }}</td>
                </tr>
            @endforeach

            <tr class="sum">
                <td colspan="3">{{ pt('Total') }}</td>
                <td>{{ number_format($sum('quantity')) }}</td>
                <td>{{ $weight($row->totalgweight) }} {{ pt('g') }}</td>
                <td>{{ $weight($row->totalpweight) }} {{ pt('g') }}</td>
                @if ($showvat)
                    <td>{{ $money($row->subtotal) }}</td>
                    <td>{{ $money($row->vat) }}</td>
                @endif
                <td>{{ $money($sum('total')) }}</td>
            </tr>

            @if ((float) $row->roundoff != 0)
                <tr>
                    <td colspan="{{ $linecolumns - 1 }}" style="text-align:end">{{ pt('Rounding') }}</td>
                    <td>{{ $money(-1 * (float) $row->roundoff) }}</td>
                </tr>
            @endif

            {{-- Unfix: the account moves by metal + making (below), so the total is only a value --}}
            <tr class="grand">
                <td colspan="{{ $linecolumns - 1 }}" style="text-align:end">{{ pt($unfix ? 'Total Value' : ($credited ? 'Total Credit Amount' : 'Total Debit Amount')) }}</td>
                <td>{{ $money($row->total) }} {{ $currencyabb }}</td>
            </tr>

        </table>

        <br>

        {{-- FTA plan F7 / F8 (VAT Executive Regulation Art. 60): the value of the original document, what
             earlier notes changed, this note (the difference and the VAT on it) and the corrected value --}}
        {{-- Only in the FTA tax-invoice print (?format=fta); the everyday print is the existing note layout --}}
        @php($correction = PrintLocale::vat() && \App\Support\TaxInvoice::ftaLayout() ? \App\Support\ReturnNote::correction($credited ? 'salesreturn' : 'purchasereturn', $row) : null)
        @if ($correction)
            <table class="lines">
                <tr class="head">
                    <td style="text-align:start">{{ pt('Correction of :document', ['document' => $originalNumber]) }}</td>
                    <td>{{ pt('Amount excl. VAT') }}</td>
                    <td>{{ pt('VAT') }}</td>
                    <td>{{ pt('Total') }} ({{ $currencyabb }})</td>
                </tr>
                @foreach ([
                    'Original value' => $correction['original'],
                    'Earlier notes' => $correction['earlier'],
                    ($credited ? 'This credit note (difference)' : 'This debit note (difference)') => $correction['note'],
                    'Corrected value' => $correction['corrected'],
                ] as $correctionLabel => [$correctionNet, $correctionVat, $correctionTotal])
                    @continue($correctionLabel === 'Earlier notes' && abs($correctionTotal) < 0.005 && abs($correctionVat) < 0.005)
                    <tr @if ($correctionLabel === 'Corrected value') class="sum" @endif>
                        <td style="text-align:start">{{ pt($correctionLabel) }}</td>
                        <td>{{ $money($correctionNet) }}</td>
                        <td>{{ $money($correctionVat) }}</td>
                        <td>{{ $money($correctionTotal) }}</td>
                    </tr>
                @endforeach
            </table>
            <br>
        @endif

        <table class="boxed">
            @foreach ($settlement as [$label, $figure, $inwords])
                <tr>
                    <td class="label" style="width:25%">{{ $label }}</td>
                    <td style="width:20%;text-align:center"><b>{{ $figure }}</b></td>
                    <td>{{ $inwords }}</td>
                </tr>
            @endforeach
        </table>

        <div id="stamp" style="display:none;margin-top:-10px;margin-bottom:-60px;margin-inline-start:150px"><img src="{{ stampurl($stamppath) }}" style="width: 35%;"></div>

        <br>
        <br>
        <br>
        <br>

        <div class="row">
            <div class="column" style="width:49%;text-align:center">
                <span style="float:inline-start">
                    &nbsp;--------------------------------------------------
                    <br>
                    <strong>{{ pt($partySignature) }}</strong>
                </span>
            </div>

            <div class="column" style="width:50%;text-align:center">
                <span style="float:inline-end">
                    --------------------------------------------------
                    <br>
                    <strong>{{ pt('Authorized Signatory') }}</strong>
                </span>
            </div>
        </div>

        <br>
        <br>

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
            @if (($companywebsite ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $companywebsite }}@endif
        </div>

    </div>

    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn').addEventListener('click', function () {
        var stamp = document.getElementById('stamp');
        stamp.style.display = (stamp.style.display === 'none') ? '' : 'none';
    });
</script>
@endpush
