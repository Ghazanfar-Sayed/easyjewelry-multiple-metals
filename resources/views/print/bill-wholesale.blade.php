{{-- /admin/print/bill/{id}?layout=wholesale — the wholesale (metal trade) sheet of a purchase
     bill: the gross/pure weight + making breakdown per line, the six amount totals and the
     Credited amount-in-words block. Same document as the normal bill.php sheet
     (/admin/print/bill/{id}), which the toolbar switches back to.

     Same template as the sales twin (print/invoice-wholesale.blade.php); what differs is what a
     purchase document says: the "Purchase Bill" heading, the "Name" party box, the silver/black
     rule of every other purchase sheet, "Total Bill Amount" and Credited (not Debited).
     Icons dropped (no CDN). --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');
    $arlogoexists = file_exists(public_path('assets/logo/'.cfg('widelogoarpicid').'.png'));
    $currencyabb = fetchcurrencyabb($rowbill->currency);
    // As on the sales sheet: $totalrow = 8, the 8th row carries the bottom border.
    $detailcount = count($billdetails);
    $fillerrows = max(0, 8 - $detailcount);
    // The gold-rate line's AED per pure gram, from the bill's own stored rates (App\Support\PrintGoldRate).
    // Same figure as the sales wholesale sheet. It used to be metalgrate / usd_aed_rate, which is US$
    // per gram printed under "AED".
    $gramrate = \App\Support\PrintGoldRate::gram($rowbill);
    // FTA plan F9: a bill under a self-billing agreement is a Self-Billed Tax Invoice (App\Support\TaxInvoice)
    $tax = ($type ?? null) == 2 ? null : \App\Support\TaxInvoice::for('bill', $rowbill, $rowparty ?? null, $rowbranch ?? null);
    // Only in the FTA tax-invoice print (?format=fta); the everyday print is the existing bill layout
    $selfBilled = \App\Support\TaxInvoice::ftaLayout() && ($tax?->selfBilled ?? false);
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

    /* STAMP / PAID — as on the sales wholesale sheet (print.invoice-wholesale). Both are
       absolutely positioned inside .stamp-area (which is itself zero height), so switching
       either one on never reflows this sheet onto a second page. */
    .stamp-area { position: relative; height: 0; }

    /* Both sit in the blank band of the item table (it always pads to 8 rows), measured up
       from the end of the table. */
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
    {{-- back to the normal sheet of the same bill (print.bill) --}}
    <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/admin/print/bill/'.$rowbill->id)) }}">{{ pt('Bill') }}</a>
    @if ($tax?->selfBilled) @include('print.partials.format-switch', ['ftaKind' => 'bill']) @endif
@endpush

@section('content')
    <div class="book">

    <div class="page">

        <div class="row">

            <div class="row">

                <div class="column" style="width:66%">

                    <img src="{{ $widelogopic }}" width="15%">
                    <br>
                    <span style="font-size:small"><b>&nbsp;{{ $company_name }}</b></span><br>

                </div>

                @if ($arlogoexists)

                    <div class="columntype">
                        <div>{{ $selfBilled ? pt($tax->title()) : pt($title) }}</div>
                    </div>

                    <div class="column" style="width:32%">
                        <img src="{{ $arlogopic }}" width="100%">
                    </div>

                @else

                    <div class="columntype" style="width:30%; text-align:start">
                        <br>
                        <div>{{ $selfBilled ? pt($tax->title()) : pt($title) }}</div>
                    </div>

                @endif

            </div>

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 1px solid black;border-radius:2%;height:14%;padding:1%">

                <span><b>{{ pt('Name') }}</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (PrintLocale::vat() && ($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-inline-start:12%;margin-top:0%">

                <br>
                | <b>{{ pt('Type') }}</b> : {{ pt($typeuf) }}
                <br>
                <br>
                | <b>{{ $selfBilled ? pt('Self-Billed Invoice #') : pt($title1.' #') }}</b> : {{ $selfBilled ? \App\Support\TaxInvoice::selfBilledNumber($rowbill) : $rowbill->id }}
                <br>
                <br>
                | <b>{{ pt('Date') }}</b> : {{ pdate($rowbill->date, 'd/M/Y') }}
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
            <span style="font-size:small"><strong> @include('print.partials.bill-rate-text', ['rateBill' => $rowbill, 'rateAccuracy' => $amountaccuracy, 'rateGram' => $gramrate])</strong></span>
            {{-- "Don't use gold value" (App\Support\NoGoldValue): the gold rate above is for information only --}}
            @if (\App\Support\NoGoldValue::of($rowbill))<br><span style="font-size:small">{{ pt('Gold value not included (Unfix: the metal is settled in grams)') }}</span>@endif
        </div>
        <br>

        {{-- stones (App\Support\Stones): their columns only on a bill that has some, so others print as before;
             the metal amount and the making amount leave the stone value out (the header totalmaking carries it) --}}
        @php($hasStones = \App\Support\BillStones::shown($rowbill, $billdetails))
        @php($stonetotal = (float) ($rowbill->totalstonevalue ?? 0))
        <table>

            <tr style="border-bottom :1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Gross Weight') }}</strong></td>
                @if ($hasStones)
                    <td><strong>{{ pt('Stone Weight') }}</strong></td>
                    <td><strong>{{ pt('Stone Value') }}</strong></td>
                @endif
                <td><strong>{{ pt('Purity') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
                <td><strong>{{ pt('Making Rate') }}</strong></td>
                <td><strong>{{ pt('Making Amount') }}</strong></td>
                <td><strong>{{ pt('Making Amount VAT (5%)') }}</strong></td>
                <td><strong>{{ pt('Total Making Amount') }}</strong></td>
            </tr>

            @foreach ($billdetails as $rowbilldetails)
                <tr @if ($loop->iteration == 8) style="border-bottom :1px solid black" @endif>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $rowbilldetails->description }}</td>
                    <td>{{ number_format((float) $rowbilldetails->gweight, $weightaccuracy) }}</td>
                    @if ($hasStones)
                        <td>{{ number_format((float) ($rowbilldetails->stone_weight ?? 0), $weightaccuracy) }}</td>
                        <td>{{ number_format((float) ($rowbilldetails->stone_value ?? 0), $amountaccuracy) }}</td>
                    @endif
                    <td>{{ number_format((float) $rowbilldetails->purity, $weightaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->pweight, $weightaccuracy) }}</td>
                    <td>{{ \App\Support\NoGoldValue::of($rowbill) ? '—' : number_format((float) $rowbilldetails->subtotal - (float) $rowbilldetails->totalmaking - (float) ($rowbilldetails->stone_value ?? 0), $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->unitmaking, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->vat, $amountaccuracy) }}</td>
                    <td>{{ number_format((float) $rowbilldetails->vat + (float) $rowbilldetails->totalmaking, $amountaccuracy) }}</td>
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
                <td>{{ number_format((float) $rowbill->totalgweight, $weightaccuracy) }}</td>
                @if ($hasStones)
                    <td>{{ number_format((float) ($rowbill->totalstoneweight ?? 0), $weightaccuracy) }}</td>
                    <td>{{ number_format($stonetotal, $amountaccuracy) }}</td>
                @endif
                <td></td>
                <td>{{ number_format((float) $rowbill->totalpweight, $weightaccuracy) }}</td>
                <td>{{ \App\Support\NoGoldValue::of($rowbill) ? '—' : number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking - $stonetotal, $amountaccuracy) }}</td>
                <td></td>
                <td>{{ number_format((float) $rowbill->subtotalmaking, $amountaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->vat, $amountaccuracy) }}</td>
                <td>{{ number_format((float) $rowbill->totalmaking - $stonetotal, $amountaccuracy) }}</td>
            </tr>

            {{-- The sales sheet prints the UAE reverse-charge declaration here; a purchase bill is
                 not our tax invoice, so the cell stays blank as in bill.php. --}}
            <tr style="border:0px">
                <td colspan="{{ $hasStones ? 9 : 7 }}" rowspan="{{ $hasStones ? 8 : 7 }}" style="width:60%;padding:1%;font-size:8px;line-height: 15px;"></td>
            </tr>

            <tr>
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong> {{ pt('Making Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->subtotalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Making Amount VAT (5%)') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->vat, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Making Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking - $stonetotal, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            @if ($hasStones)
                <tr style="border:0px">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Stone Value') }} </strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format($stonetotal, $amountaccuracy) }} {{ $currencyabb }}</td>
                </tr>
            @endif

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Metal Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ \App\Support\NoGoldValue::of($rowbill) ? '—' : number_format((float) $rowbill->subtotal - (float) $rowbill->subtotalmaking - $stonetotal, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Party Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            <tr style="border:0px">
                <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black"><strong>{{ pt('Total Bill Amount') }} </strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->total, $amountaccuracy) }} {{ $currencyabb }}</td>
            </tr>

            {{-- Same two branches as print/bill.blade.php: billreturntype is not a column of
                 tbl_bill (always null), kept so the condition reads as in legacy. --}}
            @if (($rowbill->billtype ?? null) == 1 or ($rowbill->billreturntype ?? null) == 1)

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited :currency', ['currency' => $currencyabb]) }} </strong></td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ number_format((float) $rowbill->totalmaking, $amountaccuracy) }}</td>
                    <td colspan="6" style="border-bottom:1px solid black;">{{ ucwords($fmt->format((float) $rowbill->totalmaking)) }}</td>
                </tr>

                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="2" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt('Credited Metal (g)') }}</strong></td>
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

            @include('partials.bill-supplier-credit-print')

        </table>

        {{-- Company stamp and "Paid" stamp, toggled from the toolbar (see the STAMP / Paid buttons). --}}
        <div class="stamp-area">
            <div id="stamp"><img src="{{ stampurl($stamppath) }}" alt="STAMP"></div>
            <div id="paidstamp"><img src="{{ asset('assets/paid1.png') }}" alt="PAID"></div>
        </div>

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

        <hr>

        <div class="row" style="text-align:center;">
            @if (($rowbranch->address ?? '') != ''){{ $rowbranch->address }}<br>@endif
            @if (($rowbranch->landline_number ?? '') != '')  {{ $rowbranch->landline_number }}@endif
            @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowbranch->mobile_number }}@endif
            @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowbranch->email }}@endif
            @if (($website ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $website }}@endif
        </div>

    </div>

    {{-- A hedged bill: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @include('print.partials.hedge-voucher', ['hvKind' => 'bill', 'hvDocument' => $rowbill, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null])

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
