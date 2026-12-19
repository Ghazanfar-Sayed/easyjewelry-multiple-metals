{{-- Port of invoice2.php (stand-alone print view; never used includes/header.php) --}}
@extends('layouts.print')
@use('App\Support\PrintLocale')
{{-- FTA plan F6: heading, parties and VAT lines of a tax invoice (partials/tax-particulars) --}}
@php($tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty ?? null, $rowbranch ?? null))
@php($fta = \App\Support\TaxInvoice::ftaLayout()) {{-- ?format=fta: the FTA tax-invoice print; without it the existing layout --}}
@section('print-document', '1')
@php($showvat = PrintLocale::showVat($rowinvoice->vat))
{{-- Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals print only on an invoice with stones --}}
@php($hasStones = (float) ($rowinvoice->totalstoneweight ?? 0) > 0 || collect($rows ?? [])->contains(fn ($r) => (float) ($r['details']->stone_weight ?? 0) > 0))

@section('title'){{ $rowparty->party_name ?? '' }}@if ($rowinvoice->branch != 2) {{ pt('Invoice #:id', ['id' => $rowinvoice->id]) }}@endif @endsection
@section('body-class', '')

@push('head')
<style>
    body {
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        background-color: white;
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
        margin: 0 !important;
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
            background: white;
            page-break-after: always;
        }
        .no-print, .no-print *
        {
        display: none !important;
        }
        a[href]:after { content: none !important; }
        img[src]:after { content: none !important; }
        input,
            textarea {
                border: none !important;
                box-shadow: none !important;
                outline: none !important;
            }
    }

    .column {
        float: inline-start;
    }

    .columntype {
        float: inline-start;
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
{{-- jQuery is already loaded by partials.cdns (with the CSRF ajaxSetup) --}}
@endpush

@section('content')

    <div class="book">

    <div class="page">

    <div class="controls no-print">
        <button  style="float:inline-start;background-color:#DBD8D6" onclick=location.href='{{ url('/viewinvoices') }}' ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        @include('print.partials.format-switch', ['ftaKind' => 'invoice', 'classic' => true])
        <br><br>
    </div>


    @if ($rowinvoice->branch != 2)

                <div class="row">

                <div class="column" style="width:32%">

                <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" >

                </div>

                @if (file_exists(public_path('assets/logo/'.$widelogoarpicid.'.png')))

                <div class="columntype">

                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        {{ $tax->printTitleAr() }}
                    </div>@endif

                    <div>{{ pt($tax->printTitle()) }}</div>

                </div>

                <div class="column" style="width:32%">

                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" >

                </div>

                @else

                <div class="columntype" style="width:64%;">

                @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        {{ $tax->printTitleAr() }}
                    </div>@endif

                    <div>{{ pt($tax->printTitle()) }}</div>


                </div>

                @endif


                </div>

                <hr>
                <br>






        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%" cellpadding="5%">

            <span >
                <b>{{ pt('Bill To') }}</b>
            </span>

            <hr style="width:95%">
            <div >
                <span >{{ $rowparty->party_name ?? '' }}<br></span>
                <span >{{ $rowparty->contact_number ?? '' }}<br></span>

                <span >@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>

                <span >@if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br>@endif</span>
            </div>


            </div>

            <div class="column" style="margin-inline-start:12%;">

                <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>{{ pt('Invoice #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Invoice Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
                <br>
                <br>
                @if (PrintLocale::vat())<i class="fa fa-folder-open" aria-hidden="true"></i> | <b>{{ pt('TRN') }}</b> : {{ $trn }}

                <br>
                <br>
                @endif<i class="fa fa-user" aria-hidden="true"></i> | <b>{{ pt('Salesman') }}</b> : {{ fetchsalesmanname($rowinvoice->salesman ?? null) }}


            </div>

        </div>

        <br>



            <table >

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

                @php($count = 0)
                @php($totalrow = 0)

                @foreach ($rows as $row)
                    @php($rowinvoicedetails = $row['details'])
                    @php($count++)
                    @if ($row['blank'])
                            <tr>
                            <td style="text-align:center">{{ $row['quantity'] }}</td>
                            <td style="text-align:center">{{ $rowinvoicedetails->description }}</td>
                            <td style="text-align:center">-</td>
                            <td style="text-align:center">-</td>
                            @if ($hasStones)
                            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_weight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_value ?? 0), (int) $amount_accuracy) }}</td>
                            @endif
                            <td style="text-align:center">{{ number_format((float) $rowinvoicedetails->total, (int) $amount_accuracy) }}</td>
                            </tr>
                    @else
                            <tr>
                            <td style="text-align:center">{{ $rowinvoicedetails->quantity }}</td>
                            <td style="text-align:center">{{ $rowinvoicedetails->description }}</td>
                            <td style="text-align:center">{{ $row['item']->karat ?? '' }}{{ pt('K') }}</td>
                            <td style="text-align:center">{{ number_format((float) $row['gweight'], (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            @if ($hasStones)
                            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_weight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_value ?? 0), (int) $amount_accuracy) }}</td>
                            @endif
                            <td style="text-align:center">{{ number_format((float) $rowinvoicedetails->total, (int) $amount_accuracy) }}</td>
                            </tr>
                    @endif
                @endforeach

                @while ($count <= $totalrow)
                    @php($count++)
                        <tr>
                        <td >&nbsp;</td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        @if ($hasStones)
                        <td ></td>
                        <td ></td>
                        @endif
                        </tr>
                @endwhile

                        <tr style="border:0px">
                        <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ ($showvat ? 4 : 2) + ($hasStones ? 2 : 0) }}" style="border:0px;width:60%;padding:2%;font-size:14px;line-height: 15px;">
                        <li>{{ pt('The original sale invoice is required for any exchange/refund.') }}</li>
                        <li>{{ pt('Jewelery can be exchanged within 7 days of purchase if in good condition and without signs of use.') }}</li>
                        <li>{{ pt('Within 7 days, a refund can be given if the jewelery has an evident manufacturing defect and is not repairable.') }}</li>
                        <li>{{ pt('Customized jewelery cannot be returned or exchanged.') }}</li>
                        <li>{{ pt('Nose pins and tops are non-exchangeable due to hygiene reasons.') }}</li>






                        </td>

                        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Weight') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $totalgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

                        </tr>

                        @if ($hasStones)
                        <tr style="border:0px">
                        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Wt') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
                        </tr>

                        <tr style="border:0px">
                        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Value') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                        </tr>
                        @endif

                        @if ($showvat)<tr style="border:0px">
                        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Subtotal') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->subtotal, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>


                        </tr>

                        <tr style="border:0px">
                        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('TAX') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->vat, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                        </tr>@endif

                        <tr style="border:0px">




                        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Total') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                        </tr>



            </table>

            </br>



            @if ($fta) @include('print.partials.tax-particulars') @endif




            <table>
                    <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:16%"><strong>{{ pt('Memo') }} </strong></td>
                                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>

                    </tr>

                </table>

                </br>



                </br>
        <hr >

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}</br>@endif
            @if (($rowbranch->landline_number ?? '') != '')  <i class='fas fa-phone-alt'></i>  : {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')</br>&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
        </div>

    @else

            <style>
                 body {

        font: 15pt "Arial";
    }
            </style>

        </br>
        </br>
        </br>
        </br>

        <div class="row">

<div class="column" style="width:32%">


</div>




</div>

<br>






<div class="row">

<div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%" cellpadding="5%">

<span >
<b>{{ pt('Bill To') }}</b>
</span>

<hr style="width:95%">
<div >
<span >{{ $rowparty->party_name ?? '' }}<br></span>
<span >{{ $rowparty->contact_number ?? '' }}<br></span>

<span >@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>

<span >@if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br>@endif</span>
</div>


</div>

<div class="column" style="margin-inline-start:12%;">

<i class="fa fa-list-ol" aria-hidden="true"></i> | <b> #</b> : {{ $rowinvoice->id }}
<br>
<br>
<i class="fa fa-calendar" aria-hidden="true"></i> | <b> {{ pt('Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
<br>
<br>



</div>

</div>

<br>



<table >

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

@php($count = 0)
@php($totalrow = 0)

@foreach ($rows as $row)
    @php($rowinvoicedetails = $row['details'])
    @php($count++)
    @if ($row['blank'])
            <tr>
            <td style="text-align:center">{{ $row['quantity'] }}</td>
            <td style="text-align:center">{{ $rowinvoicedetails->description }}</td>
            <td style="text-align:center">-</td>
            <td style="text-align:center">-</td>
            @if ($hasStones)
            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_weight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_value ?? 0), (int) $amount_accuracy) }}</td>
            @endif
            <td style="text-align:center">{{ number_format((float) $rowinvoicedetails->total, (int) $amount_accuracy) }}</td>
            </tr>
    @else
            <tr>
            <td style="text-align:center">{{ $rowinvoicedetails->quantity }}</td>
            <td style="text-align:center">{{ $rowinvoicedetails->description }}</td>
            <td style="text-align:center">{{ $row['item']->karat ?? '' }}{{ pt('K') }}</td>
            <td style="text-align:center">{{ number_format((float) $row['gweight'], (int) $weight_accuracy) }} {{ pt('g') }}</td>
            @if ($hasStones)
            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_weight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
            <td style="text-align:center">{{ number_format((float) ($rowinvoicedetails->stone_value ?? 0), (int) $amount_accuracy) }}</td>
            @endif
            <td style="text-align:center">{{ number_format((float) $rowinvoicedetails->total, (int) $amount_accuracy) }}</td>
            </tr>
    @endif
