{{-- Port of invoice1.php (stand-alone print view; never used includes/header.php) --}}
@extends('layouts.print')

@section('title', 'Portal | '.$company_name)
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
        size: A5;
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
            min-height: initial;
            box-shadow: initial;
            background: initial;
            page-break-after: always;
        }
        .no-print, .no-print *
        {
        display: none !important;
        }
    }

    .column {
        float: left;
    }

    .columntype {
        float: left;
        width: 30%;
        margin: 1%;
        text-align:center;
    	color:#cecece;
    	font-size:23px;
    	font-weight:bold;
    	margin-top:3%;
    	font-family:Arial;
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
        background: linear-gradient(to left , gold , goldenrod );
    }

    table{
        border: 2px solid black;
        border-radius:10px;
        width:100%;
        border-collapse: collapse;


    }

    tr{
        line-height:40px;
        border: 2px solid black;
        border-radius:20px;
    }
    td{
        border: 2px solid black;

    }

</style>
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.1/css/all.min.css">
@endpush

@section('content')

    <div class="book">

    <div class="page">

    <div class="controls no-print">
        <button  style="float:left;background-color:#DBD8D6" onclick=location.href='{{ url('/viewinvoices') }}' ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:right;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <br><br>
    </div>

        <div class="row">

                <div class="column" style="width:32%">

                <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" >

                </div>

                @if (file_exists(public_path('assets/logo/'.$widelogoarpicid.'.png')))

                <div class="columntype">

                    <div style="font-family:'XB Riyaz'">
                        فاتورة ضريبية
                    </div>

		            <div>Tax Invoice</div>

                </div>

                <div class="column" style="width:32%">

                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" >

                </div>

                @else

                <div class="columntype" style="width:64%">



		            <div>Tax Invoice</div>

                </div>

                @endif


        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%" cellpadding="5%">

            <span >
                <b>Bill To</b>
            </span>

            <hr style="width:95%">
            <div >
                <span >{{ $rowparty->party_name ?? '' }}<br></span>
                <span >{{ $rowparty->contact_number ?? '' }}<br></span>

                <span >@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>

                <span >@if (($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
            </div>


            </div>

            <div class="column" style="margin-left:12%;">

                <br>
                <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>Invoice #</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>Invoice Date</b> : {{ date('d/M/Y h:i A', strtotime((string) $rowinvoice->date)) }}
                <br>
                <br>
                <i class="fa fa-user" aria-hidden="true"></i> | <b>Salesman</b> : {{ fetchusername($rowinvoice->salesman ?? null) }}


            </div>

        </div>

        <br>



            <table >

                <tr style="background-color:Gainsboro">
                <td style="text-align:center"><strong>Quantity</strong></td>
                <td style="text-align:center"><strong>Description</strong></td>
                <td style="text-align:center"><strong>Karat</strong></td>
                <td style="text-align:center"><strong>Weight</strong></td>
                <td style="text-align:center"><strong>Total Value</strong></td>
                </tr>

                @php($count = 0)
                @php($totalrow = 5)

                @foreach ($rows as $row)
                    @php($rowinvoicedetails = $row['details'])
                    @php($rowitem = $row['item'])
                    @php($count++)
                        <tr>
                        <td style="text-align:center">{{ $rowinvoicedetails->quantity }}</td>
                        <td style="text-align:center">{{ $rowinvoicedetails->description }}</td>
                        <td style="text-align:center">{{ $rowitem->karat ?? '' }}K</td>
                        <td style="text-align:center">{{ number_format((float) $rowinvoicedetails->gweight, (int) $weight_accuracy) }} g</td>
                        <td style="text-align:center">{{ number_format((float) $rowinvoicedetails->total, (int) $amount_accuracy) }}</td>
                        </tr>
                @endforeach

                @while ($count <= $totalrow)
                    @php($count++)
                        <tr>
                        <td >&nbsp;</td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        </tr>
                @endwhile

                        <tr style="border:0px">
                        <td colspan="3" rowspan="4" style="border:0px;width:60%;padding:2%;font-size:13px;line-height: 17px;">
                        NO CASH REFUND, ALL SALE ARE FINAL. NO EXCHANGE 22K TO 24K GOLD. WE KEEP LAWAY ONLY SIX WEEK WHAT EVER DEPOSIT GAVE HAVE TO BUY SOME THING NO CASH REFUND. DIAMOND JEWELERY SALES ARE FINAL, NO EXCHANGE NO REFUND ON DIAMOND JEWELERY. AFTER THE SALE WE SHALL NOT ACCEPT ANY CLAIM AGAINST DAMAGE OR BREAKAGE. SO PLEASE EXAMINE MERCHANDISE BEFORE LEAVING.



                        </td>
                        <td colspan="1" style="border-right:0px"><strong>Weight </strong></td>
                        <td colspan="2" style="border-left:0px">{{ number_format((float) $rowinvoice->totalgweight, (int) $weight_accuracy) }} g</td>

                        </tr>

                        <tr style="border:0px">
                        <td colspan="1" style="border-right:0px"><strong>Subtotal </strong></td>
                        <td colspan="2" style="border-left:0px">{{ number_format((float) $rowinvoice->subtotal, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>


                        </tr>

                        <tr style="border:0px">
                        <td colspan="1" style="border-right:0px"><strong>TAX </strong></td>
                        <td colspan="2" style="border-left:0px">{{ number_format((float) $rowinvoice->vat, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                        </tr>

                        <tr style="border:0px">
                        <td colspan="1" style="border-right:0px"><strong>Total </strong></td>
                        <td colspan="2" style="border-left:0px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                        </tr>



            </table>

            </br>

            </br>
                <table >
                    <tr style="border:0px; text-align:center;line-height:2;background-color:Gainsboro">
                                <td colspan="10" style="border-right:0px"><strong>Payment </strong></td>
                    </tr>
                    <tr style="border:0px; text-align:center;font-size:12px">
                                <td ><strong>Cash </strong></td>
                                <td style="border-left:0px">{{ number_format((float) $rowcash->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                                <td ><strong>Card </strong></td>
                                <td style="border-left:0px">{{ number_format((float) $rowcard->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                                <td ><strong>Zelle </strong></td>
                                <td style="border-left:0px">{{ number_format((float) $rowzelle->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                                <td ><strong>Cheque </strong></td>
                                <td style="border-left:0px">{{ number_format((float) $rowcheque->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                                <td ><strong>Bank </strong></td>
                                <td style="border-left:0px">{{ number_format((float) $rowbank->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                    </tr>

                </table>

                </br>


                <table>
                    <tr style="border:0px; text-align:center;line-height:2">
                                <td colspan="1" style="background-color:Gainsboro"><strong>Balance </strong></td>
                                <td style="border-left:0px">{{ number_format((float) $rowinvoice->total - (float) $rowcash->amount - (float) $rowcard->amount - (float) $rowzelle->amount - (float) $rowcheque->amount - (float) $rowbank->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                    </tr>

                </table>



                </br>



        <hr>

        <div class="row" style="text-align:center">
            @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}@endif
            @if (($rowbranch->landline_number ?? '') != '')  <i class='fas fa-phone-alt'></i>  : {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
            @if (($rowbranch->trn ?? '') != '')  <i class='fas fa-file-signature'></i>  : {{ $rowbranch->trn }}@endif
        </div>




    </div>

    </div>
@endsection
