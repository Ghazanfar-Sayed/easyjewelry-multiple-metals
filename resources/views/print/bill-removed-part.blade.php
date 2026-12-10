{{-- /admin/print/bill/{id}/removed-part — print view of the legacy billremovedpart.php:
     the three pages that were "removed" from bill.php (tax bill with the making
     amount breakdown, hedge voucher, metal-amount purchase bill).

     Legacy quirk kept: the 2nd page overwrites $typeuf/$shortcut with
     "Sale Hedge Voucher"/"SHV" and never restores them, so the 3rd page prints
     "Sale Hedge Voucher" as its Type too. Icons dropped (no CDN). --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogo = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $vatrate = (float) cfg('vat_rate');
    // a hedged bill: its Hedge Voucher replaces the legacy 2nd page (App\Support\DocumentHedgeVoucher)
    $hvPages = ($type ?? null) == 2 ? [] : \App\Support\DocumentHedgeVoucher::pages('bill', $rowbill);
    $vatOnMaking = ! \App\Support\HedgeFixing::taxedOnSubtotal(($type ?? null) == 2 ? ($rowbill->purchasereturntype ?? null) : ($rowbill->billtype ?? null), ($type ?? null) == 2 ? null : ($rowbill->billhedgetype ?? null));
    $currencyabb = fetchcurrencyabb($rowbill->currency);
    // Legacy: $count = 1; $totalrow = 10; while ($count <= $totalrow) { ... }
    $fillerrows1 = max(0, 10 - count($billdetails));
    $fillerrows2 = max(0, 10 - count($invoicedetails));
    $fillerrows3 = max(0, 10 - count($invoicedetails3));
    // Legacy re-assigned these before the 2nd page and kept them for the 3rd.
    $hedgetypeuf = 'Sale Hedge Voucher';
    $hedgeshortcut = 'SHV';
@endphp

@section('title', $shortcut.'-'.$rowbill->id)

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
        width: 41%;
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

    {{-- first page: tax bill --}}
    <div class="page">

        <div class="row" style="height:115px">

            <div class="column" style="width:32%;">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogo)

                <div class="columntype">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">فاتورة ضريبية</div>@endif
                    <div>{{ pt(PrintLocale::vat() ? 'Tax Bill' : 'Bill') }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype" style="width:64%">
                    @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">فاتورة ضريبية</div>@endif
                    <div>{{ pt(PrintLocale::vat() ? 'Tax Bill' : 'Bill') }}</div>
                </div>

            @endif

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:17%;padding:1%">

                <span><b>{{ pt('Name') }}</b></span>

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
                | <b>{{ pt('Bill #') }}</b> : {{ $shortcut.'-'.$rowbill->id }}
                <br>
                <br>
                | <b>{{ pt('Bill Date') }}</b> : {{ pdate($rowbill->date, 'd/M/Y') }}
                <br>
                <br>
                | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>
                {{-- the company's TRN (Settings > General); a self-billed FTA print shows it in its tax particulars --}}
                @if (! ($selfBilled ?? false) && PrintLocale::vat() && trim((string) cfg('trn')) !== '')
                <br>
                | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}
                <br>
                @endif

            </div>

        </div>

        <br>
        <div style="text-align: center;">
            | <span style="font-size:small"><strong> @include('print.partials.bill-rate-text', ['rateBill' => $rowbill, 'rateAccuracy' => $amountaccuracy])</strong></span>
        </div>
        <br>

        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Gross Weight') }}</strong></td>
                <td><strong>{{ pt('Purity') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
                <td><strong>{{ pt('Making Rate') }}</strong></td>
                <td><strong>{{ pt('Making Amount') }}</strong></td>
                <td><strong>{{ pt('Making Amount VAT (5%)') }}</strong></td>
                <td><strong>{{ pt('Total Making Amount') }}</strong></td>
            </tr>

            @foreach ($billdetails as $rowbilldetails)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $rowbilldetails->description }}</td>
                    <td>{{ number_format((float) $rowbilldetails->gweight, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->purity, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->pweight, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->subtotal - (float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->unitmaking, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
                    {{-- "Making Amount VAT": the line's stored VAT where the bill is taxed on its making (Unfix, or hedged:
                             App\Support\HedgeFixing), so it agrees with the totals; the legacy making x rate on a Fix bill W/O Hedge --}}
                    @php($linevat = $vatOnMaking ? (float) $rowbilldetails->vat : (float) $rowbilldetails->totalmaking * ($vatrate / 100))
                    <td>{{ number_format($linevat, $amountaccuracy) }}</td>
                    <td>{{ number_format($linevat + (float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 0; $f < $fillerrows1; $f++)
                <tr>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format((float) $rowbill->totalgweight, $weightaccuracy) }}</td>
                <td></td>
                <td>{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
                <td></td>
                <td>{{ number_format((float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->totalmaking - (float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="7" rowspan="7" style="width:60%;padding:1%;font-size:8px;line-height: 15px;"></td>
            </tr>

            <tr>
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong> {{ pt('Making Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->subtotalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Making Amount VAT (5%)') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking - (float) $rowbill->subtotalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Making Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Metal Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Party Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Bill Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            @if (($rowbill->billtype ?? null) == 1 or ($rowbill->billreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->total)) }}</td>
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

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
        </div>

    </div>

    {{-- second page: hedge voucher --}}
@if ($hvPages !== [])
    {{-- a hedged bill: the Hedge Voucher of its fixing rows (App\Support\DocumentHedgeVoucher) replaces the legacy page,
         which printed the bill's own figures as a "Sale Hedge Voucher" whatever the direction --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'bill', 'hvDocument' => $rowbill, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null, 'hvPages' => $hvPages])
@else
    <div class="page">

        <div class="row" style="height:115px">

            <div class="column" style="width:32%;">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogo)

                <div class="columntype">
                    <div>{{ pt('Hedge Voucher') }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype">
                    <div>{{ pt('Hedge Voucher') }}</div>
                </div>

            @endif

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
                | <b>{{ pt('Type') }}</b> : {{ pt($hedgetypeuf) }}
                <br>
                <br>
                | <b>{{ pt('Hedge Voucher #') }}</b> : {{ $hedgeshortcut.'-'.$rowbill->id }}
                <br>
                <br>
                | <b>{{ pt('Hedge Voucher Date') }}</b> : {{ pdate($rowbill->date, 'd/M/Y') }}
                <br>
                <br>
                | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>
                {{-- the company's TRN (Settings > General); a self-billed FTA print shows it in its tax particulars --}}
                @if (! ($selfBilled ?? false) && PrintLocale::vat() && trim((string) cfg('trn')) !== '')
                <br>
                | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}
                <br>
                @endif

            </div>

        </div>

        <br>
        <div style="text-align: center;">
            | <span style="font-size:small"><strong> @include('print.partials.bill-rate-text', ['rateBill' => $rowbill, 'rateAccuracy' => $amountaccuracy])</strong></span>
        </div>
        <br>

        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
            </tr>

            @foreach ($invoicedetails as $rowbilldetails)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $rowbilldetails->description }}</td>
                    <td>{{ number_format((float) $rowbilldetails->pweight, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->subtotal - (float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 0; $f < $fillerrows2; $f++)
                <tr>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
            </tr>

        </table>

        <table>

            @if (($rowbill->invoicetype ?? null) == 1 or ($rowbill->salesreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited GOLD(g)') }}</strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking)) }}</td>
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

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
        </div>

    </div>

@endif

    {{-- third page: purchase bill (metal amount only) --}}
    <div class="page">

        <div class="row" style="height:115px">

            <div class="column" style="width:32%;">
                <img src="{{ $widelogopic }}" width="80%">
            </div>

            @if ($arlogo)

                <div class="columntype">
                    <div>{{ pt('Purchase Bill') }}</div>
                </div>

                <div class="column" style="width:32%">
                    <img src="{{ $arlogopic }}" width="100%">
                </div>

            @else

                <div class="columntype">
                    <div>{{ pt('Purchase Bill') }}</div>
                </div>

            @endif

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
                | <b>{{ pt('Type') }}</b> : {{ pt($hedgetypeuf) }}
                <br>
                <br>
                | <b>{{ pt('Bill #') }}</b> : {{ $rowbill->id }}
                <br>
                <br>
                | <b>{{ pt('Bill Date') }}</b> : {{ pdate($rowbill->date, 'd/M/Y') }}
                <br>
                <br>
                | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>
                {{-- the company's TRN (Settings > General); a self-billed FTA print shows it in its tax particulars --}}
                @if (! ($selfBilled ?? false) && PrintLocale::vat() && trim((string) cfg('trn')) !== '')
                <br>
                | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}
                <br>
                @endif

            </div>

        </div>

        <br>
        <br>
        <br>

        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
            </tr>

            @foreach ($invoicedetails3 as $rowbilldetails)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $rowbilldetails->description }}</td>
                    <td>{{ number_format((float) $rowbilldetails->pweight, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->subtotal - (float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 0; $f < $fillerrows3; $f++)
                <tr>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
            </tr>

        </table>

        <table>

            @if (($rowbill->invoicetype ?? null) == 1 or ($rowbill->salesreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited GOLD(g)') }}</strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalpweight)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking)) }}</td>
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

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
        </div>

    </div>
@endsection
