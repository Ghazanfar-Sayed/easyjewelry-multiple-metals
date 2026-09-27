{{-- /admin/print/invoice/{id} — print view of the legacy invoice.php (tax invoice + KYC page).

     The legacy file wrapped both pages in `if(true){ ... }else{ ... }`; the else
     branch is unreachable dead code and is therefore not reproduced. Icons are
     dropped (the legacy Font Awesome kit came from a CDN, which is not allowed
     here) — every label and figure is unchanged. --}}
@extends('print.layout')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $companytrn = cfg('trn');
    $companywebsite = cfg('website');
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($rowinvoice->currency);
@endphp

@section('title'){{ $rowparty->party_name ?? '' }}@if ($rowinvoice->branch != 2) Invoice #{{ $rowinvoice->id }}@endif
@endsection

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

    @page { margin: 0 !important; }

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
        a[href]:after { content: none !important; }
        img[src]:after { content: none !important; }
        input, textarea {
            border: none !important;
            box-shadow: none !important;
            outline: none !important;
        }
    }

    .column { float: left; }

    .columntype {
        float: left;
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
        width: 100%;
        border-collapse: collapse;
    }
    tr {
        line-height: 40px;
        border: 2px solid black;
        border-radius: 20px;
    }
    td { border: 2px solid black; }
    .no-border { border: none !important; }
</style>
@endpush

