{{-- The Hedge Voucher of a hedged bill / invoice (App\Support\DocumentHedgeVoucher): the legacy layout of
     billhedgevoucher.php / hedgevoucher.php (Al Othmaniy SHV-1443), with the figures of the document's
     fixing rows and the type of their direction; its Credited / Debited footer is the document's net effect
     on the party (decision 2026-11-30). Printed as the page after a hedged document's own page
     (every bill / invoice print, Classic and panel) and by the stand-alone /billhedgevoucher, /hedgevoucher
     pages. Nothing is printed for a document W/O Hedge.

     $hvKind      'bill' | 'invoice'
     $hvDocument  the tbl_bill / tbl_invoice row
     $hvParty     its tbl_party row (null: read here)
     $hvBranch    its tbl_branch row (null: read here)
     $hvDueDate   the due date its first page prints (null: the document date)
     $hvHeader    'logo' = the wide logo header of the bill / invoice prints (default), 'text' = the company
                  name and address of the stand-alone hedge voucher pages
     $hvBreak     a page break before the voucher (default true; false on the stand-alone pages)
     $hvSheet     true: the host has no A4 .page style of its own (the invoice template sheets)
     $hvPages     the pages, when the caller has them already (DocumentHedgeVoucher::pages()) --}}
@php
    $hvPages ??= \App\Support\DocumentHedgeVoucher::pages($hvKind, $hvDocument);
@endphp
@if ($hvPages !== [])
@php
    $hvParty ??= \Illuminate\Support\Facades\DB::table('tbl_party')->where('id', (int) ($hvDocument->party ?? 0))->first();
    $hvBranch ??= \Illuminate\Support\Facades\DB::table('tbl_branch')->where('id', (int) ($hvDocument->branch ?? 0))->first();
    $hvDueDate ??= pdate($hvDocument->date, 'd/M/Y');
    $hvHeader ??= 'logo';
    $hvBreak ??= true;
    $hvSheet ??= false;
    $hvAmountAccuracy = (int) cfg('amount_accuracy');
    $hvWeightAccuracy = (int) cfg('weight_accuracy');
    $hvWords = \App\Support\PrintLocale::spellout();
    $hvWideLogo = cfg('widelogopicid');
    $hvArLogo = cfg('widelogoarpicid');
    $hvArLogoExists = $hvArLogo !== null && $hvArLogo !== '' && file_exists(public_path('assets/logo/'.$hvArLogo.'.png'));
    // the reverse-charge statement, on the same condition as the document's own print (FTA plan F6)
    $hvReverseCharge = \App\Support\PrintLocale::vat() && \App\Support\TaxInvoice::hasReverseCharge($hvKind, $hvDocument);
    $hvFillerTo = 10;
