{{-- Port of billhedgevoucher.php (stand-alone print page) --}}
@extends('layouts.print')
@use('App\Support\PrintLocale')
@section('print-document', '1')

@section('title'){{ $shortcut.'-'.$rowinvoice->id }}@endsection
@section('body-class', '')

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


    @page {
        size: A4;
        margin: 0;
    }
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
        .no-print, .no-print *
        {
        display: none !important;
        }
    }

    .column {
        float: inline-start;
    }

    .columntype {
        float: inline-start;
        width: 39%;
        text-align:center;
    	font-size:20px;
    	font-weight:bold;
    }

    .row:after {
        content: "";
        display: table;
        clear: both;
    }

    hr{
        height: 5px;
        border: 2px solid black;
        border-radius: 10px;
        background: linear-gradient(to right , silver , black );
    }

    table{
        border: 1px solid black;
        width:100%;
        border-collapse: collapse;
        font-size:75%;
        text-align:center;
        line-height:20px;
    }
    td{
        border-inline-start : 1px solid black;
    }



</style>
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.1/css/all.min.css">
@endpush

@section('content')



    <div class="book">




    <div class="page">

    <div class="controls no-print">
        <button  style="float:inline-start;background-color:#DBD8D6" onclick=location.href='{{ url('/viewinvoices') }}' ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <br><br>
    </div>




        <div class="row">

                <div class="column" style="width:60%">

                    <font size="+2"><b>{{ $company_name }}</b></font></br>
                        <div style="text-align:center">
                            <font size="-1">{{ $rowbranch->address ?? '' }}</br>
                            {{ $rowbranch->mobile_number ?? '' }}</br>
                            @if (PrintLocale::vat()){{ $trn }}</br>@endif
                            </font>

                        </div>
                </div>

                <div class="columntype" style >



		            <div>{{ pt('Hedge Voucher') }}</div>

                </div>



        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:17%;padding:1%" cellpadding="5%">

            <span >
                <b>{{ pt('Bill To') }}</b>
            </span>

            <hr style="width:95%">
            <div >
                <span >{{ $rowparty->party_name ?? '' }}<br></span>
                <span >{{ $rowparty->contact_number ?? '' }}<br></span>

                <span >@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>

                <span >@if (PrintLocale::vat() && ($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
            </div>


            </div>

            <div class="column" style="margin-inline-start:8%;margin-top:0%">

                <br>
                <i class="fa fa-receipt" aria-hidden="true"></i> | <b>{{ pt('Type') }}</b> : {{ pt($typeuf) }}
                <br>
                <br>
                <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>{{ pt('Hedge Voucher #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Hedge Voucher Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>




            </div>

        </div>

        <br>
        <div style="text-align: center;">
            <i class="fa fa-graph" aria-hidden="true"></i> | <span ><font size="-1"> <strong> {{ pt('Gold Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;$ {{ number_format((float) $rowinvoice->metalozrate, (int) $amount_accuracy) }}/{{ pt('Oz') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; AED {{ $rowinvoice->metalgrate }}/{{ pt('g') }}</font> </strong></span>
        </div>
        <br>


            <table >

                <tr style="border-bottom :1px solid black;background-color:grey">
                <td ><strong>{{ pt('S/N') }}</strong></td>
                <td ><strong>{{ pt('Desc') }}</strong></td>
                <td ><strong>{{ pt('Pure Weight') }}</strong></td>
                <td ><strong>{{ pt('Metal Amount') }}</strong></td>
                </tr>

@php($count = 1)
@php($totalrow = 10)
@foreach ($rows as $r)
@php($rowinvoicedetails = $r['detail'])
@php($rowitem = $r['item'])
@if ($count == $totalrow)
<tr style="border-bottom :1px solid black">
@else
<tr>
@endif

                        <td >{{ $count }}</td>
                        <td >{{ $rowinvoicedetails->description }}</td>
                        <td >{{ number_format((float) $rowinvoicedetails->pweight, (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) $rowinvoicedetails->subtotal - (float) $rowinvoicedetails->totalmaking, (int) $amount_accuracy) }}</td>
                        </tr>

@php($count++)
@endforeach
@while ($count <= $totalrow)
@if ($count == $totalrow)
<tr style="border-bottom :1px solid black;">
@else
<tr>
@endif

                        <td >&nbsp;</td>
                        <td ></td>
                        <td ></td>
                        <td ></td>

                        </tr>

@php($count++)
@endwhile

                       <tr style="border-bottom :1px solid black;background-color:grey">
                        <td colspan="2"><strong>{{ pt('Total') }}</strong></td>

                        <td >{{ number_format((float) $rowinvoice->totalpweight, (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking, (int) $amount_accuracy) }}</td>

                        </tr>



                    <tr style="border:0px">
                        <td colspan="7" rowspan="4" style="width:60%;padding:1%;font-size:8px;line-height: 15px;">
                            {{-- UAE reverse-charge declaration (Cabinet Decision No. 25 of 2018): UAE only. --}}
                            @if (PrintLocale::vat())
                            {{ pt('This invoice contains the following declarations as defined in Clause 1 of Article(2) of Cabinet Decesion No.(25) of 2018 dated 22nd May, 2018 issued under Federal Decree Law. This is a provisional declaration as the template of declaration still to be provided by the FTA.') }}
                            </br>{{ pt('2) The Recipient is registered on the date fo supply.') }}
                            {{ pt('3) The Recipient shall calculate Tax on the value of the Goods supplied to him.') }}
                            {{ pt('4) The Recipient of the Goods shall calculate the Tax on the value of the Goods supplied to him and shall be responsible for all applicable Tax obligations related to the supply and for calculating the Due Tax in respect of such supplies. And this invoice does not contain any VAT liability as the above conditions are satisfied and hereby accepted and acknowledged by the Recepient Registrant in the State') }}
                            @endif
                        </td>
                    </tr>



                  </table>
                  <table>

@if (($rowinvoice->invoicetype ?? null) == 1 or ($rowinvoice->salesreturntype ?? null) == 1)

                       <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => fetchcurrencyabb($rowinvoice->currency)]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking, (int) $amount_accuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords(numfmt_format($fmt, (float) $rowinvoice->totalmaking)) }}</td>


                    </tr>

                     <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalpweight, (int) $weight_accuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords(numfmt_format($fmt, (float) $rowinvoice->totalpweight)) }}</td>


                    </tr>


@else
                       <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited GOLD(g)') }}</strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalpweight, (int) $weight_accuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords(numfmt_format($fmt, (float) $rowinvoice->totalpweight)) }}</td>


                    </tr>

                      <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => fetchcurrencyabb($rowinvoice->currency)]) }} </strong></td>
                     <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking, (int) $amount_accuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords(numfmt_format($fmt, (float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking)) }}</td>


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
