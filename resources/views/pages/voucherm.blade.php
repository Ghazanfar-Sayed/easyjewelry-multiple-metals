{{-- Port of voucherm.php (stand-alone print page) --}}
@extends('layouts.print')
@use('App\Support\PrintLocale')
@section('print-document', '1')

@section('title', $prefix.$rowtransaction->id)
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
        width: 29%;
        text-align:center;
    	font-size:20px;
    	font-weight:bold;
        margin-top:30px;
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
        width:100%;
        border-collapse: collapse;
        text-align:center;
        line-height:20px;
    }
    td{
        border-inline-start : 2px solid black;
    }


</style>
@endpush

@section('content')



    <div class="book">





    <div class="page">

    <div class="controls no-print">
        <button  style="float:inline-start;background-color:#DBD8D6" onclick=location.href='{{ url('/viewtransactionsm') }}' ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <button type="button" id="stampbtn" style="height:35px;float:inline-end;margin-inline-end:20px"><b>STAMP</b></button>

        <br><br>
    </div>


     <div class="row">

                <div class="column" style="width:60%">

<img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="50%" >
                </div>

                <div class="columntype" >

                @if ((int) $rowtransaction->type == 2)

                    @if (PrintLocale::arabic())
                    <div style="font-family:'XB Riyaz'">
                    سند قبض
                    </div>
                    @endif

		            <div>{{ pt('Receipt Voucher') }}</div>


                @elseif ((int) $rowtransaction->type == 1)


                    @if (PrintLocale::arabic())
                    <div style="font-family:'XB Riyaz'">
                    سند صرف
                    </div>
                    @endif

		            <div>{{ pt('Payment Voucher') }}</div>


                @endif

                </div>



        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 2px solid black;border-radius:2%;height:13%;padding:1%" cellpadding="5%">

            <span >
                <b>{{ pt('Account') }}</b>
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


                <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>{{ pt('Transaction #') }}</b> : {{ $prefix }}{{ $rowtransaction->id }}
                <br>
                <br>
                <br>
                   <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>{{ pt('Transaction Type') }}</b> : {{ pt($typetext) }}
                <br>
                <br>
                <br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Transaction Date') }}</b> : {{ pdate($rowtransaction->date, 'd/M/Y') }}
                <br>
                <br>
                <br>
                <i class="fa fa-user" aria-hidden="true"></i> | <b>{{ pt('Creator') }}</b> : {{ fetchusername($rowtransaction->creator) }}


            </div>

        </div>

        <br>
         <div style="text-align: center;">
            <i class="fa fa-graph" aria-hidden="true"></i> | <span ><font size="-1"> <strong> {{ pt('Gold Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;$ {{ number_format((float) $rowtransaction->metalozrate, (int) $amount_accuracy) }}/{{ pt('Oz') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; AED {{ number_format((float) $rowtransaction->metalgrate / (float) $usd_aed_rate, (int) $amount_accuracy) }}/{{ pt('g') }}</font> </strong></span>
        </div>
        <br>

       <table>

        <thead>
            <tr>
            <th>{{ pt('Description') }}</td>
            <th>{{ pt('Gross Weight') }}</td>
            <th>{{ pt('Pure Weight') }}</td>
            <th>{{ pt('Value') }}</td>


            </tr>
        </thead>

        <tbody>

        @foreach ($details as $row)
            @php($rowtransactiondetail1 = $row['detail'])

                        <tr style="border: 1px solid black" >
                        <td>{{ $row['description'] }} </td>

                        <td>{{ number_format((float) $rowtransactiondetail1->gweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>




                        <td>{{ number_format((float) $rowtransactiondetail1->pweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>




                        <td>{{ number_format((float) $rowtransactiondetail1->pweight * (float) $rowtransaction->metalgrate, (int) $amount_accuracy) }} AED</td>




                    </tr>

        @endforeach






        </table>



         <br>
        <br>
        <br>
        <br>
        <br>
        <br>




        <table>



                        <tr style="border-bottom: 1px solid black" >
                        <td width="30%"><strong >{{ pt('Gross Amount') }}</strong></td>
                        <td>{{ number_format($tgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

                        </tr>

                        <tr style="border-bottom: 1px solid black">
                        <td width="30%"><strong>{{ pt('Gross Amount in Words') }}</strong></td>
                        <td>{{ $tgweightinwords }} {{ pt('g') }}</td>

                        </tr>

                        <tr style="border-bottom: 1px solid black">
                        <td width="30%"><strong >{{ pt('Pure Amount') }}</strong></td>
                        <td>{{ number_format($tpweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>

                        </tr>

                         <tr style="border-bottom: 1px solid black">
                        <td width="30%"><strong>{{ pt('Pure Amount in Words') }}</strong></td>
                        <td>{{ $tpweightinwords }} {{ pt('g') }}</td>

                        </tr>

                         <tr style="border-bottom: 1px solid black">
                        <td width="30%"><strong >{{ pt('Value') }}</strong></td>
                        <td>{{ number_format($tpweight * (float) $rowtransaction->metalgrate, (int) $amount_accuracy) }} AED</td>

                        </tr>

                        <tr style="border:0px">
                        <td width="30%"><strong>{{ pt('Value in Words') }}</strong></td>
                        <td>{{ $valueinwords }} AED</td>

                        </tr>


                    </tr>






        </table>
        <br>
        <br>
        <br>

                    <div id="stamp" style="opacity:20;margin-top:-50px;margin-bottom:-50px;margin-inline-start:150px"><img src="{{ asset('assets/'.$stamppath.'.png') }}" style="width: 35%;"></div>








        <div class="row">


          <div class="column" style="width:50%">
                <b>{{ pt('Customer Signature: _________________________________') }}</b>
            </div>

            <div class="column" style="width:50%">
                <b>{{ pt('Authorised Signatory: _________________________________') }}</b>
            </div>

        </div>

        </br>
                    </br>
                    </br>
                    </br>
                    </br>
                    </br>

        <hr>

<div class="row" style="text-align:center">
    @if (($rowbranch->address ?? '') != '')
     <i class='fas fa-map-marked-alt'></i>  : {{ $rowbranch->address }}<br><br>
    @endif
    @if (($rowbranch->landline_number ?? '') != '')
       <i class='fas fa-phone-alt'></i>  : {{ $rowbranch->landline_number }}
    @endif
    @if (($rowbranch->mobile_number ?? '') != '')
       <i class='fas fa-mobile'></i>  : {{ $rowbranch->mobile_number }}
    @endif
    @if (($rowbranch->email ?? '') != '')
      <i class='fas fa-envelope'></i>  : {{ $rowbranch->email }}
    @endif
    @if (PrintLocale::vat() && ($rowbranch->trn ?? '') != '')
      <i class='fas fa-file-signature'></i>  : {{ $rowbranch->trn }}
    @endif
</div>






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

});
</script>
@endpush
