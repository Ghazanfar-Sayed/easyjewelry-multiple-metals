{{-- /admin/print/invoice/{id} — print view of the legacy invoice.php (tax invoice + KYC page).

     The legacy file wrapped both pages in `if(true){ ... }else{ ... }`; the else
     branch is unreachable dead code and is therefore not reproduced. Icons are
     dropped (the legacy Font Awesome kit came from a CDN, which is not allowed
     here) — every label and figure is unchanged. Newer legacy layout: QTY / Amount
     headings, one stamp (assets/logo.png, or the uploaded Settings > General stamp), a "Paid" stamp centred between the
     customer messages, A4 page breaks and the KYC footer at the bottom of page 2. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $companytrn = cfg('trn');
    $companywebsite = cfg('website');
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($rowinvoice->currency);
    $showvat = PrintLocale::showVat($rowinvoice->vat);
    // FTA plan F6: heading, parties and the VAT lines of a tax invoice (partials/tax-particulars)
    $tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty, $rowbranch);
    $fta = \App\Support\TaxInvoice::ftaLayout(); // ?format=fta: the FTA tax-invoice print; without it the existing layout
    // Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals print only on an invoice with stones
    $hasStones = (float) ($rowinvoice->totalstoneweight ?? 0) > 0 || collect($rows)->contains(fn ($r) => (float) ($r['details']->stone_weight ?? 0) > 0);
@endphp

@section('title'){{ $rowparty->party_name ?? '' }}@if ($rowinvoice->branch != 2) {{ pt('Invoice #:id', ['id' => $rowinvoice->id]) }}@endif
@endsection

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

    @page { size: A4; margin: 0 !important; }

    @media print {
        html, body {
            width: 210mm;
            height: 297mm;
        }
        body { background: white !important; }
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
        /* One explicit break before the KYC page (legacy's ".page:last-child" matched both pages). */
        .page {
            page-break-after: auto;
            break-after: auto;
        }
        .kyc-page {
            page-break-before: always;
            break-before: page;
        }
        #stamp, #paidstamp {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        /* No "#paidstamp { visibility: inherit !important; }" (legacy): it printed the Paid stamp
           even when the Paid button was off. */
        a[href]:after { content: none !important; }
        img[src]:after { content: none !important; }
        input, textarea {
            border: none !important;
            box-shadow: none !important;
            outline: none !important;
        }
    }

    .column { float: inline-start; }

    .columntype {
        float: inline-start;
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

    /* stamp */
    #stamp {
        display: none;
        position: relative;
        margin-top: -165px;
        margin-bottom: 40px;
        margin-inline-start: 150px;
        z-index: 1000;
    }
    #stamp img { width: 35%; height: auto; display: block; }

    /* "Paid" stamp: hidden with visibility so the customer messages never move */
    #paidstamp {
        position: relative;
        width: 20%;
        height: 58px;
        border: 0 !important;
        padding: 0 !important;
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
        display: block;
    }

    /* customer messages */
    .customer-message-table { width: 100%; table-layout: fixed; border: 0 !important; margin: 0 !important; }
    .customer-message-row { height: 58px; border: 0 !important; line-height: 1.6 !important; }
    .customer-message-left { width: 40%; border: 0 !important; padding: 5px 8px; vertical-align: middle; text-align: start; line-height: 1.6; }
    .customer-message-right { width: 40%; border: 0 !important; padding: 5px 8px; vertical-align: middle; text-align: {{ PrintLocale::rtl() ? 'left' : 'right' }}; line-height: 1.6; direction: rtl; }

    /* KYC page: footer pinned to the bottom of the page */
    .kyc-page { min-height: 297mm; padding-bottom: 35mm; }
    .kyc-footer {
        position: absolute;
        left: 10mm;
        right: 10mm;
        bottom: 8mm;
        text-align: center;
        font-size: 12px;
        line-height: 1.6;
    }
    .kyc-footer hr { width: 100%; margin-bottom: 10px; }
</style>
@endpush

