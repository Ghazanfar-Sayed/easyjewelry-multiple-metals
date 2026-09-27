{{-- /admin/print/bill/{id} — print view of the legacy bill.php
     (purchase bill, ?type=2 purchase return voucher). Icons dropped (no CDN);
     every label, figure and amount-in-words is unchanged. --}}
@extends('print.layout')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($rowbill->currency);
    // Legacy: $count = 1; $totalrow = 10; while ($count <= $totalrow) { ... }
    $fillerrows = max(0, 10 - count($billdetails));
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

    .column { float: left; }

    .columntype {
        float: left;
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
    td { border-left: 1px solid black; }
</style>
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
                    <div>{{ $title }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype">
                    <div>{{ $title }}</div>
                </div>

            @endif

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:17%;padding:1%">

                <span><b>Name</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-left:8%;margin-top:0%">

                <br>
                | <b>Type</b> : {{ $typeuf }}
                <br>
                <br>
                | <b>{{ $title1 }} #</b> : {{ $rowbill->id }}
                <br>
                <br>
                | <b>Date</b> : {{ date('d/M/Y', strtotime($rowbill->date)) }}
                <br>
                <br>
                | <b>Due Date</b> :  {{ $duedatecalc }}
                <br>

            </div>

        </div>

        <br>
        <br>
        <br>

        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>S/N</strong></td>
                <td><strong>Desc</strong></td>
                <td><strong>Gross Weight</strong></td>
                <td><strong>Purity</strong></td>
                <td><strong>Pure Weight</strong></td>
                <td><strong>Amount</strong></td>
            </tr>

            @foreach ($billdetails as $i => $rowbilldetails)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $rowbilldetails->description }}</td>
                    <td>{{ number_format((float) $rowbilldetails->gweight, $weightaccuracy) }}</td>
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
                </tr>
            @endfor

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>Total</strong></td>
                <td>{{ number_format((float) $rowbill->totalgweight, $weightaccuracy) }}</td>
                <td>-</td>
                <td>{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->total, $amountaccuracy) }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="3" rowspan="3" style="width:60%;padding:1%;font-size:8px;line-height: 15px;"></td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-left: 1px solid black"><strong>Total Bill Amount </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
        </table>

        <table>

            @if (($rowbill->billtype ?? null) == 1 or ($rowbill->billreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-left: 1px solid black; background-color:grey"><strong>Credited {{ $currencyabb }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-left: 1px solid black; background-color:grey"><strong>Credited Metal (g)</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-left: 1px solid black; background-color:grey"><strong>Credited {{ $currencyabb }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->total)) }}</td>
                </tr>

            @endif

        </table>

        <br>
        <br>
        <br>
        <br>
        <br>

        <div class="row">
            <div class="column" style="width:49%;text-align:center">
                <span style="float:left">
                    &nbsp;--------------------------------------------------
                    <br>
                    <strong>Customer Signature</strong>
                </span>
            </div>

            <div class="column" style="width:50%;text-align:center">
                <span style="float:right">
                    --------------------------------------------------
                    <br>
                    <strong>Authorized Signatory</strong>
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

    </div>
@endsection