@push('toolbar')
    <button type="button" id="stampbtn">STAMP</button>
    <a href="{{ url('/admin/print/invoice/'.$id).'?to=1' }}">T</a>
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
                    <div style="font-family:'XB Riyaz'">فاتورة ضريبية</div>
                    <div>Tax Invoice</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype" style="width:64%;">
                    <div style="font-family:'XB Riyaz'">فاتورة ضريبية</div>
                    <div>Tax Invoice</div>
                </div>

            @endif

        </div>

        <hr style=";z-index:1000;">
        <br>

        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%">

                <span><b>Bill To</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-left:12%;">

                | <b>Invoice #</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                | <b>Invoice Date</b> : {{ date('d/M/Y', strtotime($rowinvoice->date)) }}
                <br>
                <br>
                | <b>TRN</b> : {{ $companytrn }}
                <br>
                <br>
                | <b>Salesman</b> : {{ fetchusername($rowinvoice->salesman ?? null) }}

            </div>

        </div>

        <br>

        <table>

            <tr style="background-color:Gainsboro">
                <td style="text-align:center"><strong>Quantity</strong></td>
                <td style="text-align:center"><strong>Description</strong></td>
                <td style="text-align:center"><strong>Karat</strong></td>
                <td style="text-align:center"><strong>Weight</strong></td>
                <td style="text-align:center"><strong>Total Value</strong></td>
            </tr>

            @foreach ($rows as $r)
                @if ($r['noweight'])
                    <tr>
                        <td style="text-align:center">{{ $r['quantity'] }}</td>
                        <td style="text-align:center">{{ $r['description'] }}</td>
                        <td style="text-align:center">-</td>
                        <td style="text-align:center">-</td>
                        <td style="text-align:center">{{ number_format((float) $r['total'], $amountaccuracy) }}</td>
                    </tr>
                @else
                    <tr>
                        <td style="text-align:center">{{ $r['quantity'] }}</td>
                        <td style="text-align:center">{{ $r['description'] }}</td>
                        <td style="text-align:center">{{ $r['karat'] }}K</td>
                        <td style="text-align:center">{{ number_format((float) $r['gweight'], $weightaccuracy) }} g</td>
                        <td style="text-align:center">{{ number_format((float) $r['total'], $amountaccuracy) }}</td>
                    </tr>
                @endif
            @endforeach

            @for ($f = 0; $f < $fillerrows; $f++)
                <tr>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor

            <tr style="border-left:0">
                <td colspan="3" rowspan="4" style="width:60%;font-size:14px;line-height: 15px; border-left:0;border-bottom:0"></td>

                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>Weight </strong></td>
                <td colspan="2" style="border-left:0px;padding-left:10px">{{ number_format((float) $totalgweight, $weightaccuracy) }} g</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>Subtotal </strong></td>
                <td colspan="2" style="border-left:0px;padding-left:10px">{{ number_format((float) $rowinvoice->subtotal, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>VAT </strong></td>
                <td colspan="2" style="border-left:0px;padding-left:10px">{{ number_format((float) $rowinvoice->vat, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>Total </strong></td>
                <td colspan="2" style="border-left:0px;padding-left:10px">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

        </table>

        <div id="stamp" style="display:none;opacity:20;margin-top:-165px;margin-bottom:40px;margin-left:150px"><img src="{{ asset('assets/'.$stamppath.'.png') }}" style="width: 35%;"></div>

        <table>
            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Memo </strong></td>
                <td style="border-left:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>
            </tr>
        </table>

        <table style="border:0px;">
            <tr style="border:0px;">
                <td style="border:0px;padding:5px;line-height:1.8;width:40%">Thank you for shopping at Al Wahdah Jewellers. We appreciate your trust in us and hope to see you again.</td>
                <td style="border:0px;width:25%"></td>
                <td style="border:0px;text-align:right;line-height:1.8;">شكرًا لتسوقكم في مجوهرات الوحدة ذ.م.م. نقدر ثقتكم بنا ونتطلع لرؤيتكم مرة أخرى</td>
            </tr>
        </table>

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

        <br>
        <br>

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
            @if (($companywebsite ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $companywebsite }}@endif
        </div>

    </div>

    </div>

    {{-- Legacy invoice.php opened a second <body> here (browsers merge it): the KYC page. --}}

    <div class="book">

    <div class="page">

        <div class="row">

            <div class="column" style="width:32%">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogoexists)

                <div class="columntype">
                    <div style="font-family:'XB Riyaz'">فاتورة ضريبية</div>
                    <div>Tax Invoice</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype" style="width:64%;">
                    <div>KYC</div>
                </div>

            @endif

        </div>

        <hr style="z-index:1000;">
        <br>

        <table>
            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Name </strong></td>
                <td style="border-left:0px">{{ $rowparty->party_name ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Contact </strong></td>
                <td style="border-left:0px">{{ $rowparty->contact_number ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Email </strong></td>
                <td style="border-left:0px">{{ $rowparty->email ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Date of Birth </strong></td>
                <td style="border-left:0px">{{ $rowparty->birthday ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Place of Birth </strong></td>
                <td style="border-left:0px">{{ $rowparty->placeofbirth ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Passport / ID #</strong></td>
                <td style="border-left:0px">{{ $rowparty->pid ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Resedential Status</strong></td>
                <td style="border-left:0px">{{ $rowparty->resedentialstatus ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Address</strong></td>
                <td style="border-left:0px">{{ $rowparty->address ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Source of Fund/Wealth</strong></td>
                <td style="border-left:0px">{{ $rowparty->sourceoffund ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Political Connection</strong></td>
                <td style="border-left:0px">{{ $rowparty->politicalconnection ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Employment Status</strong></td>
                <td style="border-left:0px">{{ $rowparty->employmentstatus ?? '' }}</td>
            </tr>

            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>Employment Details</strong></td>
                <td style="border-left:0px">{{ $rowparty->employmentdetails ?? '' }}</td>
            </tr>
        </table>

        <br>
        <br>
        <br>

        <table style="border:0px;">
            <tr style="border:0px;">
                <td style="border:0px;padding:5px;line-height:1.8;width:100%; text-align:center"><strong><span style="font-size:larger">Decleration</span></strong><br>I hereby declare that the information given above is true and accurate and the date of writing.</td>
            </tr>
        </table>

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

        <br>
        <br>

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
            @if (($companywebsite ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $companywebsite }}@endif
        </div>

    </div>

    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn').addEventListener('click', function () {
        var stamp = document.getElementById('stamp');
        stamp.style.display = (stamp.style.display === 'none') ? '' : 'none';
    });

    // Legacy invoice.php saved the memo through ajax/ajaxupdateinvoicememo.php
    document.querySelectorAll('.memoinvoice').forEach(function (input) {
        var save = function () {
            var body = new URLSearchParams();
            body.append('_token', '{{ csrf_token() }}');
            body.append('id', input.getAttribute('id'));
            body.append('memo', input.value);
            fetch('{{ url('/ajax/ajaxupdateinvoicememo') }}', { method: 'POST', body: body });
        };
        input.addEventListener('change', save);
        input.addEventListener('keyup', save);
    });
</script>
@endpush
