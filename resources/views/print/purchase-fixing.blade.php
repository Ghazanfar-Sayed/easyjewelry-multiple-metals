{{-- /purchasefixingprint?id= and /admin/print/purchase-fixing/{id} — A4 print of a Fixing & Premium voucher
     (new, no legacy file). Header, party block, stamp and signatures like the other vouchers (the
     fixing hedge voucher / currency receipt): wide logo, company name, address, contacts and TRN.
     print.layout, no CDN, pt()/pdate() labels, logical CSS so the sheet mirrors itself right to left.
     Negative amounts print in parentheses, like the reference screenshot's Rounding "(0.32)".
     Owner's marked-up print (2026-12-12): titled "Purchase Fixing Voucher" (Buy) / "Sales Fixing Voucher" (Sell);
     Reference / Terms / Due Date, Add. Charges, the payments and Outstanding print only when they hold something;
     the Notes say what the voucher credits and debits the party with, in money and in grams. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $pfAbb = fn ($id) => (string) (DB::table('tbl_currency')->where('id', (int) $id)->value('currency_abbreviation') ?? '');
    $pfMoney = fn ($v) => ($v < 0 ? '(' : '').number_format(abs((float) $v), (int) $amount_accuracy).($v < 0 ? ')' : '');
    $pfRate = fn ($v) => number_format((float) $v, 8);
    $pfExch = fn ($v) => number_format((float) $v, (int) cfg('exchange_rate_accuracy'));
    $pfWeight = fn ($v) => number_format((float) $v, (int) $weight_accuracy);

    $sell = (int) ($rowfixing->position ?? 1) === \App\Models\PurchaseFixing::POSITION_SELL;
    $companyname = (string) cfg('company_name');
    $widelogo = cfg('widelogopicid') ? asset('assets/logo/'.cfg('widelogopicid').'.png') : null;
    $address = trim((string) ($rowbranch->address ?? '')) !== '' ? $rowbranch->address : cfg('company_address');
    $phones = array_filter([trim((string) ($rowbranch->landline_number ?? '')), trim((string) ($rowbranch->mobile_number ?? ''))]);
    $contacts = array_values(array_filter([
        trim((string) ($rowbranch->email ?? '')) !== '' ? pt('E-mail').': '.trim((string) $rowbranch->email) : null,
        $phones !== [] ? pt('Ph. No').': '.implode(' / ', $phones) : null,
    ]));
    $partyCountry = \App\Support\Countries::name(\App\Support\Countries::normalize($rowparty->country ?? ''));
    $stamppath = (int) $rowfixing->branch === 1 ? 'logo' : (in_array((int) $rowfixing->branch, [2, 3, 4], true) ? 'logo1' : 'logo');
    $words = trim((string) PrintLocale::spellout()->format(round(abs((float) $rowfixing->net_amount), (int) $amount_accuracy)));
    $baseAbb = $pfAbb(1);

    // the totals, two per row; a row the voucher leaves at nothing is not printed
    $pfPaid = abs((float) $rowfixing->cash_payment) + abs((float) $rowfixing->other_payment) > 0;
    $pfTotals = array_values(array_filter([
        ['Gross Amount', $rowfixing->gross_amount, false, true],
        ['Rounding', $rowfixing->rounding, false, true],
        ['Discount', $rowfixing->discount, false, true],
        ['Add. Charges', $rowfixing->additional_charges, false, abs((float) $rowfixing->additional_charges) > 0],
        ['Net Amount', $rowfixing->net_amount, true, true],
        ['Total Amount', $rowfixing->total, true, true],
        ['Cash Payment', $rowfixing->cash_payment, false, $pfPaid],
        ['Other Payment', $rowfixing->other_payment, false, $pfPaid],
        ['Outstanding', $rowfixing->outstanding, true, $pfPaid],
    ], fn (array $t) => $t[3]));

    // what the voucher posts on the party (App\Support\PurchaseFixingHedge + PurchaseFixingPremium): a Buy credits the
    // supplier with the net amount and debits them with the pure grams; a Sell the other way round
    $pfMoneyLine = $baseAbb.' '.$pfMoney($rowfixing->net_amount);
    $pfGramsLine = $pfWeight($rowfixing->pure_weight).' '.pt('GMS').' '.\App\Support\DocumentMetal::label($rowfixing->metal_type_id);
    $pfParty = trim((string) ($rowparty->party_name ?? ''));
    // stones (App\Support\PurchaseFixingStone): their weight, rate and value only print when the piece has some
    $pfStones = (float) ($rowfixing->stone_weight ?? 0) > 0 || abs((float) ($rowfixing->stone_value ?? 0)) > 0;
@endphp

@section('title'){{ $number }}@endsection

@push('toolbar')
    <button type="button" id="stampbtn">{{ pt('Stamp') }}</button>
@endpush

@push('head')
<style>
    body {
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        background-color: #DBD8D6;
        font: 10pt Arial, Helvetica, sans-serif;
        color: #111;
    }
    * {
        box-sizing: border-box;
        -moz-box-sizing: border-box;
    }
    .page {
        width: 210mm;
        min-height: 297mm;
        padding: 10mm 12mm;
        margin: 10mm auto;
        border: 1px #D3D3D3 solid;
        border-radius: 5px;
        background: white;
        box-shadow: 0 0 5px rgba(0, 0, 0, 0.1);
        display: flex;
        flex-direction: column;
    }
    @page { size: A4; margin: 0; }
    @media print {
        html, body {
            width: 210mm;
            height: 297mm;
            background: #fff;
        }
        .page {
            margin: 0;
            border: initial;
            border-radius: initial;
            box-shadow: none;
            width: initial;
            page-break-after: always;
        }
    }

    .pf-head { display: flex; align-items: flex-start; gap: 6mm; }
    .pf-logo { flex: 0 0 38%; }
    .pf-logo img { max-width: 100%; max-height: 26mm; }
    .pf-company { flex: 1 1 auto; text-align: end; font-size: 8.5pt; line-height: 1.35; }
    .pf-company .name { font-size: 17pt; font-weight: bold; letter-spacing: .02em; text-transform: uppercase; }
    .pf-company .title { margin-top: 2mm; font-size: 13pt; font-weight: bold; }
    .pf-rule { border: 0; border-top: 2px solid #111; margin: 3mm 0 4mm; }

    .pf-blocks { display: flex; gap: 6mm; align-items: stretch; }
    .pf-box { border: 1px solid #111; padding: 2.5mm 3mm; }
    .pf-party { flex: 0 0 55%; font-size: 9pt; line-height: 1.4; }
    .pf-party .label { font-size: 8pt; color: #444; }
    .pf-party .name { font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #111; margin: -2.5mm -3mm 2mm; padding: 2mm 3mm; }
    .pf-doc { flex: 1 1 auto; font-size: 9pt; }
    .pf-doc table { width: 100%; border-collapse: collapse; }
    .pf-doc th { text-align: start; font-weight: bold; padding: .6mm 0; vertical-align: top; white-space: nowrap; }
    .pf-doc td { text-align: end; padding: .6mm 0; vertical-align: top; }
    .pf-doc tr.first th, .pf-doc tr.first td { border-bottom: 1px solid #111; padding-bottom: 1.5mm; }
    .pf-doc tr.after-first th, .pf-doc tr.after-first td { padding-top: 1.5mm; }

    .pf-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4mm;
    }
    .pf-table th, .pf-table td {
        border: 1px solid #333;
        padding: 1.5mm 2mm;
        font-size: 9pt;
        text-align: end;
    }
    .pf-table th {
        background: #eee;
    }

    .pf-words { display: flex; gap: 6mm; justify-content: space-between; margin-top: 3mm; font-size: 9pt; }
    .pf-words .net { white-space: nowrap; font-weight: bold; }
    .pf-words .net span { display: inline-block; min-width: 32mm; text-align: end; border-bottom: 3px double #111; margin-inline-start: 3mm; }
    .pf-notes { margin-top: 3mm; font-size: 9pt; }
    .pf-entries { border-collapse: collapse; margin-top: 1.5mm; min-width: 60%; }
    .pf-entries th, .pf-entries td { padding: .8mm 3mm .8mm 0; text-align: start; font-size: 9pt; }
    .pf-entries tr:first-child th { font-size: 8pt; color: #444; border-bottom: 1px solid #111; }
    .pf-entries td { text-align: end; white-space: nowrap; }

    .pf-signs { margin-top: auto; padding-top: 8mm; }
    .pf-for { text-align: end; font-size: 9pt; position: relative; min-height: 18mm; }
    .pf-for #stamp { position: absolute; inset-inline-end: 8mm; top: 3mm; display: none; }
    .pf-for #stamp img { width: 32mm; opacity: .85; }
    .pf-sign-row { display: flex; justify-content: space-between; gap: 6mm; margin-top: 10mm; font-size: 9pt; }
    .pf-sign { flex: 1 1 0; text-align: center; }
    .pf-sign .line { border-top: 1px solid #111; padding-top: 1mm; font-weight: bold; }
    .pf-sign .who { min-height: 5mm; }
</style>
@endpush

@section('content')
    <div class="book">
        <div class="page">

            {{-- company header --}}
            <div class="pf-head">
                <div class="pf-logo">@if ($widelogo)<img src="{{ $widelogo }}" alt="">@endif</div>
                <div class="pf-company">
                    <div class="name">{{ $companyname }}</div>
                    @if (trim((string) $address) !== '')<div>{{ $address }}</div>@endif
                    @if ($contacts !== [])<div>{{ implode(', ', $contacts) }}</div>@endif
                    @if (trim((string) cfg('trn')) !== '')<div>{{ pt('TRN No') }}: {{ cfg('trn') }}</div>@endif
                    <div class="title">{{ pt($sell ? 'Sales Fixing Voucher' : 'Purchase Fixing Voucher') }}</div>
                </div>
            </div>
            <hr class="pf-rule">

            {{-- party and document --}}
            <div class="pf-blocks">
                <div class="pf-box pf-party">
                    <div class="name"><span class="label">{{ pt($sell ? 'Customer' : 'Supplier') }}:</span> {{ $rowparty->party_name ?? '' }}</div>
                    @if (trim((string) ($rowparty->address ?? '')) !== '')<div>{!! nl2br(e($rowparty->address)) !!}</div>@endif
                    @if (trim((string) ($rowparty->city ?? '')) !== '')<div>{{ mb_strtoupper($rowparty->city) }}</div>@endif
                    @if ($partyCountry !== '')<div>{{ mb_strtoupper($partyCountry) }}</div>@endif
                    @if (trim((string) ($rowparty->contact_number ?? '')) !== '')<div><b>{{ pt('Phone') }}:</b> {{ $rowparty->contact_number }}</div>@endif
                    @if (trim((string) ($rowparty->email ?? '')) !== '')<div><b>{{ pt('E-mail') }}:</b> {{ $rowparty->email }}</div>@endif
                    @if (trim((string) ($rowparty->trn ?? '')) !== '')<div><b>{{ pt('TRN No') }}:</b> {{ $rowparty->trn }}</div>@endif
                </div>

                <div class="pf-box pf-doc">
                    <table>
                        <tr class="first"><th>{{ pt('Document No') }}:</th><td><b>{{ $number }}</b></td></tr>
                        <tr class="after-first"><th>{{ pt('Document Date') }}:</th><td>{{ pdate($rowfixing->date) }}</td></tr>
                        <tr><th>{{ pt('Position') }}:</th><td>{{ pt(\App\Models\PurchaseFixing::positionLabel($rowfixing->position ?? 1)) }}</td></tr>
                        <tr><th>{{ pt('Fixing Type') }}:</th><td>{{ pt(\App\Models\PurchaseFixing::typeLabel($rowfixing->fixing_type)) }}</td></tr>
                        <tr><th>{{ pt('Metal') }}:</th><td>{{ \App\Support\DocumentMetal::label($rowfixing->metal_type_id) }}</td></tr>
                        <tr><th>{{ pt('Branch') }}:</th><td>{{ $rowbranch->name ?? '' }}</td></tr>
                    </table>
                </div>
            </div>

            <table class="pf-table">
                @if (trim((string) ($rowfixing->reference_number ?? '')) !== '' || $rowfixing->reference_date)
                <tr>
                    <th>{{ pt('Reference No') }}</th>
                    <td>{{ $rowfixing->reference_number ?? '' }}</td>
                    <th>{{ pt('Reference Date') }}</th>
                    <td>{{ $rowfixing->reference_date ? pdate($rowfixing->reference_date) : '' }}</td>
                </tr>
                @endif
                @if (trim((string) ($rowfixing->terms_of_payment ?? '')) !== '' || $rowfixing->due_date)
                <tr>
                    <th>{{ pt('Terms of Payment') }}</th>
                    <td>{{ $rowfixing->terms_of_payment ?? '' }}</td>
                    <th>{{ pt('Due Date') }}</th>
                    <td>{{ $rowfixing->due_date ? pdate($rowfixing->due_date) : '' }}</td>
                </tr>
                @endif
                <tr>
                    <th>{{ pt('Currency') }}</th>
                    <td colspan="3">{{ $pfAbb($rowfixing->currency) }} @ {{ $pfExch($rowfixing->exchangerate) }}</td>
                </tr>
            </table>

            <table class="pf-table">
                <tr>
                    <th>{{ pt('Metal Rate') }}</th>
                    <td>{{ $pfRate($rowfixing->metal_rate) }} {{ $pfAbb($rowfixing->rate_currency) }} @ {{ $pfExch($rowfixing->metal_rate_exch) }} / {{ $rowfixing->rate_uom }}</td>
                    <th>{{ pt('Metal Rate') }} ({{ $baseAbb }}/g)</th>
                    <td>{{ $pfRate($rowfixing->metal_rate_aed) }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Premium Rate') }}</th>
                    <td>{{ $pfRate($rowfixing->premium_rate) }} {{ $pfAbb($rowfixing->premium_currency) }} @ {{ $pfExch($rowfixing->premium_exch) }} / {{ $rowfixing->premium_uom }}</td>
                    <th>{{ pt('Premium Rate') }} ({{ $baseAbb }}/g)</th>
                    <td>{{ $pfRate($rowfixing->premium_rate_aed) }}</td>
                </tr>
                @if ($pfStones)
                <tr>
                    <th>{{ pt('Stone Rate') }} ({{ $baseAbb }}/g)</th>
                    <td>{{ $pfRate($rowfixing->stone_rate) }}</td>
                    <th>{{ pt('Stone Value') }} ({{ $baseAbb }})</th>
                    <td>{{ $pfWeight($rowfixing->stone_weight) }} {{ pt('GMS') }} &times; {{ $pfRate($rowfixing->stone_rate) }} = <b>{{ $pfMoney($rowfixing->stone_value) }}</b></td>
                </tr>
                @endif
            </table>

            <table class="pf-table">
                <tr>
                    <th>{{ pt('Gross Weight (GMS)') }}</th>
                    @if ($pfStones)
                    <th>{{ pt('Stone Weight (GMS)') }}</th>
                    <th>{{ pt('Net Weight (GMS)') }}</th>
                    @endif
                    <th>{{ pt('Actual Pure Wt. (GMS)') }}</th>
                    <th>{{ pt('Metal Value') }} ({{ $baseAbb }})</th>
                    <th>{{ pt('Premium Value') }} ({{ $baseAbb }})</th>
                    @if ($pfStones)
                    <th>{{ pt('Stone Value') }} ({{ $baseAbb }})</th>
                    @endif
                    <th>{{ pt('Total Amount') }} ({{ $baseAbb }})</th>
                </tr>
                <tr>
                    <td>{{ $pfWeight($rowfixing->gross_weight) }}</td>
                    @if ($pfStones)
                    <td>{{ $pfWeight($rowfixing->stone_weight) }}</td>
                    <td>{{ $pfWeight($rowfixing->net_weight) }}</td>
                    @endif
                    <td>{{ $pfWeight($rowfixing->pure_weight) }}</td>
                    <td>{{ $pfMoney($rowfixing->metal_value) }}</td>
                    <td>{{ $pfMoney($rowfixing->premium_value) }}</td>
                    @if ($pfStones)
                    <td>{{ $pfMoney($rowfixing->stone_value) }}</td>
                    @endif
                    <td><b>{{ $pfMoney($rowfixing->gross_amount) }}</b></td>
                </tr>
            </table>

            <table class="pf-table">
                @foreach (array_chunk($pfTotals, 2) as $pfRow)
                <tr>
                    @foreach ($pfRow as [$pfLabel, $pfValue, $pfBold])
                    <th>{{ pt($pfLabel) }} ({{ $baseAbb }})</th>
                    <td @if (count($pfRow) === 1) colspan="3" @endif>@if ($pfBold)<b>{{ $pfMoney($pfValue) }}</b>@else{{ $pfMoney($pfValue) }}@endif</td>
                    @endforeach
                </tr>
                @endforeach
            </table>

            <div class="pf-words">
                <div><b>{{ pt('Amount in Words') }}:</b> {{ $baseAbb }} {{ ucwords($words) }} {{ pt('Only') }}</div>
                <div class="net">{{ pt('Net Amount') }} <span>{{ $pfMoney($rowfixing->net_amount) }}</span></div>
            </div>

            <div class="pf-notes">
                <b>{{ pt('Notes') }}:</b>@if ($rowfixing->memo) {{ $rowfixing->memo }}@endif
                <table class="pf-entries">
                    <tr><th></th><th>{{ pt('Amount') }}</th><th>{{ pt('Quantity') }}</th></tr>
                    <tr>
                        <th>{{ pt('Credited') }} &mdash; {{ $pfParty }}</th>
                        <td>{{ $sell ? '—' : $pfMoneyLine }}</td>
                        <td>{{ $sell ? $pfGramsLine : '—' }}</td>
                    </tr>
                    <tr>
                        <th>{{ pt('Debited') }} &mdash; {{ $pfParty }}</th>
                        <td>{{ $sell ? $pfMoneyLine : '—' }}</td>
                        <td>{{ $sell ? '—' : $pfGramsLine }}</td>
                    </tr>
                </table>
            </div>

            {{-- signatures --}}
            <div class="pf-signs">
                <div class="pf-for">
                    {{ pt('For') }}, <b>{{ mb_strtoupper($companyname) }}</b>
                    <div id="stamp"><img src="{{ stampurl($stamppath) }}" alt=""></div>
                </div>
                <div class="pf-sign-row">
                    <div class="pf-sign"><div class="who"></div><div class="line">{{ pt($sell ? 'Customer Signature' : 'Supplier Signature') }}</div></div>
                    <div class="pf-sign"><div class="who"></div><div class="line">{{ pt('Checked By') }}</div></div>
                    <div class="pf-sign"><div class="who">{{ mb_strtoupper((string) (fetchusername($rowfixing->creator) ?? '')) }}</div><div class="line">{{ pt('Prepared By') }}</div></div>
                    <div class="pf-sign"><div class="who"></div><div class="line">{{ pt('Authorised Signatory') }}</div></div>
                </div>
            </div>

        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn')?.addEventListener('click', function () {
        var s = document.getElementById('stamp');
        s.style.display = s.style.display === 'block' ? 'none' : 'block';
    });
</script>
@endpush