@endphp
<style>
    .ej-hv-page { page-break-before: always; break-before: page; background: white; }
    .ej-hv-page.ej-hv-nobreak { page-break-before: auto; break-before: auto; }
    .ej-hv-page.ej-hv-sheet { box-sizing: border-box; width: 210mm; min-height: 297mm; padding: 10mm; margin: 10mm auto; border: 1px #D3D3D3 solid; }
    @media print { .ej-hv-page.ej-hv-sheet { margin: 0; border: 0; width: auto; } }
    .ej-hv { font: 12pt "Tahoma"; color: #000; text-align: start; }
    .ej-hv .hv-row:after { content: ""; display: table; clear: both; }
    .ej-hv .hv-col { float: inline-start; }
    .ej-hv .hv-title { float: inline-start; width: 39%; text-align: center; font-size: 20px; font-weight: bold; }
    .ej-hv hr.hv-rule { box-sizing: border-box; height: 5px; border: 2px solid black; border-radius: 10px; background: linear-gradient(to right, silver, black); }
    .ej-hv table.hv-table { border: 1px solid black; width: 100%; border-collapse: collapse; font-size: 75%; text-align: center; line-height: 20px; }
    .ej-hv table.hv-table td { border-inline-start: 1px solid black; }
    .ej-hv .hv-statement { width: 60%; padding: 1%; font-size: 8px; line-height: 15px; }
</style>
@foreach ($hvPages as $hv)
    <div class="page ej-hv-page {{ $hvBreak || ! $loop->first ? '' : 'ej-hv-nobreak' }} {{ $hvSheet ? 'ej-hv-sheet' : '' }}">
    <div class="ej-hv" data-hedge-voucher="{{ $hv['number'] }}">

        <div class="hv-row">
            @if ($hvHeader === 'text')
                <div class="hv-col" style="width:60%">
                    <span style="font-size:x-large"><b>{{ cfg('company_name') }}</b></span><br>
                    <div style="text-align:center">
                        <span style="font-size:small">
                            {{ $hvBranch->address ?? '' }}<br>
                            {{ $hvBranch->mobile_number ?? '' }}<br>
                            @if (\App\Support\PrintLocale::vat()){{ cfg('trn') }}<br>@endif
                        </span>
                    </div>
                </div>
                <div class="hv-title"><div>{{ pt('Hedge Voucher') }}</div></div>
            @else
                <div class="hv-col" style="width:32%">
                    <img src="{{ asset('assets/logo/'.$hvWideLogo.'.png') }}" width="80%" alt="">
                </div>
                <div class="hv-title" style="width:{{ $hvArLogoExists ? '36%' : '64%' }}"><br><div>{{ pt('Hedge Voucher') }}</div></div>
                @if ($hvArLogoExists)
                    <div class="hv-col" style="width:32%">
                        <img src="{{ asset('assets/logo/'.$hvArLogo.'.png') }}" width="100%" alt="">
                    </div>
                @endif
            @endif
        </div>

        <hr class="hv-rule">
        <br>

        <div class="hv-row">
            <div class="hv-col" style="width:49%;border: 1px solid black;border-radius:2%;min-height:120px;padding:1%">
                <span><b>{{ pt('Bill To') }}</b></span>
                <hr class="hv-rule" style="width:95%">
                <div>
                    <span>{{ $hvParty->party_name ?? '' }}<br></span>
                    <span>{{ $hvParty->contact_number ?? '' }}<br></span>
                    <span>@if (($hvParty->email ?? '') != ''){{ $hvParty->email }}<br>@endif</span>
                    <span>@if (\App\Support\PrintLocale::vat() && ($hvParty->trn ?? '') != ''){{ $hvParty->trn }}<br>@endif</span>
                </div>
            </div>

            <div class="hv-col" style="margin-inline-start:8%;margin-top:0%">
                <br>
                <i class="fa fa-receipt" aria-hidden="true"></i> | <b>{{ pt('Type') }}</b> : {{ pt($hv['title']) }}
                <br><br>
                <i class="fa fa-list-ol" aria-hidden="true"></i> | <b>{{ pt('Hedge Voucher #') }}</b> : {{ $hv['number'] }}
                <br><br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Hedge Voucher Date') }}</b> : {{ pdate($hvDocument->date, 'd/M/Y') }}
                <br><br>
                <i class="fa fa-calendar" aria-hidden="true"></i> | <b>{{ pt('Due Date') }}</b> : {{ $hvDueDate }}
                <br>
            </div>
        </div>

        <br>
        <div style="text-align: center;">
            @if (! empty($hv['ratemetal']))
            {{-- the hedge of a bill of one metal other than Gold: that metal's rate per pure gram, no ounce rate (App\Support\BillMetalRate) --}}
            | <span><font size="-1"><strong>{{ $hv['ratemetal'] }} {{ pt('Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; {{ \App\Support\BillMetalRate::currency() }} {{ number_format($hv['gramrate'], $hvAmountAccuracy) }}/{{ pt('pure g') }}</strong></font></span>
            @else
            | <span><font size="-1"><strong>{{ pt('Gold Rate @') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;$ {{ number_format($hv['ozrate'], $hvAmountAccuracy) }}/{{ pt('Oz') }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; AED {{ number_format($hv['gramrate'], $hvAmountAccuracy) }}/{{ pt('g') }}</strong></font></span>
            @endif
        </div>
        <br>

        <table class="hv-table">
            <tr style="border-bottom:1px solid black;background-color:grey">
                <td><strong>{{ pt('S/N') }}</strong></td>
                <td><strong>{{ pt('Desc') }}</strong></td>
                <td><strong>{{ pt('Pure Weight') }}</strong></td>
                <td><strong>{{ pt('Metal Amount') }}</strong></td>
            </tr>
            @foreach ($hv['rows'] as $hvRow)
                <tr @if ($loop->iteration == $hvFillerTo) style="border-bottom:1px solid black" @endif>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ pt($hvRow['desc']) }}</td>
                    <td>{{ number_format($hvRow['pweight'], $hvWeightAccuracy) }}</td>
                    <td>{{ number_format($hvRow['amount'], $hvAmountAccuracy) }}</td>
                </tr>
            @endforeach
            @for ($hvF = count($hv['rows']) + 1; $hvF <= $hvFillerTo; $hvF++)
                <tr @if ($hvF == $hvFillerTo) style="border-bottom:1px solid black" @endif>
                    <td>&nbsp;</td><td></td><td></td><td></td>
                </tr>
            @endfor
            <tr style="border-bottom:1px solid black;background-color:grey">
                <td colspan="2"><strong>{{ pt('Total') }}</strong></td>
                <td>{{ number_format($hv['pweight'], $hvWeightAccuracy) }}</td>
                <td>{{ number_format($hv['amount'], $hvAmountAccuracy) }}</td>
            </tr>
            <tr style="border:0px">
                <td colspan="4" class="hv-statement">
                    @if ($hvReverseCharge)
                        @include('print.partials.reverse-charge-statement')
                    @endif
                </td>
            </tr>
        </table>

        {{-- the document's stones (App\Support\Stones), apart from the fixing above: only when it has some --}}
        @if (! empty($hv['stones']))
            <table class="hv-table" data-hedge-voucher-stones>
                <tr style="border-bottom:1px solid black;background-color:grey">
                    <td><strong>{{ pt('Desc') }}</strong></td>
                    <td><strong>{{ pt('Gross Weight') }}</strong></td>
                    <td><strong>{{ pt('Stone Weight') }}</strong></td>
                    <td><strong>{{ pt('Net Weight') }}</strong></td>
                    <td><strong>{{ pt('Stone Rate') }} ({{ $hv['stones']['rate_currency'] }}/{{ pt('g') }})</strong></td>
                    <td><strong>{{ pt('Stone Value') }} ({{ $hv['stones']['currency'] }})</strong></td>
                </tr>
                @foreach ($hv['stones']['rows'] as $hvStone)
                    <tr>
                        <td>{{ $hvStone['desc'] }}</td>
                        <td>{{ number_format($hvStone['gweight'], $hvWeightAccuracy) }}</td>
                        <td>{{ number_format($hvStone['stone_weight'], $hvWeightAccuracy) }}</td>
                        <td>{{ number_format($hvStone['net_weight'], $hvWeightAccuracy) }}</td>
                        <td>{{ number_format($hvStone['stone_rate'], $hvAmountAccuracy) }}</td>
                        <td>{{ number_format($hvStone['stone_value'], $hvAmountAccuracy) }}</td>
                    </tr>
                @endforeach
                <tr style="border-bottom:1px solid black;background-color:grey">
                    <td><strong>{{ pt('Total') }}</strong></td>
                    <td>{{ number_format($hv['stones']['gweight'], $hvWeightAccuracy) }}</td>
                    <td>{{ number_format($hv['stones']['stone_weight'], $hvWeightAccuracy) }}</td>
                    <td>{{ number_format($hv['stones']['net_weight'], $hvWeightAccuracy) }}</td>
                    <td></td>
                    <td>{{ number_format($hv['stones']['stone_value'], $hvAmountAccuracy) }}</td>
                </tr>
            </table>
            <br>
        @endif

        {{-- the footer: the net effect of the whole document with its hedge on the party (DocumentHedgeVoucher::net()),
             the figures its statement ends with for this document, not the fixing's own debit / credit --}}
        <table class="hv-table" data-hedge-voucher-net>
            @foreach ($hv['net']['metals'] as $hvMetal)
                <tr style="border:0px;border-top: 1px solid black">
                    <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt(($hvMetal['credited'] ? 'Credited ' : 'Debited ').$hvMetal['label']) }}</strong></td>
                    <td colspan="1" style="border-bottom:1px solid black;">{{ number_format($hvMetal['pweight'], $hvWeightAccuracy) }}</td>
                    <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords((string) $hvWords->format(round($hvMetal['pweight'], $hvWeightAccuracy))) }}</td>
                </tr>
            @endforeach
            <tr style="border:0px;border-top: 1px solid black">
                <td colspan="1" style="border-bottom:1px solid black; border-inline-start: 1px solid black; background-color:grey"><strong>{{ pt(($hv['net']['money']['credited'] ? 'Credited' : 'Debited').' :currency', ['currency' => $hv['net']['currency']]) }}</strong></td>
                <td colspan="1" style="border-bottom:1px solid black;">{{ number_format($hv['net']['money']['amount'], $hvAmountAccuracy) }}</td>
                <td colspan="2" style="border-bottom:1px solid black;">{{ ucwords((string) $hvWords->format(round($hv['net']['money']['amount'], $hvAmountAccuracy))) }}</td>
            </tr>
        </table>

        <br><br><br><br><br>

        <div class="hv-row">
            <div class="hv-col" style="width:49%;text-align:center">
                <span style="float:inline-start">
                    &nbsp;--------------------------------------------------
                    <br>
                    <strong>{{ pt('Customer Signature') }}</strong>
                </span>
            </div>
            <div class="hv-col" style="width:50%;text-align:center">
                <span style="float:inline-end">
                    --------------------------------------------------
                    <br>
                    <strong>{{ pt('Authorized Signatory') }}</strong>
                </span>
            </div>
        </div>

        @if ($hvHeader !== 'text')
            <hr class="hv-rule">
            <div class="hv-row" style="text-align:center;">
                @if (($hvBranch->address ?? '') != ''){{ $hvBranch->address }}<br>@endif
                @if (($hvBranch->landline_number ?? '') != ''){{ $hvBranch->landline_number }}@endif
                @if (($hvBranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $hvBranch->mobile_number }}@endif
                @if (($hvBranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $hvBranch->email }}@endif
            </div>
        @endif

    </div>
    </div>
@endforeach
@endif
