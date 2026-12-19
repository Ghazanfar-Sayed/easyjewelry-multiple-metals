{{-- Port of invoice.php (stand-alone print page: extends layouts.print, no header.php).
     Newer legacy layout: QTY / Amount headings, one stamp image (assets/logo.png, or the stamp uploaded in Settings > General), a "Paid"
     stamp centred between the customer messages, A4 page breaks and the KYC footer pinned
     to the bottom of the second page. The legacy `if(true){…}else{…}` dead branches are gone. --}}
@extends('layouts.print')
@use('App\Support\PrintLocale')
{{-- FTA plan F6: heading, parties and VAT lines of a tax invoice (partials/tax-particulars) --}}
@php($tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty ?? null, $rowbranch ?? null))
@php($fta = \App\Support\TaxInvoice::ftaLayout()) {{-- ?format=fta: the FTA tax-invoice print; without it the existing layout --}}
@section('print-document', '1')
@php($showvat = PrintLocale::showVat($rowinvoice->vat))
{{-- Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals print only on an invoice with stones --}}
@php($hasStones = (float) ($rowinvoice->totalstoneweight ?? 0) > 0 || collect($rows ?? [])->contains(fn ($r) => (float) ($r['details']->stone_weight ?? 0) > 0))
@section('title'){{ $rowparty->party_name ?? '' }}@if ($rowinvoice->branch != 2) {{ pt('Invoice #:id', ['id' => $rowinvoice->id]) }}@endif
@endsection
@section('body-class', '')
@push('head')
<style>
    html,
    body {
        width: 100%;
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
        position: relative;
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
        margin: 0 !important;
    }
    @media print {
        html, body {
            width: 210mm;
            height: 297mm;
        }
        body {
            background: white !important;
        }
        .page {
            margin: 0;
            border: initial;
            border-radius: initial;
            width: 210mm;
            min-height: 297mm;
            box-shadow: initial;
            background: white;
            page-break-after: always;
            break-after: page;
        }
        /* Legacy had ".page:last-child { page-break-after: auto }", but every .page is the only child of
           its .book, so it switched the break off on BOTH pages and the KYC page could start on sheet 1.
           Break explicitly before the KYC page instead (and never after it, so no blank third sheet). */
        .page {
            page-break-after: auto;
            break-after: auto;
        }
        .kyc-page {
            page-break-before: always;
            break-before: page;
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
        #stamp,
        #paidstamp {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        #stamp img,
        #paidstamp img {
            opacity: 1 !important;
            filter: none !important;
        }
        /* The legacy file also had "#paidstamp { visibility: inherit !important; }" here, which
           overrode the Paid button's hidden state and printed the stamp every time. Removed at the
           user's request: the stamp prints only when Paid is toggled on (its cell keeps its place
           either way, because visibility never changes the layout). */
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

    /* STAMP */
    #stamp {
        display: none;
        position: relative;
        margin-top: -165px;
        margin-bottom: 40px;
        margin-inline-start: 150px;
        z-index: 1000;
    }
    #stamp img {
        width: 35%;
        height: auto;
        opacity: 1 !important;
        filter: none !important;
        display: block;
    }

    /* PAID STAMP: always occupies the centre cell, hidden with visibility (not display)
       so showing it never moves the customer messages. */
    #paidstamp {
        position: relative;
        width: 20%;
        height: 58px;
        border: 0 !important;
        padding: 0 !important;
        margin: 0 !important;
        text-align: center;
        vertical-align: middle;
        line-height: 1;
        visibility: hidden;
    }
    #paidstamp img {
        position: absolute;
        width: 120px;
        max-width: 120px;
        height: auto;
        left: 50%;
        top: 50%;
        transform: translate(-50%, -50%);
        margin: 0;
        padding: 0;
        opacity: 1 !important;
        filter: none !important;
        display: block;
    }

    /* CUSTOMER MESSAGE: fixed row height, no space between the memo and the messages */
    .customer-message-table {
        position: relative;
        width: 100%;
        table-layout: fixed;
        border: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .customer-message-row {
        position: relative;
        height: 58px;
        border: 0 !important;
        line-height: 1.6 !important;
    }
    .customer-message-left {
        position: relative;
        width: 40%;
        border: 0 !important;
        padding: 5px 8px;
        vertical-align: middle;
        text-align: start;
        line-height: 1.6;
    }
    .customer-message-center {
        position: relative;
        width: 20%;
        border: 0 !important;
        padding: 0 !important;
        margin: 0 !important;
        vertical-align: middle;
    }
    .customer-message-right {
        position: relative;
        width: 40%;
        border: 0 !important;
        padding: 5px 8px;
        vertical-align: middle;
        text-align: {{ PrintLocale::rtl() ? 'left' : 'right' }};
        line-height: 1.6;
        direction: rtl;
    }

    /* KYC SECOND PAGE: footer pinned to the bottom of the page */
    .kyc-page {
        position: relative;
        min-height: 297mm;
        padding-bottom: 35mm;
    }
    .kyc-footer {
        position: absolute;
        left: 10mm;
        right: 10mm;
        bottom: 8mm;
        width: calc(100% - 20mm);
        text-align: center;
        font-size: 12px;
        line-height: 1.6;
    }
    .kyc-footer hr {
        width: 100%;
        margin-bottom: 10px;
    }
    .kyc-content {
        width: 100%;
    }

    /* The legacy page loaded only Font Awesome + jQuery; layouts.print also loads
       Bootstrap/AdminLTE, whose flex ".row" and content-box "hr" would change the
       float-based layout below. Restore the legacy rendering. */
    .row { display: block; margin-inline-start: 0; margin-inline-end: 0; }
    hr { box-sizing: border-box; }
</style>
@endpush
@section('content')
{{-- ============================== PAGE 1 - INVOICE ============================== --}}
    <div class="book">
    <div class="page">
    <div class="controls no-print">
        <button  style="float:inline-start;background-color:#DBD8D6" onclick="location.href='{{ url('/viewinvoices') }}'" ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <button type="button" id="stampbtn" style="height:35px;float:inline-end;margin-inline-end:20px"><b>STAMP</b></button>
        <button type="button" id="paidbtn" style="height:35px;float:inline-end;margin-inline-end:20px"><b>{{ pt('Paid') }}</b></button>
        {{-- switches to the wholesale sheet of the same invoice (pages/invoicewholesale.blade.php) --}}
        <button type="button" style="height:35px;float:inline-end;margin-inline-end:20px" onclick="location.href='{{ \App\Support\TaxInvoice::keepFormat(url('/invoice?id='.$rowinvoice->id.'&layout=wholesale')) }}'"><b>{{ pt('Wholesale') }}</b></button>
        @include('print.partials.format-switch', ['ftaKind' => 'invoice', 'classic' => true])
        <br><br>
    </div>

                <div class="row">
                <div class="column" style="width:32%">
                <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" style="opacity:1 !important;filter:none !important;">
                </div>
                @if ($arlogoexists)
                <div class="columntype">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        {{ $tax->printTitleAr() }}
                    </div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>
                <div class="column" style="width:32%">
                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" style="opacity:1 !important;filter:none !important;">
                </div>
                @else
                <div class="columntype" style="width:64%">
                @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        {{ $tax->printTitleAr() }}
                    </div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>
                @endif
                </div>
                <hr style="z-index:1000;">
                <br>

        <!-- BILL TO -->
        <div class="row">
            <div class="column" style="width:43%;border:2px solid black;border-radius:2%;height:10%;padding:1%;">
            <span>
                <b>{{ pt('Bill To') }}</b>
            </span>
            <hr style="width:95%">
            <div>
                <span>{{ $rowparty->party_name ?? '' }}<br></span>
                <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                @if (($rowparty->email ?? '') != '')<span>{{ $rowparty->email }}<br></span>@endif
                @if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')<span>@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br></span>@endif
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

        {{-- the gold rate in ounce (and per gram) on every document print; a one-metal non-gold document prints its own metal rate --}}
        <div style="text-align: center;">
            <span style="font-size:small"><strong>@include('print.partials.bill-rate-text', ['rateBill' => $rowinvoice, 'rateAccuracy' => (int) cfg('amount_accuracy')])</strong></span>
        </div>
        <br>

        <!-- ITEM TABLE -->
            <table>
                <tr style="background-color:Gainsboro">
                <td style="text-align:center"><strong>{{ pt('QTY') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Description') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Karat') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Weight') }}</strong></td>
                @if ($hasStones)
                <td style="text-align:center"><strong>{{ pt('Stone Wt') }}</strong></td>
                <td style="text-align:center"><strong>{{ pt('Stone Value') }}</strong></td>
                @endif
                <td style="text-align:center"><strong>{{ pt('Amount') }}</strong></td>
                </tr>
                @foreach ($rows as $r)
                    @if ($r['noweight'])
                            <tr>
                            <td style="text-align:center">{{ $r['quantity'] }}</td>
                            <td style="text-align:center">{{ $r['description'] }}</td>
                            <td style="text-align:center">-</td>
                            <td style="text-align:center">-</td>
                            @if ($hasStones)
                            <td style="text-align:center">{{ number_format((float) ($r['details']->stone_weight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            <td style="text-align:center">{{ number_format((float) ($r['details']->stone_value ?? 0), (int) $amount_accuracy) }}</td>
                            @endif
                            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
                            </tr>
                    @else
                            <tr>
                            <td style="text-align:center">{{ $r['quantity'] }}</td>
                            <td style="text-align:center">{{ $r['description'] }}</td>
                            <td style="text-align:center">@if ($r['karat'] !== null){{ $r['karat'] }}{{ pt('K') }}@endif</td>
                            <td style="text-align:center">{{ number_format((float) $r['gweight'], (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            @if ($hasStones)
                            <td style="text-align:center">{{ number_format((float) ($r['details']->stone_weight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
                            <td style="text-align:center">{{ number_format((float) ($r['details']->stone_value ?? 0), (int) $amount_accuracy) }}</td>
                            @endif
                            <td style="text-align:center">{{ number_format((float) $r['total'], (int) $amount_accuracy) }}</td>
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
                        @if ($hasStones)
                        <td></td>
                        <td></td>
                        @endif
                        </tr>
                @endfor

                        <!-- TOTALS -->
                        <tr style="border-inline-start:0">
                        <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ ($showvat ? 4 : 2) + ($hasStones ? 2 : 0) }}" style="width:60%;font-size:14px;line-height:15px;border-inline-start:0;border-bottom:0">
                        </td>
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Weight') }}</strong></td>
                        <td colspan="2" style="border-inline-start:0;padding-inline-start:10px">{{ number_format((float) $totalgweight, (int) $weight_accuracy) }} {{ pt('g') }}</td>
                        </tr>
                        @if ($hasStones)
                        <tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Stone Wt') }}</strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), (int) $weight_accuracy) }} {{ pt('g') }}</td>
                        </tr>
                        <tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Stone Value') }}</strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                        </tr>
                        @endif
                        @if ($showvat)<tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Subtotal') }}</strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->subtotal, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                        </tr>
                        <tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('VAT') }}</strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->vat, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                        </tr>@endif
                        <tr style="border:0px">
                        <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Total') }}</strong></td>
                        <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->total, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowinvoice->currency) }}</td>
                        </tr>
            </table>

            <!-- STAMP IMAGE -->
            <div id="stamp">
                <img src="{{ stampurl('logo') }}" alt="STAMP">
            </div>

            @if ($fta) @include('print.partials.tax-particulars') @endif


            <!-- MEMO -->
            <table style="margin-bottom:0 !important;border-bottom:0 !important;">
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Memo') }}</strong></td>
                                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>
                    </tr>
            </table>

            <!-- CUSTOMER MESSAGE (no extra space after the memo) -->
            <table class="customer-message-table">
                <tr class="customer-message-row">
                    <td class="customer-message-left">{{ pt('Thank you for shopping at :company. We appreciate your trust in us and hope to see you again.', ['company' => $company_name]) }}</td>
                    <td class="customer-message-center" id="paidstamp"><img src="{{ asset('assets/paid1.png') }}" alt="PAID"></td>
                    <td class="customer-message-right">@if (PrintLocale::arabic())شكرًا لتسوقكم في مجوهرات الوحدة ذ.م.م. نقدر ثقتكم بنا ونتطلع لرؤيتكم مرة أخرى@endif</td>
                </tr>
            </table>

            <br>
            <br>

        <!-- SIGNATURES -->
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

        <br>
        <br>

        <!-- INVOICE FOOTER -->
        <hr>
        <div class="row" style="text-align:center;line-height:1.6;">
            @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i> : {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i> : {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-envelope'></i> : {{ $rowbranch->email }}@endif
            @if (($website ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fa fa-globe'></i> : {{ $website }}@endif
        </div>
    </div>
    </div>

{{-- ============================== PAGE 2 - KYC ============================== --}}
    <div class="book">
    <div class="page kyc-page">

        <div class="kyc-content">

                <div class="row">
                <div class="column" style="width:32%">
                <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="80%" style="opacity:1 !important;filter:none !important;">
                </div>
                @if ($arlogoexists)
                <div class="columntype">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">
                        {{ $tax->printTitleAr() }}
                    </div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>
                <div class="column" style="width:32%">
                    <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%" style="opacity:1 !important;filter:none !important;">
                </div>
                @else
                <div class="columntype" style="width:64%;">
                    <div>{{ pt('KYC') }}</div>
                </div>
                @endif
                </div>
                <hr style="z-index:1000;">
                <br>

            <!-- KYC DETAILS -->
            <table>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Name') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->party_name ?? '' }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Contact') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->contact_number ?? '' }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Email') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->email ?? '' }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Date of Birth') }}</strong></td>
                                <td style="border-inline-start:0px">{{ PrintLocale::rtl() && ($rowparty->birthday ?? '') != '' ? pdate($rowparty->birthday) : ($rowparty->birthday ?? '') }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Place of Birth') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->placeofbirth ?? '' }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Passport / ID #') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->pid ?? '' }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Resedential Status') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->resedentialstatus ?? '')) }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Address') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->address ?? '' }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Source of Fund/Wealth') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->sourceoffund ?? '')) }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Political Connection') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->politicalconnection ?? '')) }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Employment Status') }}</strong></td>
                                <td style="border-inline-start:0px">{{ pt((string) ($rowparty->employmentstatus ?? '')) }}</td>
                    </tr>
                    <tr style="border:0px;text-align:center;line-height:2">
                                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Employment Details') }}</strong></td>
                                <td style="border-inline-start:0px">{{ $rowparty->employmentdetails ?? '' }}</td>
                    </tr>
            </table>

            <br>
            <br>

            <!-- DECLARATION -->
            <table style="border:0px;">
                <tr style="border:0px;">
                    <td style="border:0px;padding:5px;line-height:1.8;width:100%;text-align:center"><strong><font size="+1">{{ pt('Decleration') }}</font></strong><br>{{ pt('I hereby declare that the information given above is true and accurate and the date of writing.') }}</td>
                </tr>
            </table>

            <br>
            <br>

            <!-- KYC SIGNATURES -->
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

        <!-- KYC FOOTER (bottom of the page) -->
        <div class="kyc-footer">
            <hr>
            @if (($rowbranch->address ?? '') != '')<i class='fas fa-map-marked-alt'></i> : {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-mobile'></i> : {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fas fa-envelope'></i> : {{ $rowbranch->email }}@endif
            @if (($website ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<i class='fa fa-globe'></i> : {{ $website }}@endif
        </div>

    </div>
    {{-- A hedged invoice: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection
@push('scripts')
<script>
$(document).ready(function () {

    // INITIAL STATE — the paid stamp uses visibility (not .hide()) so its centre cell keeps its size
    $('#stamp').hide();
    $('#paidstamp').css('visibility', 'hidden');

    $('#stampbtn').on('click', function () {
        $('#stamp').toggle();
    });

    // Paid image shown/hidden with visibility: the customer messages never move
    $('#paidbtn').on('click', function () {
        var paidStamp = $('#paidstamp');

        if (paidStamp.css('visibility') === 'visible') {
            paidStamp.css('visibility', 'hidden');
        } else {
            paidStamp.css('visibility', 'visible');
        }
    });

});
</script>
@endpush

{{-- Legacy invoice.php saved the memo through ajax/ajaxupdateinvoicememo.php --}}
@include('partials.memo-autosave')
