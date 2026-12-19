{{-- /admin/print/invoice/{id}?layout=2 — print view of the legacy invoice2.php.
     Branch 2 printed a reduced layout (no logo, no TRN/salesman, no VAT rows);
     that condition is reproduced. Icons dropped (no CDN). --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $companytrn = cfg('trn');
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $currencyabb = fetchcurrencyabb($rowinvoice->currency);
    // Legacy: $count = 0; $totalrow = 0; while ($count <= $totalrow) { ... }
    $fillerrows = max(0, 1 - count($rows));
    $showvat = PrintLocale::showVat($rowinvoice->vat);
    // FTA plan F6: heading, parties and VAT lines of a tax invoice (partials/tax-particulars)
    $tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty ?? null, $rowbranch ?? null);
    $fta = \App\Support\TaxInvoice::ftaLayout(); // ?format=fta: the FTA tax-invoice print; without it the existing layout
    // Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals print only on an invoice with stones
    $hasStones = (float) ($rowinvoice->totalstoneweight ?? 0) > 0 || collect($rows)->contains(fn ($r) => (float) ($r['details']->stone_weight ?? 0) > 0);
@endphp

@section('title'){{ $rowparty->party_name ?? '' }}@if ($rowinvoice->branch != 2) {{ pt('Invoice #:id', ['id' => $rowinvoice->id]) }}@endif @endsection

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
        border: 2px solid black;
        border-radius: 10px;
        width: 100%;
        border-collapse: collapse;
    }
    tr {
        line-height: 40px;
        border: 2px solid black;
        border-radius: 20px;
    }
    td { border: 2px solid black; }
</style>
@endpush

@push('toolbar')
    @include('print.partials.format-switch', ['ftaKind' => 'invoice'])
@endpush

@section('content')
    <div class="book">

    <div class="page">

    @if ($rowinvoice->branch != 2)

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

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%">

                <span><b>{{ pt('Bill To') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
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
                        <td style="text-align:center">{{ $r['karat'] }}{{ pt('K') }}</td>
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

            <tr style="border:0px">
                <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ ($showvat ? 4 : 2) + ($hasStones ? 2 : 0) }}" style="border:0px;width:60%;padding:2%;font-size:14px;line-height: 15px;">
                    <li>{{ pt('The original sale invoice is required for any exchange/refund.') }}</li>
                    <li>{{ pt('Jewelery can be exchanged within 7 days of purchase if in good condition and without signs of use.') }}</li>
                    <li>{{ pt('Within 7 days, a refund can be given if the jewelery has an evident manufacturing defect and is not repairable.') }}</li>
                    <li>{{ pt('Customized jewelery cannot be returned or exchanged.') }}</li>
                    <li>{{ pt('Nose pins and tops are non-exchangeable due to hygiene reasons.') }}</li>
                </td>

                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Weight') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $totalgweight, $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            @if ($hasStones)
            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Wt') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Value') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            @if ($showvat)
            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Subtotal') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->subtotal, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('TAX') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->vat, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Total') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

        </table>

        <br>

        @if ($fta) @include('print.partials.tax-particulars') @endif


        <table>
            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:16%"><strong>{{ pt('Memo') }} </strong></td>
                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>
            </tr>
        </table>

        <br>
        <br>

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')<br>&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
        </div>

    @else

        <style>
            body { font: 15pt "Arial"; }
        </style>

        <br>
        <br>
        <br>
        <br>

        <div class="row">
            <div class="column" style="width:32%"></div>
        </div>

        <br>

        <div class="row">

            <div class="column" style="width:43%;border: 2px solid black;border-radius:2%;height:10%;padding:1%">

                <span><b>{{ pt('Bill To') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-inline-start:12%;">

                | <b> #</b> : {{ $rowinvoice->id }}
                <br>
                <br>
                | <b> {{ pt('Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
                <br>
                <br>

            </div>

        </div>

        <br>

        <table>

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
                        <td style="text-align:center">{{ $r['karat'] }}{{ pt('K') }}</td>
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

            <tr style="border:0px">
                <td colspan="{{ $hasStones ? 5 : 3 }}" rowspan="{{ $hasStones ? 6 : 4 }}" style="border:0px;width:60%;padding:2%;font-size:14px;line-height: 15px;"></td>

                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Weight') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $totalgweight, $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            @if ($hasStones)
            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Wt') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), $weightaccuracy) }} {{ pt('g') }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Stone Value') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) ($rowinvoice->totalstonevalue ?? 0), $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>
            @endif

            <tr style="border:0px">
                <td colspan="1" style="border-inline-end:0px;text-align:center"><strong>{{ pt('Total') }} </strong></td>
                <td colspan="2" style="border-inline-start:0px">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

        </table>

        <br>

        @if ($fta) @include('print.partials.tax-particulars') @endif


        <table>
            <tr style="border:0px; text-align:center;line-height:2">
                <td style="background-color:Gainsboro;width:16%"><strong>{{ pt('Memo') }} </strong></td>
                <td style="border-inline-start:0px"><input style="width:98%" id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}" /></td>
            </tr>
        </table>

        <br>
        <br>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')&nbsp;&nbsp;: {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')<br>&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
        </div>

    @endif

    </div>

    {{-- A hedged invoice: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

    </div>
@endsection

{{-- Legacy invoice2.php saved the memo through ajax/ajaxupdateinvoicememo.php --}}
@include('partials.memo-autosave')
