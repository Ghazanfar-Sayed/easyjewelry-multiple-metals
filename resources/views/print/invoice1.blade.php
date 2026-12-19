{{-- /admin/print/invoice/{id}?layout=1 — print view of the legacy invoice1.php
     (A5 tax invoice with the payment breakdown). Icons dropped (no CDN); every
     label, figure and legal paragraph is unchanged. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($rowinvoice->currency);
    // Legacy: $count = 0; $totalrow = 5; while ($count <= $totalrow) { ... }
    $fillerrows = max(0, 6 - count($rows));
    $balance = (float) $rowinvoice->total - $paidcash - $paidcard - $paidzelle - $paidcheque - $paidbank;
    $showvat = PrintLocale::showVat($rowinvoice->vat);
    // FTA plan F6: heading, parties and VAT lines of a tax invoice (partials/tax-particulars)
    $tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty ?? null, $rowbranch ?? null);
    $fta = \App\Support\TaxInvoice::ftaLayout(); // ?format=fta: the FTA tax-invoice print; without it the existing layout
    // Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals print only on an invoice with stones
    $hasStones = (float) ($rowinvoice->totalstoneweight ?? 0) > 0 || collect($rows)->contains(fn ($r) => (float) ($r['details']->stone_weight ?? 0) > 0);
@endphp

@section('title', 'Portal | '.cfg('company_name'))

@push('head')
<style>
    body {
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        background-color: #DBD8D6;
        font: 12pt "Tahoma";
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

    @page { size: A5; margin: 0; }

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
            background: initial;
            page-break-after: always;
        }
    }

    .column { float: inline-start; }

    .columntype {
        float: inline-start;
        width: 30%;
        margin: 1%;
        text-align: center;
        color: #cecece;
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
        border: 2px solid black;
        border-radius: 10px;
        width: 100%;
        border-collapse: collapse;
    }
    tr {
        line-height: 40px;
        border: 2px solid black;
        border-radius: 20px;
    }
    td { border: 2px solid black; }
</style>
@endpush

@push('toolbar')
    @include('print.partials.format-switch', ['ftaKind' => 'invoice'])
@endpush

