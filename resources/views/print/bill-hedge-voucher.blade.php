{{-- /admin/print/bill/{id}/hedge-voucher — print view of the legacy billhedgevoucher.php
     ("Sale Hedge Voucher" of a purchase bill; ?type=2 reads tbl_bill_return).
     Identical to hedgevoucher.php except for the two swapped labels in the
     @else block below. Icons dropped (no CDN). --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $companyname = cfg('company_name');
    $companytrn = cfg('trn');
    $currencyabb = fetchcurrencyabb($rowinvoice->currency);
    // Legacy: $count = 1; $totalrow = 10; the 10th row carries the bottom border.
    $detailcount = count($rows);
    $fillerrows = max(0, 10 - $detailcount);
@endphp

@section('title'){{ $shortcut.'-'.$rowinvoice->id }}@endsection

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
        width: 39%;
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

@section('content')
    <div class="book">

    <div class="page">

        <div class="row">

            <div class="column" style="width:60%">

                <span style="font-size:x-large"><b>{{ $companyname }}</b></span><br>
                <div style="text-align:center">
                    <span style="font-size:small">
                        {{ $rowbranch->address ?? '' }}<br>
                        {{ $rowbranch->mobile_number ?? '' }}<br>
                        @if (PrintLocale::vat()){{ $companytrn }}<br>@endif
                    </span>
                </div>
            </div>

            <div class="columntype">
                <div>{{ pt('Hedge Voucher') }}</div>
            </div>

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:17%;padding:1%">

                <span><b>{{ pt('Bill To') }}</b></span>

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
                | <b>{{ pt('Hedge Voucher #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                | <b>{{ pt('Hedge Voucher Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
                <br>
                <br>
                | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>

            </div>

        </div>

        <br>
        <div style="text-align: center;">
            | <span style="font-size:small"><strong> {{ pt('Gold Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;$ {{ number_format((float) $rowinvoice->metalozrate, $amountaccuracy) }}/{{ pt('Oz') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; AED {{ number_format(\App\Support\PrintGoldRate::gram($rowinvoice), $amountaccuracy) }}/{{ pt('g') }}</strong></span>
        </div>
        <br>

        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
            </tr>

            @foreach ($rows as $r)
                <tr @if ($loop->iteration == 10) style="border-bottom :1px solid black" @endif>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $r['detail']->description }}</td>
                    <td>{{ number_format((float) $r['detail']->pweight, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $r['detail']->subtotal - (float) $r['detail']->totalmaking, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 1; $f <= $fillerrows; $f++)
                <tr @if ($detailcount + $f == 10) style="border-bottom :1px solid black;" @endif>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format((float) $rowinvoice->totalpweight, $weightaccuracy) }}</td>
                <td>{{ number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking, $amountaccuracy) }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="7" rowspan="4" style="width:60%;padding:1%;font-size:8px;line-height: 15px;">
                    {{-- FTA plan F6: the reverse-charge statement of the tax invoice (Cabinet Decision No. 127 of 2024), only on a UAE
                         print of a document with a reverse-charge line (the old Cabinet Decision No. 25 of 2018 text is gone) --}}
                    @if (PrintLocale::vat() && \App\Support\TaxInvoice::hasReverseCharge((($type ?? null) == 2 ? 'purchasereturn' : 'bill'), $rowinvoice, array_column($rows, 'detail')))
                        @include('print.partials.reverse-charge-statement')
                    @endif
                </td>
            </tr>

        </table>

        <table>

            @if (($rowinvoice->invoicetype ?? null) == 1 or ($rowinvoice->salesreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited GOLD(g)') }}</strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalpweight)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking, $amountaccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking)) }}</td>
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

    </div>

    </div>
@endsection
