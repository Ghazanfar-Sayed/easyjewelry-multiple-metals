{{-- Sales Fixing Hedge Voucher (SFS…) / Purchase Fixing Hedge Voucher (PFS…) of a metal fixing.
     One sheet for both UIs: /admin/print/hedge-voucher/{source}/{id} (Print\FixingHedgeVoucherController)
     and the Classic /fixinghedgevoucher?source=&id= (Pages\FixinghedgevoucherController); every figure
     comes from App\Support\HedgeFixingVoucher::build(). Port-era document (no legacy print): the layout
     follows the client's printed voucher, plus the party balance and the customer message box.
     Labels through pt(), dates through pdate(), logical CSS so the sheet mirrors itself right to left. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $companyname = (string) cfg('company_name');
    $widelogo = cfg('widelogopicid') ? asset('assets/logo/'.cfg('widelogopicid').'.png') : null;
    $address = trim((string) ($branch->address ?? '')) !== '' ? $branch->address : cfg('company_address');
    $phones = array_filter([trim((string) ($branch->landline_number ?? '')), trim((string) ($branch->mobile_number ?? ''))]);
    $contacts = array_values(array_filter([
        trim((string) ($branch->email ?? '')) !== '' ? pt('E-mail').': '.trim((string) $branch->email) : null,
        $phones !== [] ? pt('Ph. No').': '.implode(' / ', $phones) : null,
    ]));
    $money = fn ($v) => number_format((float) $v, $amountaccuracy);
    $grams = fn ($v) => number_format((float) $v, $weightaccuracy);
    $drcr = fn (float $v) => abs($v) < 0.0000001 ? '' : pt($v > 0 ? 'Dr' : 'Cr');
    $sell = $type === \App\Support\HedgeFixingVoucher::SELL;
    $moneyEntry = $sell ? pt('Debited') : pt('Credited');
    $gramEntry = $sell ? pt('Credited') : pt('Debited');
    $manyMetals = count($metals) > 1;
@endphp

@section('title', $number)
@section('toolbar-title', pt($title).' '.$number)

@push('toolbar')
    <button type="button" id="stampbtn">{{ pt('Stamp') }}</button>
@endpush

@push('head')
<style>
    body { margin: 0; background: #DBD8D6; font: 10pt Arial, Helvetica, sans-serif; color: #111; }
    * { box-sizing: border-box; }
    .page {
        width: 210mm;
        min-height: 297mm;
        padding: 10mm 12mm;
        margin: 10mm auto;
        background: #fff;
        border: 1px solid #D3D3D3;
        border-radius: 5px;
        box-shadow: 0 0 5px rgba(0, 0, 0, .1);
        display: flex;
        flex-direction: column;
    }
    @page {
        size: A4;
        margin: 8mm 0 10mm 0;
        @bottom-right {
            content: "{{ pt('Page') }} " counter(page) " {{ pt('of') }} " counter(pages);
            font: 8pt Arial, Helvetica, sans-serif;
            margin-inline-end: 12mm;
        }
    }
    @media print {
        body { background: #fff; }
        .page { width: auto; min-height: 0; margin: 0; padding: 0 12mm; border: 0; border-radius: 0; box-shadow: none; }
        .screen-only { display: none !important; }
    }

    .hv-head { display: flex; align-items: flex-start; gap: 6mm; }
    .hv-logo { flex: 0 0 38%; }
    .hv-logo img { max-width: 100%; max-height: 26mm; }
    .hv-company { flex: 1 1 auto; text-align: end; font-size: 8.5pt; line-height: 1.35; }
    .hv-company .name { font-size: 17pt; font-weight: bold; letter-spacing: .02em; text-transform: uppercase; }
    .hv-company .title { margin-top: 2mm; font-size: 11pt; font-weight: bold; font-style: italic; }
    .hv-rule { border: 0; border-top: 2px solid #111; margin: 3mm 0 4mm; }

    .hv-blocks { display: flex; gap: 6mm; align-items: stretch; }
    .hv-box { border: 1px solid #111; padding: 2.5mm 3mm; }
    .hv-party { flex: 0 0 55%; font-size: 9pt; line-height: 1.4; }
    .hv-party .name { font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #111; margin: -2.5mm -3mm 2mm; padding: 2mm 3mm; }
    .hv-doc { flex: 1 1 auto; font-size: 9pt; }
    .hv-doc table { width: 100%; border-collapse: collapse; }
    .hv-doc th { text-align: start; font-weight: bold; padding: .6mm 0; vertical-align: top; white-space: nowrap; }
    .hv-doc td { text-align: end; padding: .6mm 0; vertical-align: top; }
    .hv-doc tr.first th, .hv-doc tr.first td { border-bottom: 1px solid #111; padding-bottom: 1.5mm; }
    .hv-doc tr.after-first th, .hv-doc tr.after-first td { padding-top: 1.5mm; }

    .hv-lines { width: 100%; border-collapse: collapse; margin-top: 5mm; font-size: 9pt; }
    .hv-lines th { border: 1px solid #111; background: #f0f0f0; padding: 1.5mm 2mm; font-weight: bold; text-align: start; vertical-align: top; }
    .hv-lines th small { display: block; font-weight: normal; font-size: 7.5pt; }
    .hv-lines td { border-inline: 1px solid #111; padding: 1.2mm 2mm; vertical-align: top; }
    .hv-lines td.num, .hv-lines th.num { text-align: end; }
    .hv-lines tr.filler td { height: 62mm; }
    .hv-lines .hv-sub { font-size: 8pt; color: #444; margin-top: .5mm; }
    .hv-lines tfoot td { border: 1px solid #111; font-weight: bold; padding: 1.5mm 2mm; }

    .hv-words { display: flex; gap: 6mm; justify-content: space-between; margin-top: 3mm; font-size: 9pt; }
    .hv-words .net { white-space: nowrap; font-weight: bold; }
    .hv-words .net span { display: inline-block; min-width: 32mm; text-align: end; border-bottom: 3px double #111; margin-inline-start: 3mm; }
    .hv-notes { margin-top: 2mm; font-size: 9pt; }

    .hv-entries { display: flex; gap: 6mm; margin-top: 4mm; align-items: flex-start; }
    .hv-entry { border-collapse: collapse; font-size: 9pt; flex: 0 0 auto; }
    .hv-entry th, .hv-entry td { border: 1px solid #111; padding: 1.5mm 3mm; text-align: start; }
    .hv-entry th { background: #f0f0f0; min-width: 22mm; }
    .hv-entry td { min-width: 42mm; font-weight: bold; }

    .hv-balance { flex: 1 1 auto; font-size: 8.5pt; }
    .hv-balance table { width: 100%; border-collapse: collapse; }
    .hv-balance caption { text-align: start; font-weight: bold; padding-bottom: 1mm; }
    .hv-balance th, .hv-balance td { border: 1px solid #999; padding: 1mm 2mm; text-align: start; }
    .hv-balance td.num { text-align: end; white-space: nowrap; }
    .hv-balance td.side { width: 9mm; text-align: center; font-weight: bold; }

    .hv-message { border: 1.5px solid #111; border-radius: 2mm; padding: 2.5mm 3.5mm; margin-top: 5mm; font-size: 9pt; white-space: pre-line; }

    .hv-signs { margin-top: auto; padding-top: 8mm; }
    .hv-for { text-align: end; font-size: 9pt; position: relative; min-height: 18mm; }
    .hv-for #stamp { position: absolute; inset-inline-end: 8mm; top: 3mm; display: none; }
    .hv-for #stamp img { width: 32mm; opacity: .85; }
    .hv-sign-row { display: flex; justify-content: space-between; gap: 6mm; margin-top: 10mm; font-size: 9pt; }
    .hv-sign { flex: 1 1 0; text-align: center; }
    .hv-sign .line { border-top: 1px solid #111; padding-top: 1mm; font-weight: bold; }
    .hv-sign .who { min-height: 5mm; }
    .hv-pageno { text-align: end; font-size: 8pt; margin-top: 2mm; }
</style>
@endpush

@section('content')
<div class="page" id="hv-page">

    {{-- company header --}}
    <div class="hv-head">
        <div class="hv-logo">@if ($widelogo)<img src="{{ $widelogo }}" alt="">@endif</div>
        <div class="hv-company">
            <div class="name">{{ $companyname }}</div>
            @if (trim((string) $address) !== '')<div>{{ $address }}</div>@endif
            @if ($contacts !== [])<div>{{ implode(', ', $contacts) }}</div>@endif
            @if (PrintLocale::vat() && trim((string) cfg('trn')) !== '')<div>{{ pt('TRN No') }}: {{ cfg('trn') }}</div>@endif
            <div class="title">{{ pt($title) }}</div>
        </div>
    </div>
    <hr class="hv-rule">

    {{-- party and document --}}
    <div class="hv-blocks">
        <div class="hv-box hv-party">
            <div class="name">{{ $party->party_name ?? '' }}</div>
            @if (trim((string) ($party->address ?? '')) !== '')<div>{!! nl2br(e($party->address)) !!}</div>@endif
            @if (trim((string) ($party->city ?? '')) !== '')<div>{{ mb_strtoupper($party->city) }}</div>@endif
            @if ($partyCountry !== '')<div>{{ mb_strtoupper($partyCountry) }}</div>@endif
            @if (trim((string) ($party->contact_number ?? '')) !== '')<div><b>{{ pt('Phone') }}:</b> {{ $party->contact_number }}</div>@endif
            @if (PrintLocale::vat() && trim((string) ($party->trn ?? '')) !== '')<div><b>{{ pt('TRN No') }}:</b> {{ $party->trn }}</div>@endif
        </div>

        <div class="hv-box hv-doc">
            <table>
                <tr class="first"><th>{{ pt('Document No') }}:</th><td>{{ $number }}</td></tr>
                <tr class="after-first"><th>{{ pt('Document Date') }}:</th><td>{{ pdate($date, 'd/m/Y') }}</td></tr>
                <tr><th>{{ pt('Reference No') }}:</th><td>{{ $reference }}</td></tr>
                <tr><th>{{ pt('Reference Date') }}:</th><td>{{ pdate($referenceDate, 'd/m/Y') }}</td></tr>
                <tr><th>{{ pt('Due Date') }}:</th><td>{{ $dueDate ? pdate($dueDate, 'd/m/Y') : '' }}</td></tr>
                <tr>
                    <th>{{ pt('Metal Rate') }}:</th>
                    <td>
                        @foreach ($rates as $rate)
                            <div>@if ($manyMetals)<b>{{ $rate['metal'] }}</b> @endif USD {{ $money($rate['oz']) }} {{ pt('per OZ') }}</div>
                            <div>{{ $baseabb }} {{ $money($rate['gram']) }} {{ pt('per GMS') }}</div>
                        @endforeach
                    </td>
                </tr>
            </table>
        </div>
    </div>

    {{-- lines: one per fixing (one per metal of a hedged document) --}}
    <table class="hv-lines">
        <thead>
            <tr>
                <th style="width:10mm">{{ pt('Sr No.') }}</th>
                <th>{{ pt('Description') }}</th>
                <th class="num" style="width:34mm">{{ pt('Pure Weight') }}<small>{{ pt('Gms.') }}</small></th>
                <th class="num" style="width:28mm">{{ pt('Metal Rate') }}<small>{{ $baseabb }} {{ pt('per GMS') }}</small></th>
                <th class="num" style="width:36mm">{{ pt('Total Value') }}<small>{{ $currencyabb }}</small></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        {{ $line['description'] }}
                        @if (count($lines) === 1 && $stones !== [])
                            @foreach ($stones as $stone)
                                <div class="hv-sub">{{ pt('Gross Weight') }} {{ $grams($stone['gross']) }} &minus; {{ pt('Stone Weight') }} {{ $grams($stone['stone']) }} = {{ pt('Net Weight') }} {{ $grams($stone['net']) }} {{ pt('GMS') }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="num">{{ $grams($line['pweight']) }}</td>
                    <td class="num">{{ $money($line['rate']) }}</td>
                    <td class="num">{{ $money($line['amount']) }}</td>
                </tr>
            @endforeach
            {{-- the stones of a Fixing & Premium voucher: weight x rate per gram, their value apart from the metal --}}
            @foreach ($stones as $stone)
                <tr class="hv-stone">
                    <td>{{ count($lines) + $loop->iteration }}</td>
                    <td>{{ pt('STONES') }} &mdash; {{ $grams($stone['stone']) }} {{ pt('GMS') }} @ {{ $baseabb }} {{ $money($stone['rate']) }} {{ pt('per GMS') }}</td>
                    <td class="num"></td>
                    <td class="num">{{ $money($stone['rate']) }}</td>
                    <td class="num">{{ $money($stone['amount']) }}</td>
                </tr>
            @endforeach
            <tr class="filler"><td></td><td></td><td></td><td></td><td></td></tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">{{ pt('Total') }}</td>
                <td class="num">{{ $grams(array_sum(array_column($lines, 'pweight'))) }}</td>
                <td></td>
                <td class="num">{{ $money($total) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="hv-words">
        <div><b>{{ pt('In Words') }}:</b> {{ $words }}</div>
        <div class="net">{{ pt('Net Amount') }} {{ $currencyabb }}<span>{{ $money($net) }}</span></div>
    </div>
    @if ($notes !== '')
        <div class="hv-notes"><b>{{ pt('Notes') }}:</b> {{ $notes }}</div>
    @endif

    {{-- the account entries (exact figures) and the party's balance including this voucher --}}
    <div class="hv-entries">
        <table class="hv-entry">
            <tr><th>{{ $moneyEntry }}</th><td>{{ $currencyabb }} {{ $money($total) }}</td></tr>
            @foreach ($metals as $metal => $weight)
                <tr><th>{{ $gramEntry }}</th><td>{{ $grams($weight) }} {{ pt('GMS') }}@if ($manyMetals) {{ mb_strtoupper(\App\Support\Metal::label($metal)) }}@endif</td></tr>
            @endforeach
        </table>

        <div class="hv-balance">
            <table>
                <caption>{{ pt('Balance as of') }} {{ $balances['at'] }}</caption>
                <tr>
                    <th>{{ pt('Cash') }} ({{ $balances['cash']['currency'] ?: $currencyabb }})</th>
                    <td class="num">{{ $money(abs($balances['cash']['amount'])) }}</td>
                    <td class="side">{{ $drcr($balances['cash']['amount']) }}</td>
                </tr>
                @foreach ($balances['metals'] as $row)
                    <tr>
                        <th>{{ $row['metal'] }} ({{ pt('GMS') }})</th>
                        <td class="num">{{ $grams(abs($row['grams'])) }}</td>
                        <td class="side">{{ $drcr($row['grams']) }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    </div>

    @if ($message !== '')
        <div class="hv-message">{{ $message }}</div>
    @endif

    {{-- signatures --}}
    <div class="hv-signs">
        <div class="hv-for">
            {{ pt('For') }}, <b>{{ mb_strtoupper($companyname) }}</b>
            <div id="stamp"><img src="{{ stampurl($stamppath) }}" alt=""></div>
        </div>
        <div class="hv-sign-row">
            <div class="hv-sign"><div class="who"></div><div class="line">{{ pt('Received By') }}</div></div>
            <div class="hv-sign"><div class="who"></div><div class="line">{{ pt('Checked By') }}</div></div>
            <div class="hv-sign"><div class="who">{{ mb_strtoupper($preparedBy) }}</div><div class="line">{{ pt('Prepared By') }}</div></div>
            <div class="hv-sign"><div class="who"></div><div class="line">{{ pt('Authorised Signatory') }}</div></div>
        </div>
        {{-- on screen; the printed pages number themselves (@page @bottom-right) --}}
        <div class="hv-pageno screen-only">{{ pt('Page') }} <span id="hv-page-no">1</span> {{ pt('of') }} <span id="hv-page-count">1</span></div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn')?.addEventListener('click', function () {
        var s = document.getElementById('stamp');
        s.style.display = s.style.display === 'block' ? 'none' : 'block';
    });
    // the screen footer: how many A4 pages the sheet takes (277 mm of content per page)
    (function () {
        var page = document.getElementById('hv-page');
        var mm = page.offsetWidth / 210;
        var count = Math.max(1, Math.ceil((page.scrollHeight - 20 * mm) / (277 * mm)));
        document.getElementById('hv-page-count').textContent = count;
    })();
</script>
@endpush