@section('content')
    <div class="book">

    <div class="page">

        <div class="row">

            <div class="column" style="width:32%">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogoexists)

                <div class="columntype">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $tax->printTitleAr() }}</div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype" style="width:64%">
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>

            @endif

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%">

                <span><b>{{ pt('Bill To') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-inline-start:12%;">

                <br>
                | <b>{{ pt('Invoice #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                | <b>{{ pt('Invoice Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y h:i A') }}
                <br>
                <br>
                | <b>{{ pt('Salesman') }}</b> : {{ fetchsalesmanname($rowinvoice->salesman ?? null) }}

            </div>

        </div>

        <br>

        {{-- the gold rate in ounce (and per gram) on every document print; a one-metal non-gold document prints its own metal rate --}}
        <div style="text-align: center;">
            <span style="font-size:small"><strong>@include('print.partials.bill-rate-text', ['rateBill' => $rowinvoice, 'rateAccuracy' => $amountaccuracy])</strong></span>
        </div>
        <br>
        <table>

            <tr style="background-color:Gainsboro">
                <td style="text-align:center"><strong>{{ pt('Quantity') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Description') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Karat') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Weight') }}</strong></td>
                @if ($hasStones)
                <td style="text-align:center"><strong>{{ pt('Stone Wt') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Stone Value') }}</strong></td>
                @endif
                <td style="text-align:center"><strong>{{ pt('Total Value') }}</strong></td>
            </tr>

            @foreach ($rows as $row)
                <tr>
                    <td style="text-align:center">{{ $row['details']->quantity }}</td>
                    <td style="text-align:center">{{ $row['details']->description }}</td>
                    <td style="text-align:center">{{ $row['item']->karat ?? '' }}{{ pt('K') }}</td>
                    <td style="text-align:center">{{ number_format((float) $row['details']->gweight, $weightaccuracy) }} {{ pt('g') }}</td>
                    @if ($hasStones)
                    <td style="text-align:center">{{ number_format((float) ($row['details']->stone_weight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
                    <td style="text-align:center">{{ number_format((float) ($row['details']->stone_value ?? 0), $amountaccuracy) }}</td>
                    @endif
                    <td style="text-align:center">{{ number_format((float) $row['details']->total, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 0; $f < $fillerrows; $f++)
                <tr>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    @if ($hasStones)
                    <td></td>
                    <td></td>
                    @endif
                </tr>
            @endfor

            <tr style="border:0px">
                <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ ($showvat ? 4 : 2) + ($hasStones ? 2 : 0) }}" style="border:0px;width:60%;padding:2%;font-size:13px;line-height: 17px;">
                    {{ pt('NO CASH REFUND, ALL SALE ARE FINAL. NO EXCHANGE 22K TO 24K GOLD. WE KEEP LAWAY ONLY SIX WEEK WHAT EVER DEPOSIT GAVE HAVE TO BUY SOME THING NO CASH REFUND. DIAMOND JEWELERY SALES ARE FINAL, NO EXCHANGE NO REFUND ON DIAMOND JEWELERY. AFTER THE SALE WE SHALL NOT ACCEPT ANY CLAIM AGAINST DAMAGE OR BREAKAGE. SO PLEASE EXAMINE MERCHANDISE BEFORE LEAVING.') }}
                </td>
                <td colspan="1" style="border-inline-end:0px"><strong>{{ pt('Weight') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->totalgweight, $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            @if ($hasStones)
            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px"><strong>{{ pt('Stone Wt') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px"><strong>{{ pt('Stone Value') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            @if ($showvat)
            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px"><strong>{{ pt('Subtotal') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->subtotal, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px"><strong>{{ pt('TAX') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->vat, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px"><strong>{{ pt('Total') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

        </table>

        <br>
        <br>

        @if ($fta) @include('print.partials.tax-particulars') @endif


        <table>
            <tr style="border:0px; text-align:center;line-height:2;background-color:Gainsboro">
                <td colspan="10" style="border-inline-end:0px"><strong>{{ pt('Payment') }} </strong></td>
            </tr>
            <tr style="border:0px; text-align:center;font-size:12px">
                <td><strong>{{ pt('Cash') }} </strong></td>
                <td style="border-inline-start:0px">{{ number_format($paidcash, $amountaccuracy) }} {{ $currencyabb }}</td>
                <td><strong>{{ pt('Card') }} </strong></td>
                <td style="border-inline-start:0px">{{ number_format($paidcard, $amountaccuracy) }} {{ $currencyabb }}</td>
                <td><strong>{{ pt('Zelle') }} </strong></td>
                <td style="border-inline-start:0px">{{ number_format($paidzelle, $amountaccuracy) }} {{ $currencyabb }}</td>
                <td><strong>{{ pt('Cheque') }} </strong></td>
                <td style="border-inline-start:0px">{{ number_format($paidcheque, $amountaccuracy) }} {{ $currencyabb }}</td>
                <td><strong>{{ pt('Bank') }} </strong></td>
                <td style="border-inline-start:0px">{{ number_format($paidbank, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
        </table>

        <br>

        <table>
            <tr style="border:0px; text-align:center;line-height:2">
                <td colspan="1" style="background-color:Gainsboro"><strong>{{ pt('Balance') }} </strong></td>
                <td style="border-inline-start:0px">{{ number_format($balance, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
        </table>

        <br>

        <hr>

        <div class="row" style="text-align:center">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
            {{-- FTA layout: the company TRN; the existing layout printed tbl_branch.trn (no such column, so nothing) --}}
            @php($sheettrn = $fta ? cfg('trn') : ($rowbranch->trn ?? ''))
            @if (PrintLocale::vat() && $sheettrn != '')&nbsp;&nbsp;: {{ $sheettrn }}@endif
        </div>

    </div>

    {{-- A hedged invoice: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection
