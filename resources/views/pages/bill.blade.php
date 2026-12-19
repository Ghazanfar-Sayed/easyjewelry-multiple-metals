{{-- Port of bill.php (stand-alone print page: purchase bill / purchase return voucher) --}}
@extends('layouts.print')
@php
    // FTA plan F9: a bill under a self-billing agreement is a Self-Billed Tax Invoice (App\Support\TaxInvoice)
    $tax = ($type ?? null) == 2 ? null : \App\Support\TaxInvoice::for('bill', $rowbill, $rowparty ?? null, $rowbranch ?? null);
    // Only in the FTA tax-invoice print (?format=fta); the everyday print is the existing bill layout
    $selfBilled = \App\Support\TaxInvoice::ftaLayout() && ($tax?->selfBilled ?? false);
@endphp
@use('App\Support\PrintLocale')
@section('print-document', '1')

@section('title', $shortcut.'-'.$rowbill->id)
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
        width: 41%;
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

    {{-- Legacy bill.php printed with Ctrl+P and had no controls bar; this one only hosts the
         switch to the wholesale sheet (pages/billwholesale.blade.php), as on invoice.php. --}}
    <div class="controls no-print">
        <button style="float:inline-start;background-color:#DBD8D6" onclick="location.href='{{ url('/viewbills') }}'"><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <button type="button" style="height:35px;float:inline-end;margin-inline-end:20px" onclick="location.href='{{ \App\Support\TaxInvoice::keepFormat(url('/bill?id='.$rowbill->id.'&layout=wholesale')) }}'"><b>{{ pt('Wholesale') }}</b></button>
        @if ($tax?->selfBilled) @include('print.partials.format-switch', ['ftaKind' => 'bill', 'classic' => true]) @endif
        <br><br>
    </div>

         <div class="row" style="height:115px">


                <div class="column" style="width:32%;">

                    <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" >

                </div>

                @if (file_exists(public_path('assets/logo/'.$widelogoarpicid.'.png')))

                <div class="columntype" style >



		            <div>{{ $selfBilled ? pt($tax->title()) : pt($title) }}</div>

                </div>

                <div class="column" style="width:32%">

                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" >

                </div>



                @else

                <div class="columntype" style >



		            <div>{{ $selfBilled ? pt($tax->title()) : pt($title) }}</div>

                </div>




                @endif



        </div>



        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:17%;padding:1%" cellpadding="5%">

            <span >
                <b>{{ pt('Name') }}</b>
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
                <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>{{ $selfBilled ? pt('Self-Billed Invoice #') : pt($title1.' #') }}</b> : {{ $selfBilled ? \App\Support\TaxInvoice::selfBilledNumber($rowbill) : $rowbill->id }}
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Date') }}</b> : {{ pdate($rowbill->date, 'd/M/Y') }}
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>
                {{-- the company's TRN (Settings > General); a self-billed FTA print shows it in its tax particulars --}}
                @if (! ($selfBilled ?? false) && PrintLocale::vat() && trim((string) cfg('trn')) !== '')
                <br>
                <i class="fa fa-id-card" aria-hidden="true"></i> | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}
                <br>
                @endif




            </div>

        </div>

</br>
</br>
</br>

        {{-- the gold rate in ounce (and per gram) on every document print; a one-metal non-gold document prints its own metal rate --}}
        <div style="text-align: center;">
            <span style="font-size:small"><strong>@include('print.partials.bill-rate-text', ['rateBill' => $rowbill, 'rateAccuracy' => (int) cfg('amount_accuracy')])</strong></span>
        </div>
        <br>

            {{-- stones (App\Support\Stones): their columns only on a bill that has some, so others print as before --}}
            @php($hasStones = \App\Support\BillStones::shown($rowbill, $billdetails))
            <table >

                <tr style="border-bottom :1px solid black;background-color:grey">
                <td ><strong>{{ pt('S/N') }}</strong></td>
                <td ><strong>{{ pt('Desc') }}</strong></td>
                <td ><strong>{{ pt('Gross Weight') }}</strong></td>
                @if ($hasStones)
                <td ><strong>{{ pt('Stone Weight') }}</strong></td>
                <td ><strong>{{ pt('Stone Value') }}</strong></td>
                @endif
                <td ><strong>{{ pt('Purity') }}</strong></td>
                <td ><strong>{{ pt('Pure Weight') }}</strong></td>
                <td ><strong>{{ pt('Amount') }}</strong></td>
                </tr>

                @php($count = 1)
                @php($totalrow = 10)

                @foreach ($billdetails as $rowbilldetails)
                        @php($rowitem = DB::table('tbl_item')->where('id', $rowbilldetails->item_id)->first())
                        <tr>
                        <td >{{ $count }}</td>
                        <td >{{ $rowbilldetails->description }}</td>
                        <td >{{ number_format((float) $rowbilldetails->gweight, (int) $weight_accuracy) }}</td>
                        @if ($hasStones)
                        <td >{{ number_format((float) ($rowbilldetails->stone_weight ?? 0), (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) ($rowbilldetails->stone_value ?? 0), (int) $amount_accuracy) }}</td>
                        @endif
                        <td >{{ number_format((float) $rowbilldetails->purity, (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) $rowbilldetails->pweight, (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) $rowbilldetails->total, (int) $amount_accuracy) }}</td>
                        </tr>
                        @php($count++)
                @endforeach

                @while ($count <= $totalrow)
                        <tr>
                        <td >&nbsp;</td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        @if ($hasStones)
                        <td ></td>
                        <td ></td>
                        @endif

                        </tr>
                        @php($count++)
                @endwhile

                       <tr style="border-bottom :1px solid black;background-color:grey">
                        <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                       <td >{{ number_format((float) $rowbill->totalgweight, (int) $weight_accuracy) }}</td>
                        @if ($hasStones)
                        <td >{{ number_format((float) ($rowbill->totalstoneweight ?? 0), (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) ($rowbill->totalstonevalue ?? 0), (int) $amount_accuracy) }}</td>
                        @endif
                        <td >-</td>
                        <td >{{ number_format((float) $rowbill->totalpweight, (int) $weight_accuracy) }}</td>
                        <td >{{ number_format((float) $rowbill->total, (int) $amount_accuracy) }}</td>

                        </tr>






                    <tr style="border:0px">
                        <td colspan="3" rowspan="3" style="width:60%;padding:1%;font-size:8px;line-height: 15px;">

                        </td>
                    </tr>

                    <tr style="border:0px">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Bill Amount') }} </strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowbill->currency) }}</td>

                    </tr>
                    </table>
                    <table>



                    @if (($rowbill->billtype ?? null) == 1 or ($rowbill->billreturntype ?? null) == 1)

                         <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => fetchcurrencyabb($rowbill->currency)]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, (int) $amount_accuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>


                    </tr>

                     <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited Metal (g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, (int) $weight_accuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>


                    </tr>
                    @else
                    <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => fetchcurrencyabb($rowbill->currency)]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, (int) $amount_accuracy) }}</td>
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

        <hr >

<div class="row" style="text-align:center;">
    @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}</br>@endif
    @if (($rowbranch->landline_number ?? '') != '')  <i class='fas fa-phone-alt'></i>  : {{ $rowbranch->landline_number }}@endif
    @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif
    @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
</div>















    </div>

    {{-- A hedged bill: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'bill', 'hvDocument' => $rowbill, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection
