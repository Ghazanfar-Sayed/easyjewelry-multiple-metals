{{-- /admin/print/invoice/{id}?layout=wholesale — the wholesale (metal trade) sheet of a sales
     invoice: the gross/pure weight + making breakdown per line, the six amount totals and the
     Debited / Credited amount-in-words block. Same document as the "retail" invoice.php sheet
     (/admin/print/invoice/{id}), which the toolbar switches back to.

     Icons dropped (no CDN). The legacy template hard-coded the client's company name under the
     logo; here it is $company_name from Settings > General. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $amountaccuracy = (int) $amount_accuracy;
    $weightaccuracy = (int) $weight_accuracy;
    $arlogoexists = file_exists(public_path('assets/logo/'.$widelogoarpicid.'.png'));
    $currencyabb = fetchcurrencyabb($rowinvoice->currency);
    // Legacy: $count = 1; $totalrow = 8; the 8th row carries the bottom border.
    $detailcount = count($invoicedetails);
    $fillerrows = max(0, 8 - $detailcount);
    // The gold-rate line's AED per pure gram, from the invoice's own stored rates (App\Support\PrintGoldRate).
    // Legacy printed metalgrate / usd_aed_rate, which is US$ per gram, under "AED".
    $gramrate = \App\Support\PrintGoldRate::gram($rowinvoice);
    // FTA plan F6: heading, parties and VAT lines of a tax invoice (partials/tax-particulars)
    $tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty ?? null, $rowbranch ?? null);
    $fta = \App\Support\TaxInvoice::ftaLayout(); // ?format=fta: the FTA tax-invoice print; without it the existing layout
    // Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals print only on an invoice with stones;
    // then the metal amount leaves the stones out and the header totalmaking (making + VAT + stones) is split again.
    $hasStones = (float) ($rowinvoice->totalstoneweight ?? 0) > 0 || collect($invoicedetails)->contains(fn ($d) => (float) ($d->stone_weight ?? 0) > 0);
    $totalstonevalue = $hasStones ? (float) ($rowinvoice->totalstonevalue ?? 0) : 0.0;
@endphp

@section('title'){{ $shortcut.'-'.$rowinvoice->id }}@endsection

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
        #stamp, #paidstamp {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        /* No "#paidstamp { visibility: inherit !important; }" (legacy): it printed the Paid
           stamp even when the Paid button was off. */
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
        background: linear-gradient(to left, gold, goldenrod);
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

    /* STAMP / PAID — the same two toolbar toggles as the retail sheet (print.invoice).
       Both are absolutely positioned inside .stamp-area (which is itself zero height), so
       switching either one on never reflows this sheet onto a second page. */
    .stamp-area { position: relative; height: 0; }

    /* Both sit in the blank band of the item table (it always pads to 8 rows), measured up
       from the end of the table — the same place the retail sheet stamps. */
    #stamp {
        display: none;
        position: absolute;
        top: -325px;
        inset-inline-start: 16%;
        z-index: 1000;
    }
    #stamp img { width: 165px; max-width: 165px; height: auto; display: block; }

    /* hidden with visibility, not display: the stamp never moves the signature lines */
    #paidstamp {
        position: absolute;
        top: -295px;
        inset-inline-start: 62%;
        visibility: hidden;
        z-index: 1000;
    }
    #paidstamp img { width: 120px; max-width: 120px; height: auto; display: block; }
</style>
@endpush

@push('toolbar')
    <button type="button" id="stampbtn">STAMP</button>
    <button type="button" id="paidbtn">{{ pt('Paid') }}</button>
    <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/admin/print/invoice/'.$rowinvoice->id)) }}">{{ pt('Retail') }}</a>
    @include('print.partials.format-switch', ['ftaKind' => 'invoice'])
@endpush

@section('content')
    <div class="book">

    <div class="page">

        <div class="row">

            <div class="row">

                <div class="column" style="width:66%">

                    <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="15%">
                    <br>
                    <span style="font-size:small"><b>&nbsp;{{ $company_name }}</b></span><br>

                </div>

                @if ($arlogoexists)

                    <div class="columntype">
                        @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $tax->printTitleAr() }}</div>@endif
                        <div>{{ pt($tax->printTitle()) }}</div>
                    </div>

                    <div class="column" style="width:32%">
                        <img src="{{ asset('assets/logo/'.$widelogoarpicid.'.png') }}" width="100%">
                    </div>

                @else

                    <div class="columntype" style="width:30%; text-align:start">
                        <br>
                        @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $tax->printTitleAr() }}</div>@endif
                        <div>{{ pt($tax->printTitle()) }}</div>
                    </div>

                @endif

            </div>

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:14%;padding:1%">

                <span><b>{{ pt('Bill To') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (PrintLocale::vat() && ($rowparty->trn ?? '') != '')@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-inline-start:12%;margin-top:0%">

                <br>
                | <b>{{ pt('Type') }}</b> : {{ pt($typeuf) }}
                <br>
                <br>
                | <b>{{ pt('Invoice #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}
                <br>
                <br>
                | <b>{{ pt('Invoice Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}
                <br>
                <br>
                | <b>{{ pt('Due Date') }}</b> :  {{ $duedatecalc }}
                <br>
                {{-- the company's TRN (Settings > General); the FTA layout shows it in its tax particulars --}}
                @if (! $fta && PrintLocale::vat() && trim((string) cfg('trn')) !== '')
                <br>
                | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}
                <br>
                @endif

            </div>

        </div>

        <br>
        <div style="text-align: center;">
            {{-- a Gold / Mixed invoice: the gold rates as before; an invoice of one other metal: "<Metal> Rate @ AED x/pure g" (App\Support\InvoiceMetalRate) --}}
            <span style="font-size:small"><strong> @include('print.partials.bill-rate-text', ['rateBill' => $rowinvoice, 'rateAccuracy' => $amountaccuracy, 'rateGram' => $gramrate])</strong></span>
            {{-- "Don't use gold value" (App\Support\NoGoldValue): the gold rate above is for information only --}}
            @if (\App\Support\NoGoldValue::of($rowinvoice))<br><span style="font-size:small">{{ pt('Gold value not included (Unfix: the metal is settled in grams)') }}</span>@endif
        </div>
        <br>

        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Gross Weight') }}</strong></td>
                @if ($hasStones)
                <td><strong>{{ pt('Stone Wt') }}</strong></td>
                @endif
                <td><strong>{{ pt('Purity') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
                @if ($hasStones)
                <td><strong>{{ pt('Stone Value') }}</strong></td>
                @endif
                <td><strong>{{ pt('Making Rate') }}</strong></td>
                <td><strong>{{ pt('Making Amount') }}</strong></td>
                <td><strong>{{ pt('Making Amount VAT (5%)') }}</strong></td>
                <td><strong>{{ pt('Total Making Amount') }}</strong></td>
            </tr>

            @foreach ($invoicedetails as $rowinvoicedetails)
                <tr @if ($loop->iteration == 8) style="border-bottom :1px solid black" @endif>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $rowinvoicedetails->description }}</td>
                    <td>{{ number_format((float) $rowinvoicedetails->gweight, $weightaccuracy) }}</td>
                    @if ($hasStones)
                    <td>{{ number_format((float) ($rowinvoicedetails->stone_weight ?? 0), $weightaccuracy) }}</td>
                    @endif
                    <td>{{ number_format((float) $rowinvoicedetails->purity, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowinvoicedetails->pweight, $weightaccuracy) }}</td>
                    @if ($hasStones)
                    <td>{{ \App\Support\NoGoldValue::of($rowinvoice) ? '—' : number_format((float) $rowinvoicedetails->subtotal - (float) $rowinvoicedetails->totalmaking - (float) ($rowinvoicedetails->stone_value ?? 0), $amountaccuracy) }}</td>
                    <td>{{ number_format((float) ($rowinvoicedetails->stone_value ?? 0), $amountaccuracy) }}</td>
                    @else
                    <td>{{ \App\Support\NoGoldValue::of($rowinvoice) ? '—' : number_format((float) $rowinvoicedetails->subtotal - (float) $rowinvoicedetails->totalmaking, $amountaccuracy) }}</td>
                    @endif
                    <td>{{ number_format((float) $rowinvoicedetails->unitmaking, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowinvoicedetails->totalmaking, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowinvoicedetails->vat, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowinvoicedetails->vat + (float) $rowinvoicedetails->totalmaking, $amountaccuracy) }}</td>
                </tr>
            @endforeach

            @for ($f = 1; $f <= $fillerrows; $f++)
                <tr @if ($detailcount + $f == 8) style="border-bottom :1px solid black;" @endif>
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
                    @if ($hasStones)
                    <td></td>
                    <td></td>
                    @endif
                </tr>
            @endfor

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format((float) $rowinvoice->totalgweight, $weightaccuracy) }}</td>
                @if ($hasStones)
                <td>{{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), $weightaccuracy) }}</td>
                @endif
                <td></td>
                <td>{{ number_format((float) $rowinvoice->totalpweight, $weightaccuracy) }}</td>
                @if ($hasStones)
                <td>{{ \App\Support\NoGoldValue::of($rowinvoice) ? '—' : number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking - $totalstonevalue, $amountaccuracy) }}</td>
                <td>{{ number_format($totalstonevalue, $amountaccuracy) }}</td>
                @else
                <td>{{ \App\Support\NoGoldValue::of($rowinvoice) ? '—' : number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking, $amountaccuracy) }}</td>
                @endif
                <td></td>
                <td>{{ number_format((float) $rowinvoice->subtotalmaking, $amountaccuracy) }}</td>
                <td>{{ number_format((float) $rowinvoice->vat, $amountaccuracy) }}</td>
                @if ($hasStones)
                <td>{{ number_format((float) $rowinvoice->totalmaking - $totalstonevalue, $amountaccuracy) }}</td>
                @else
                <td>{{ number_format((float) $rowinvoice->totalmaking, $amountaccuracy) }}</td>
                @endif
            </tr>

            <tr style="border:0px">
                <td colspan="{{ $hasStones ? 9 : 7 }}" rowspan="{{ $hasStones ? 8 : 7 }}" style="width:60%;padding:1%;font-size:8px;line-height: 15px;">
                    {{-- FTA layout: the reverse-charge statement (Cabinet Decision 127/2024) is in partials/tax-particulars, printed only when a line is RC.
                         The existing layout keeps its UAE reverse-charge declaration (Cabinet Decision No. 25 of 2018), UAE only. --}}
                    @if (! $fta && PrintLocale::vat())
                    {{ pt('This invoice contains the following declarations as defined in Clause 1 of Article(2) of Cabinet Decesion No.(25) of 2018 dated 22nd May, 2018 issued under Federal Decree Law. This is a provisional declaration as the template of declaration still to be provided by the FTA.') }}
                    <br>{{ pt('2) The Recipient is registered on the date fo supply.') }}
                    {{ pt('3) The Recipient shall calculate Tax on the value of the Goods supplied to him.') }}
                    {{ pt('4) The Recipient of the Goods shall calculate the Tax on the value of the Goods supplied to him and shall be responsible for all applicable Tax obligations related to the supply and for calculating the Due Tax in respect of such supplies. And this invoice does not contain any VAT liability as the above conditions are satisfied and hereby accepted and acknowledged by the Recepient Registrant in the State') }}
                    @endif
                </td>
            </tr>

            <tr>
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong> {{ pt('Making Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->subtotalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Making Amount VAT (5%)') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->vat, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Making Amount') }} </strong></td>
                @if ($hasStones)
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking - $totalstonevalue, $amountaccuracy) }} {{ $currencyabb }}</td>
                @else
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
                @endif
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Metal Amount') }} </strong></td>
                @if ($hasStones)
                <td colspan="1" style="border-bottom:1px solid black;">{{ \App\Support\NoGoldValue::of($rowinvoice) ? '—' : number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking - $totalstonevalue, $amountaccuracy) }} {{ $currencyabb }}</td>
                @else
                <td colspan="1" style="border-bottom:1px solid black;">{{ \App\Support\NoGoldValue::of($rowinvoice) ? '—' : number_format((float) $rowinvoice->subtotal - (float) $rowinvoice->subtotalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
                @endif
            </tr>

            @if ($hasStones)
            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Stone Value') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format($totalstonevalue, $amountaccuracy) }} {{ $currencyabb }} ({{ number_format((float) ($rowinvoice->totalstoneweight ?? 0), $weightaccuracy) }} {{ pt('g') }})</td>
            </tr>
            @endif

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Party Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Invoice Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            @if (($rowinvoice->invoicetype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="{{ $hasStones ? 8 : 6 }}" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="{{ $hasStones ? 8 : 6 }}" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalpweight)) }}</td>
                </tr>

            @elseif (($rowinvoice->salesreturntype ?? null) == 1)

                {{-- Legacy branch for ?type=2; unreachable here because a sales return prints as a Credit Note. --}}
                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="{{ $hasStones ? 8 : 6 }}" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited GOLD(g)') }}</strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->totalpweight, $weightaccuracy) }}</td>
                    <td colspan="{{ $hasStones ? 8 : 6 }}" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->totalpweight)) }}</td>
                </tr>

            @else

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Debited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowinvoice->total, $amountaccuracy) }}</td>
                    <td colspan="{{ $hasStones ? 8 : 6 }}" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowinvoice->total)) }}</td>
                </tr>

            @endif

        </table>

        @if ($fta) @include('print.partials.tax-particulars') @endif


        {{-- Company stamp and "Paid" stamp, toggled from the toolbar (see the STAMP / Paid buttons). --}}
        <div class="stamp-area">
            <div id="stamp"><img src="{{ stampurl($stamppath) }}" alt="STAMP"></div>
            <div id="paidstamp"><img src="{{ asset('assets/paid1.png') }}" alt="PAID"></div>
        </div>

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
            @if (($rowbranch->address ?? '') != ''){{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')  {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowbranch->email }}@endif
            @if (($website ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $website }}@endif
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

    // "Paid" stamp: toggled with visibility so the signature lines never move
    document.getElementById('paidbtn').addEventListener('click', function () {
        var paid = document.getElementById('paidstamp');
        paid.style.visibility = (getComputedStyle(paid).visibility === 'visible') ? 'hidden' : 'visible';
    });
</script>
@endpush