@endforeach

@while ($count <= $totalrow)
    @php($count++)
        <tr>
        <td >&nbsp;</td>
        <td ></td>
        <td ></td>
        <td ></td>
        <td ></td>
        @if ($hasStones)
        <td ></td>
        <td ></td>
        @endif
        </tr>
@endwhile

        <tr style="border:0px">
        <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ $hasStones ? 6 : 4 }}" style="border:0px;width:60%;padding:2%;font-size:14px;line-height: 15px;">





        </td>

        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Weight') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $totalgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

        </tr>

        @if ($hasStones)
        <tr style="border:0px">
        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Wt') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
        </tr>

        <tr style="border:0px">
        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Value') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
        </tr>
        @endif



        <tr style="border:0px">




        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Total') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

        </tr>



</table>

</br>



@if ($fta) @include('print.partials.tax-particulars') @endif




<table>
    <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:16%"><strong>{{ pt('Memo') }} </strong></td>
                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>

    </tr>

</table>

</br>



</br>

<div class="row" style="text-align:center;">
@if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}</br>@endif
@if (($rowbranch->landline_number ?? '') != '')  <i class='fas fa-phone-alt'></i>  : {{ $rowbranch->landline_number }}@endif
@if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif
@if (($rowbranch->email ?? '') != '')</br>&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
</div>

    @endif






    </div>

    {{-- A hedged invoice: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection

{{-- Legacy invoice2.php saved the memo through ajax/ajaxupdateinvoicememo.php --}}
@include('partials.memo-autosave')