@push('toolbar')
    <button type="button" id="stampbtn">STAMP</button>
    <button type="button" id="paidbtn">{{ pt('Paid') }}</button>
    {{-- switches to the wholesale sheet of the same invoice (print.invoice-wholesale) --}}
    <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/admin/print/invoice/'.$rowinvoice->id.'?layout=wholesale')) }}">{{ pt('Wholesale') }}</a>
    @include('print.partials.format-switch', ['ftaKind' => 'invoice'])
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
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $tax->printTitleAr() }}</div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype" style="width:64%;">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $tax->printTitleAr() }}</div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>

            @endif

        </div>

        <hr style=";z-index:1000;">
        <br>

        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%">

                <span><b>{{ pt('Bill To') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    {{-- FTA plan F6 (FTA layout only): the recipient's address and labelled TRN (Art. 59) --}}
                    @if ($fta)<span>@if (PrintLocale::vat() && $tax->customer['address'] !== ''){{ $tax->customer['address'] }}<br>@endif</span>@endif
                    <span>@if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-inline-start:12%;">

                | <b>{{ pt('Invoice #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                | <b>{{ pt('Invoice Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
                <br>
                <br>
                @if (PrintLocale::vat())
                | <b>{{ pt('TRN') }}</b> : {{ $companytrn }}
                <br>
                <br>
                @endif
                | <b>{{ pt('Salesman') }}</b> : {{ fetchsalesmanname($rowinvoice->salesman ?? null) }}

            </div>

        </div>

        <br>

        {{-- the gold rate in ounce (and per gram) on every document print; a one-metal non-gold document prints its own metal rate --}}
        <div style="text-align: center;">
            <span style="font-size:small"><strong>@include('print.partials.bill-rate-text', ['rateBill' => $rowinvoice, 'rateAccuracy' => $amountaccuracy])</strong></span>
        </div>
        <br>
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
                        <td style="text-align:center">{{ number_format((float) ($r['details']->stone_weight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
                        <td style="text-align:center">{{ number_format((float) ($r['details']->stone_value ?? 0), $amountaccuracy) }}</td>
                        @endif
                        <td style="text-align:center">{{ number_format((float) $r['total'], $amountaccuracy) }}</td>
                    </tr>
                @else
                    <tr>
                        <td style="text-align:center">{{ $r['quantity'] }}</td>
                        <td style="text-align:center">{{ $r['description'] }}</td>
                        <td style="text-align:center">@if ($r['karat'] !== null){{ $r['karat'] }}{{ pt('K') }}@endif</td>
                        <td style="text-align:center">{{ number_format((float) $r['gweight'], $weightaccuracy) }} {{ pt('g') }}</td>
                        @if ($hasStones)
                        <td style="text-align:center">{{ number_format((float) ($r['details']->stone_weight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
                        <td style="text-align:center">{{ number_format((float) ($r['details']->stone_value ?? 0), $amountaccuracy) }}</td>
                        @endif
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
                    @if ($hasStones)
                    <td></td>
                    <td></td>
                    @endif
                </tr>
            @endfor

            <tr style="border-inline-start:0">
                <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ ($showvat ? 4 : 2) + ($hasStones ? 2 : 0) }}" style="width:60%;font-size:14px;line-height: 15px; border-inline-start:0;border-bottom:0"></td>

                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Weight') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $totalgweight, $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            @if ($hasStones)
            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Stone Wt') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Stone Value') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            @if ($showvat)
            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Subtotal') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->subtotal, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('VAT') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->vat, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            <tr style="border:0px">
                <td colspan="1" style="text-align:center;background-color:Gainsboro"><strong>{{ pt('Total') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px;padding-inline-start:10px">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

        </table>

        <div id="stamp"><img src="{{ stampurl($stamppath) }}" alt="STAMP"></div>

        @if ($fta) @include('print.partials.tax-particulars') @endif

        <table style="margin-bottom:0 !important;border-bottom:0 !important;">
            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:20%"><strong>{{ pt('Memo') }} </strong></td>
                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>
            </tr>
        </table>

        <table class="customer-message-table">
            <tr class="customer-message-row">
                <td class="customer-message-left">{{ pt('Thank you for shopping at :company. We appreciate your trust in us and hope to see you again.', ['company' => $company_name]) }}</td>
                <td id="paidstamp"><img src="{{ asset('assets/paid1.png') }}" alt="PAID"></td>
                <td class="customer-message-right">@if (PrintLocale::arabic())شكرًا لتسوقكم في مجوهرات الوحدة ذ.م.م. نقدر ثقتكم بنا ونتطلع لرؤيتكم مرة أخرى@endif</td>
            </tr>
        </table>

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

        <br>
        <br>

        <hr>

        <div class="row" style="text-align:center;line-height:1.6;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
            @if (($companywebsite ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $companywebsite }}@endif
        </div>

    </div>

    </div>

    {{-- Legacy invoice.php opened a second <body> here (browsers merge it): the KYC page. --}}

    <div class="book">

    <div class="page kyc-page">

      <div class="kyc-content">

        <div class="row">

            <div class="column" style="width:32%">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogoexists)

                <div class="columntype">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $tax->printTitleAr() }}</div>@endif
                    <div>{{ pt($tax->printTitle()) }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype" style="width:64%;">
                    <div>{{ pt('KYC') }}</div>
                </div>

            @endif

        </div>

        <hr style="z-index:1000;">
        <br>

        <table>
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

        <br>
        <br>
        <br>

        <table style="border:0px;">
            <tr style="border:0px;">
                <td style="border:0px;padding:5px;line-height:1.8;width:100%; text-align:center"><strong><span style="font-size:larger">{{ pt('Decleration') }}</span></strong><br>{{ pt('I hereby declare that the information given above is true and accurate and the date of writing.') }}</td>
            </tr>
        </table>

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

        <div class="kyc-footer">
            <hr>
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
            @if (($companywebsite ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $companywebsite }}@endif
        </div>

    </div>

    {{-- A hedged invoice: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn').addEventListener('click', function () {
        var stamp = document.getElementById('stamp');
        stamp.style.display = (getComputedStyle(stamp).display === 'none') ? 'block' : 'none';
    });

    // "Paid" stamp: toggled with visibility so the customer messages never move
    document.getElementById('paidbtn').addEventListener('click', function () {
        var paid = document.getElementById('paidstamp');
        paid.style.visibility = (getComputedStyle(paid).visibility === 'visible') ? 'hidden' : 'visible';
    });

</script>
@endpush

{{-- Legacy invoice.php saved the memo through ajax/ajaxupdateinvoicememo.php --}}
@include('partials.memo-autosave')
