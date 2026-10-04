{{-- Port of invoice.php (stand-alone print page: extends layouts.print, no header.php) --}}
@extends('layouts.print')
@use('App\Support\PrintLocale')
@section('print-document', '1')
@php($showvat = PrintLocale::showVat($rowinvoice->vat))

@section('title'){{ $rowparty->party_name ?? '' }}@if ($rowinvoice->branch != 2) {{ pt('Invoice #:id', ['id' => $rowinvoice->id]) }}@endif
@endsection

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
    .no-border {
  border: none !important;
}

    /* The legacy page loaded only Font Awesome + jQuery; layouts.print also loads
       Bootstrap/AdminLTE, whose flex ".row" and content-box "hr" would change the
       float-based layout below. Restore the legacy rendering. */
    .row { display: block; margin-inline-start: 0; margin-inline-end: 0; }
    hr { box-sizing: border-box; }
</style>
@endpush

@section('content')
    <div class="book">

    <div class="page">

    <div class="controls no-print">
        <button  style="float:inline-start;background-color:#DBD8D6" onclick="location.href='{{ url('/viewinvoices') }}'" ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <button type="button" id="stampbtn" style="height:35px;float:inline-end;margin-inline-end:20px"><b>STAMP</b></button>
        <button type="button"  style="height:35px;float:inline-end;margin-inline-end:20px" onclick="location.href='{{ url('/invoice') }}?id={{ $id }}&to=1'"><b>T</b></button>


        <br><br>
    </div>


    @if (true)

                <div class="row">

                <div class="column" style="width:32%">

                <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" >

                </div>

                @if ($arlogoexists)

                <div class="columntype">

                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        فاتورة ضريبية
                    </div>@endif

                    <div>{{ pt(PrintLocale::vat() ? 'Tax Invoice' : 'Invoice') }}</div>

                </div>

                <div class="column" style="width:32%">

                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" >

                </div>



                @else

                <div class="columntype" style="width:64%;">

                @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        فاتورة ضريبية
                    </div>@endif

                    <div>{{ pt(PrintLocale::vat() ? 'Tax Invoice' : 'Invoice') }}</div>


                </div>




                @endif


                </div>

                <hr style=";z-index:1000;">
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

                <span >@if (PrintLocale::vat() && ($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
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
                @endif<i class="fa fa-user" aria-hidden="true"></i> | <b>{{ pt('Salesman') }}</b> : {{ fetchusername($rowinvoice->salesman ?? null) }}


            </div>

        </div>

        <br>



            <table >

                <tr style="background-color:Gainsboro">
                <td style="text-align:center"><strong>{{ pt('Quantity') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Description') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Karat') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Weight') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Total Value') }}</strong></td>
                </tr>

                @foreach ($rows as $r)
                    @if ($r['noweight'])
                            <tr>
                            <td style="text-align:center">{{ $r['quantity'] }}</td>
                            <td style="text-align:center">{{ $r['description'] }}</td>
                            <td style="text-align:center">-</td>
                            <td style="text-align:center">-</td>
                            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
                            </tr>
                    @else
                            <tr>
                            <td style="text-align:center">{{ $r['quantity'] }}</td>
                            <td style="text-align:center">{{ $r['description'] }}</td>
                            <td style="text-align:center">{{ $r['karat'] }}{{ pt('K') }}</td>
                            <td style="text-align:center">{{ number_format((float) $r['gweight'], (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
                            </tr>
                    @endif
                @endforeach

                @for ($f = 0; $f < $fillerrows; $f++)
                        <tr>
                        <td >&nbsp;</td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        <td ></td>
                        </tr>
                @endfor

                        <tr style="border-inline-start:0">
                        <td colspan="3" rowspan="{{ $showvat ? 4 : 2 }}" style="width:60%;font-size:14px;line-height: 15px; border-inline-start:0;border-bottom:0">
                            <!--
                        <li>The original sale invoice is required for any exchange/refund.</li>
                        <li>Jewelery can be exchanged within 7 days of purchase if in good condition and without signs of use.</li>
                        <li>Within 7 days, a refund can be given if the jewelery has an evident manufacturing defect and is not repairable.</li>
                        <li>Customized jewelery cannot be returned or exchanged.</li>
                        <li>Nose pins and tops are non-exchangeable due to hygiene reasons.</li>
                            -->






                        </td>

                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Weight') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $totalgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

                        </tr>

                        @if ($showvat)<tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Subtotal') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">@if (false){{ number_format((float) $rowinvoice->total / 1.05, (int) $amount_accuracy) }}@else{{ number_format((float) $rowinvoice->subtotal, (int) $amount_accuracy) }}@endif {{ fetchcurrencyabb($rowinvoice->currency) }}</td>


                        </tr>

                        <tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('VAT') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">@if (false){{ number_format((float) $rowinvoice->total - ((float) $rowinvoice->total / 1.05), (int) $amount_accuracy) }}@else{{ number_format((float) $rowinvoice->vat, (int) $amount_accuracy) }}@endif {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                        </tr>@endif

                        <tr style="border:0px">




                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Total') }} </strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

                        </tr>



            </table>


            <div id="stamp" style="opacity:20;margin-top:-165px;margin-bottom:40px;margin-inline-start:150px"><img src="{{ asset('assets/'.$stamppath.'.png') }}" style="width: 35%;"></div>


            <table >
                    <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Memo') }} </strong></td>
                                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>

                    </tr>

                </table>


                <table style="border:0px;">
                    <tr style="border:0px;">





                    <td style="border:0px;padding:5px;line-height:1.8;width:40%" wh>{{ pt('Thank you for shopping at :company. We appreciate your trust in us and hope to see you again.', ['company' => $company_name]) }}</td>
                    <td style="border:0px;width:25%"></td>
                    <td style="border:0px;text-align:end;line-height:1.8;">
                    @if (PrintLocale::arabic())شكرًا لتسوقكم في مجوهرات الوحدة ذ.م.م. نقدر ثقتكم بنا ونتطلع لرؤيتكم مرة أخرى@endif                    </td>




                </table>

</br>
</br>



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


                        </table>

</br>
</br>


        <hr >

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}</br>@endif
            @if (($rowbranch->landline_number ?? '') != '')@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
            @if (($website ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fa fa-globe'></i>  : {{ $website }}@endif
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

<span >@if (PrintLocale::vat() && ($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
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
<td style="text-align:center"><strong>{{ pt('Total Value') }}</strong></td>
</tr>

@foreach ($rows as $r)
    @if ($r['noweight'])
            <tr>
            <td style="text-align:center">{{ $r['quantity'] }}</td>
            <td style="text-align:center">{{ $r['description'] }}</td>
            <td style="text-align:center">-</td>
            <td style="text-align:center">-</td>
            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
            </tr>
    @else
            <tr>
            <td style="text-align:center">{{ $r['quantity'] }}</td>
            <td style="text-align:center">{{ $r['description'] }}</td>
            <td style="text-align:center">{{ $r['karat'] }}{{ pt('K') }}</td>
            <td style="text-align:center">{{ number_format((float) $r['gweight'], (int) $weight_accuracy) }} {{ pt('g') }}</td>
            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
            </tr>
    @endif
@endforeach

@for ($f = 0; $f < $fillerrows; $f++)
        <tr>
        <td >&nbsp;</td>
        <td ></td>
        <td ></td>
        <td ></td>
        <td ></td>
        </tr>
@endfor

        <tr style="border:0px">
        <td colspan="3" rowspan="4" style="border:0px;width:60%;padding:2%;font-size:14px;line-height: 15px;">





        </td>

        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Weight') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $totalgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

        </tr>



        <tr style="border:0px">




        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Total') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

        </tr>



</table>

</br>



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
@if (($rowbranch->landline_number ?? '') != '')@endif
@if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif
@if (($rowbranch->email ?? '') != '')</br>&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
</div>

    @endif






    </div>

    </div>



    {{-- Legacy invoice.php opened a second <body> here (browsers merge it into the first): the KYC page. --}}

    <div class="book">

    <div class="page">




    @if (true)

                <div class="row">

                <div class="column" style="width:32%">

                <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" >

                </div>

                @if ($arlogoexists)

                <div class="columntype">

                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        فاتورة ضريبية
                    </div>@endif

                    <div>{{ pt(PrintLocale::vat() ? 'Tax Invoice' : 'Invoice') }}</div>

                </div>

                <div class="column" style="width:32%">

                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" >

                </div>



                @else

                <div class="columntype" style="width:64%;">



                    <div>{{ pt('KYC') }}</div>


                </div>




                @endif


                </div>

                <hr style="z-index:1000;">
                <br>






            <table >
                    <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Name') }} </strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->party_name ?? '' }}</td>

                    </tr>

                       <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Contact') }} </strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->contact_number ?? '' }}</td>

                    </tr>

                       <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Email') }} </strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->email ?? '' }}</td>

                    </tr>

                     <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Date of Birth') }} </strong></td>
                                <td style="border-inline-start:0px">{{ PrintLocale::rtl() && ($rowparty->birthday ?? '') != '' ? pdate($rowparty->birthday) : ($rowparty->birthday ?? '') }}</td>

                    </tr>

                      <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Place of Birth') }} </strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->placeofbirth ?? '' }}</td>

                    </tr>

                      <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Passport / ID #') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->pid ?? '' }}</td>

                    </tr>

                      <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Resedential Status') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->resedentialstatus ?? '')) }}</td>

                    </tr>

                     <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Address') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->address ?? '' }}</td>

                    </tr>


                     <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Source of Fund/Wealth') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->sourceoffund ?? '')) }}</td>

                    </tr>

                      <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Political Connection') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->politicalconnection ?? '')) }}</td>

                    </tr>

                       <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Employment Status') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->employmentstatus ?? '')) }}</td>

                    </tr>

                      <tr style="border:0px; text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Employment Details') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->employmentdetails ?? '' }}</td>

                    </tr>

                </table>

            </br>
            </br>


            </br>

                  <table style="border:0px;">
                    <tr style="border:0px;">





                    <td style="border:0px;padding:5px;line-height:1.8;width:100%; text-align:center" wh><strong><font size="+1">{{ pt('Decleration') }}</font></strong></br>{{ pt('I hereby declare that the information given above is true and accurate and the date of writing.') }}


</td>
</tr>


                </table>

                    </br>
            </br>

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
</br>


            </br>







        <hr >

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}</br>@endif
            @if (($rowbranch->landline_number ?? '') != '')@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}@endif
            @if (($website ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fa fa-globe'></i>  : {{ $website }}@endif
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

<span >@if (PrintLocale::vat() && ($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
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
<td style="text-align:center"><strong>{{ pt('Total Value') }}</strong></td>
</tr>

@foreach ($rows as $r)
    @if ($r['noweight'])
            <tr>
            <td style="text-align:center">{{ $r['quantity'] }}</td>
            <td style="text-align:center">{{ $r['description'] }}</td>
            <td style="text-align:center">-</td>
            <td style="text-align:center">-</td>
            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
            </tr>
    @else
            <tr>
            <td style="text-align:center">{{ $r['quantity'] }}</td>
            <td style="text-align:center">{{ $r['description'] }}</td>
            <td style="text-align:center">{{ $r['karat'] }}{{ pt('K') }}</td>
            <td style="text-align:center">{{ number_format((float) $r['gweight'], (int) $weight_accuracy) }} {{ pt('g') }}</td>
            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
            </tr>
    @endif
@endforeach

@for ($f = 0; $f < $fillerrows; $f++)
        <tr>
        <td >&nbsp;</td>
        <td ></td>
        <td ></td>
        <td ></td>
        <td ></td>
        </tr>
@endfor

        <tr style="border:0px">
        <td colspan="3" rowspan="4" style="border:0px;width:60%;padding:2%;font-size:14px;line-height: 15px;">





        </td>

        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Weight') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $totalgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

        </tr>



        <tr style="border:0px">




        <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Total') }} </strong></td>
        <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>

        </tr>



</table>

</br>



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

    </div>
@endsection

@push('scripts')
<script>
$(document).ready (function (){

    $('#stamp').hide();

    $("#stampbtn").click(function(){
    $('#stamp').toggle();
  });




$('.memoinvoice').on('change keyup', function() {


          $.ajax({
          url:"{{ url('/ajax/ajaxupdateinvoicememo') }}",
          method:"POST",
          data:{
              memo:$(this).val(), id:$(this).attr("id")
          }
        });
      });



});
</script>
@endpush
