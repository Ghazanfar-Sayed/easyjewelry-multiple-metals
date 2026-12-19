{{-- /admin/print/bill/{id} — print view of the legacy bill.php
     (purchase bill, ?type=2 purchase return voucher). Icons dropped (no CDN);
     every label, figure and amount-in-words is unchanged. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($rowbill->currency);
    // Legacy: $count = 1; $totalrow = 10; while ($count <= $totalrow) { ... }
    $fillerrows = max(0, 10 - count($billdetails));
    // FTA plan F9: a bill under a self-billing agreement is a Self-Billed Tax Invoice (App\Support\TaxInvoice)
    $tax = ($type ?? null) == 2 ? null : \App\Support\TaxInvoice::for('bill', $rowbill, $rowparty ?? null, $rowbranch ?? null);
    // Only in the FTA tax-invoice print (?format=fta); the everyday print is the existing bill layout
    $selfBilled = \App\Support\TaxInvoice::ftaLayout() && ($tax?->selfBilled ?? false);
@endphp

@section('title', $shortcut.'-'.$rowbill->id)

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
            page-break-after: always;
        }
    }

    .column { float: inline-start; }

    .columntype {
        float: inline-start;
        width: 41%;
        text-align: center;
        font-size: 20px;
        font-weight: bold;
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
        background: linear-gradient(to right, silver, black);
    }

    table {
        border: 1px solid black;
        width: 100%;
        border-collapse: collapse;
        font-size: 75%;
        text-align: center;
        line-height: 20px;
    }
    td { border-inline-start: 1px solid black; }
</style>
@endpush

@push('toolbar')
    {{-- switches to the wholesale sheet of the same bill (print.bill-wholesale) --}}
    <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/admin/print/bill/'.$rowbill->id.'?layout=wholesale')) }}">{{ pt('Wholesale') }}</a>
    @if ($tax?->selfBilled) @include('print.partials.format-switch', ['ftaKind' => 'bill']) @endif
@endpush

@section('content')
    <div class="book">

    <div class="page">

        <div class="row" style="height:115px">

            <div class="column" style="width:32%;">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogoexists)

                <div class="columntype">
                    <div>{{ $selfBilled ? pt($tax->title()) : pt($title) }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype">
                    <div>{{ $selfBilled ? pt($tax->title()) : pt($title) }}</div>
                </div>

            @endif

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:17%;padding:1%">

                <span><b>{{ pt('Name') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (PrintLocale::vat() && ($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-inline-start:8%;margin-top:0%">

                <br>
                | <b>{{ pt('Type') }}</b> : {{ pt($typeuf) }}
                <br>
                <br>
                | <b>{{ $selfBilled ? pt('Self-Billed Invoice #') : pt($title1.' #') }}</b> : {{ $selfBilled ? \App\Support\TaxInvoice::selfBilledNumber($rowbill) : $rowbill->id }}
                <br>
                <br>
                | <b>{{ pt('Date') }}</b> : {{ pdate($rowbill->date, 'd/M/Y') }}
                <br>
                <br>
                | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>
                {{-- the company's TRN (Settings > General); a self-billed FTA print shows it in its tax particulars --}}
                @if (! ($selfBilled ?? false) && PrintLocale::vat() && trim((string) cfg('trn')) !== '')
                <br>
                | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}
                <br>
                @endif

            </div>

        </div>

        <br>
        <br>
        <br>

        {{-- the gold rate in ounce (and per gram) on every document print; a one-metal non-gold document prints its own metal rate --}}
        <div style="text-align: center;">
            <span style="font-size:small"><strong>@include('print.partials.bill-rate-text', ['rateBill' => $rowbill, 'rateAccuracy' => $amountaccuracy])</strong></span>
        </div>
        <br>
        {{-- stones (App\Support\Stones): their columns only on a bill that has some, so others print as before --}}
        @php($hasStones = \App\Support\BillStones::shown($rowbill, $billdetails))
        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Gross Weight') }}</strong></td>
                @if ($hasStones)
                    <td><strong>{{ pt('Stone Weight') }}</strong></td>
                    <td><strong>{{ pt('Stone Value') }}</strong></td>
                @endif
                <td><strong>{{ pt('Purity') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Amount') }}</strong></td>
            </tr>

            @foreach ($billdetails as $i => $rowbilldetails)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $rowbilldetails->description }}</td>
                    <td>{{ number_format((float) $rowbilldetails->gweight, $weightaccuracy) }}</td>
                    @if ($hasStones)
                        <td>{{ number_format((float) ($rowbilldetails->stone_weight ?? 0), $weightaccuracy) }}</td>
                        <td>{{ number_format((float) ($rowbilldetails->stone_value ?? 0), $amountaccuracy) }}</td>
                    @endif
                    <td>{{ number_format((float) $rowbilldetails->purity, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->pweight, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->total, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 0; $f < $fillerrows; $f++)
                <tr>
                    <td>&nbsp;</td>
                    <td></td>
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

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format((float) $rowbill->totalgweight, $weightaccuracy) }}</td>
                @if ($hasStones)
                    <td>{{ number_format((float) ($rowbill->totalstoneweight ?? 0), $weightaccuracy) }}</td>
                    <td>{{ number_format((float) ($rowbill->totalstonevalue ?? 0), $amountaccuracy) }}</td>
                @endif
                <td>-</td>
                <td>{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->total, $amountaccuracy) }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="3" rowspan="3" style="width:60%;padding:1%;font-size:8px;line-height: 15px;"></td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Bill Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
        </table>

        <table>

            @if (($rowbill->billtype ?? null) == 1 or ($rowbill->billreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited Metal (g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->total)) }}</td>
                </tr>

            @endif

            @include('partials.bill-supplier-credit-print')

        </table>

        <br>
        <br>
        <br>
        <br>
        <br>

        @if ($selfBilled)
            @include('print.partials.tax-particulars')
        @endif

        <div class="row">
            <div class="column" style="width:49%;text-align:center">
                <span style="float:inline-start">
                    &nbsp;--------------------------------------------------
                    <br>
                    <strong>{{ pt('Customer Signature') }}</strong>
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

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
        </div>

    </div>

    {{-- A hedged bill: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'bill', 'hvDocument' => $rowbill, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection
