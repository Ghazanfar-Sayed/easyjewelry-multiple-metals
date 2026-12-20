{{--
  The A4 sheet of an Income Debit / Credit document (Tax Invoice / Tax Credit Note / Income Debit Note / Income
  Credit Note), Classic /incomeprint and the panel's /admin/print/income/{id}. Needs $sheet (App\Support\IncomeDocument::sheet()).
  Plain CSS only (the panel prints must work offline); logical properties so a right-to-left print mirrors.
--}}
@php
    $acc = $sheet['accuracy'];
    $money = fn ($v) => number_format((float) $v, $acc);
    $rate = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.').'%';
    $doc = $sheet['document'];
@endphp
<style>
    .inc-book { background: #e5e7eb; padding: 8mm 0; font-family: "Segoe UI", Tahoma, Arial, sans-serif; color: #1f2937; }
    .inc-page {
        --accent: {{ $sheet['credit'] ? '#8b1e3f' : '#0f766e' }};
        --accent-soft: {{ $sheet['credit'] ? '#fbeff2' : '#ecf8f6' }};
        --line: #d1d5db;
        width: 210mm; min-height: 297mm; margin: 0 auto; padding: 12mm 14mm 10mm;
        background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .12);
        box-sizing: border-box; position: relative; font-size: 10pt; line-height: 1.45;
        display: flex; flex-direction: column;
    }
    .inc-page * { box-sizing: border-box; }
    .inc-num { font-variant-numeric: tabular-nums; text-align: end; white-space: nowrap; }
    .inc-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8mm; padding-bottom: 4mm; border-bottom: 3px solid var(--accent); }
    .inc-head .logo img { max-height: 22mm; max-width: 80mm; }
    .inc-company { text-align: end; font-size: 9pt; color: #4b5563; }
    .inc-company .name { font-size: 13pt; font-weight: 700; color: #111827; }
    .inc-company .name-ar { font-family: "XB Riyaz", Tahoma, sans-serif; font-size: 12pt; color: #111827; }
    .inc-company .trn { margin-top: 1mm; font-weight: 700; color: var(--accent); }
    .inc-title { display: flex; justify-content: space-between; align-items: center; margin: 6mm 0 5mm; padding: 4mm 5mm;
        background: var(--accent-soft); border-inline-start: 6px solid var(--accent); border-radius: 2mm; }
    .inc-title .en { font-size: 20pt; font-weight: 800; letter-spacing: .02em; color: var(--accent); text-transform: uppercase; }
    .inc-title .ar { font-family: "XB Riyaz", Tahoma, sans-serif; font-size: 17pt; font-weight: 700; color: var(--accent); direction: rtl; }
    .inc-title .sub { font-size: 8.5pt; color: #6b7280; letter-spacing: .08em; text-transform: uppercase; }
    .inc-info { display: flex; gap: 6mm; margin-bottom: 6mm; }
    .inc-box { flex: 1 1 0; border: 1px solid var(--line); border-radius: 2mm; padding: 3mm 4mm; }
    .inc-box h4 { margin: 0 0 2mm; font-size: 8pt; letter-spacing: .12em; text-transform: uppercase; color: var(--accent); }
    .inc-box .party { font-size: 12pt; font-weight: 700; color: #111827; }
    .inc-box table { width: 100%; border-collapse: collapse; }
    .inc-box td { padding: .6mm 0; vertical-align: top; }
    .inc-box td.k { color: #6b7280; width: 40%; }
    .inc-box td.v { font-weight: 600; text-align: end; }
    .inc-lines { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
    .inc-lines th { background: var(--accent); color: #fff; font-size: 8.5pt; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; padding: 2.2mm 2mm; text-align: start; }
    .inc-lines th.inc-num { text-align: end; }
    .inc-lines td { padding: 2mm; border-bottom: 1px solid var(--line); vertical-align: top; }
    .inc-lines tbody tr:nth-child(even) td { background: #f9fafb; }
    .inc-lines .acct { font-weight: 600; }
    .inc-lines .code { color: #6b7280; font-size: 8pt; }
    .inc-bottom { display: flex; gap: 6mm; align-items: flex-start; }
    .inc-bottom .left { flex: 1 1 0; }
    .inc-totals { width: 78mm; border-collapse: collapse; border: 1px solid var(--line); border-radius: 2mm; overflow: hidden; }
    .inc-totals td { padding: 1.8mm 3mm; }
    .inc-totals td:first-child { color: #4b5563; }
    .inc-totals tr.grand td { background: var(--accent); color: #fff; font-size: 12pt; font-weight: 800; }
    .inc-totals tr.base td { background: var(--accent-soft); font-weight: 700; color: #111827; }
    .inc-words { padding: 3mm 4mm; background: #f9fafb; border-radius: 2mm; border-inline-start: 3px solid var(--accent); margin-bottom: 3mm; }
    .inc-words .k, .inc-memo .k { display: block; font-size: 7.5pt; letter-spacing: .12em; text-transform: uppercase; color: #6b7280; }
    .inc-memo { padding: 0 4mm; }
    .inc-note { font-size: 8.5pt; color: #6b7280; margin-top: 3mm; }
    .inc-sign { display: flex; justify-content: space-between; gap: 10mm; margin-top: auto; padding-top: 14mm; }
    .inc-sign > div { flex: 1 1 0; text-align: center; position: relative; }
    .inc-sign .line { border-top: 1px solid #374151; padding-top: 1.5mm; font-size: 9pt; color: #374151; }
    .inc-sign .who { font-weight: 700; min-height: 5mm; margin-bottom: 1mm; }
    .inc-sign .stamp { position: absolute; bottom: 7mm; inset-inline-start: 50%; transform: translateX(-50%); max-height: 28mm; opacity: .85; }
    .inc-foot { margin-top: 6mm; padding-top: 2mm; border-top: 1px solid var(--line); display: flex; justify-content: space-between; font-size: 7.5pt; color: #6b7280; }
    @media print {
        .inc-book { background: none; padding: 0; }
        .inc-page { box-shadow: none; margin: 0; width: auto; min-height: 296mm; }
    }
    @page { size: A4 portrait; margin: 0; }
</style>

<div class="inc-book">
<div class="inc-page">

    {{-- company header --}}
    <div class="inc-head">
        <div class="logo">
            @if ($sheet['company']['logo'])
                <img src="{{ $sheet['company']['logo'] }}" alt="">
            @endif
        </div>
        <div class="inc-company">
            <div class="name">{{ $sheet['company']['name'] }}</div>
            @if ($sheet['company']['name_ar'] !== '')<div class="name-ar">{{ $sheet['company']['name_ar'] }}</div>@endif
            @if ($sheet['company']['address'] !== '')<div>{{ $sheet['company']['address'] }}</div>@endif
            @if (($sheet['branch']->landline_number ?? '') != '' || ($sheet['branch']->email ?? '') != '')
                <div>{{ trim(($sheet['branch']->landline_number ?? '').'  '.($sheet['branch']->email ?? '')) }}</div>
            @endif
            @if ($sheet['company']['trn'] !== '' || $sheet['tax'])
                <div class="trn">{{ pt('TRN') }}: {{ $sheet['company']['trn'] !== '' ? $sheet['company']['trn'] : '-' }}</div>
            @endif
        </div>
    </div>

    {{-- title --}}
    <div class="inc-title">
        <div>
            <div class="en">{{ pt($sheet['title']) }}</div>
            <div class="sub">{{ pt($sheet['direction']) }} · {{ $sheet['number'] }}</div>
        </div>
        <div class="ar">{{ $sheet['arabic'] }}</div>
    </div>

    {{-- party / document --}}
    <div class="inc-info">
        <div class="inc-box">
            <h4>{{ pt($sheet['credit'] ? 'Credit To' : 'Bill To') }}</h4>
            <div class="party">{{ $sheet['party']['name'] !== '' ? $sheet['party']['name'] : '-' }}</div>
            @if ($sheet['party']['address'] !== '')<div>{{ $sheet['party']['address'] }}</div>@endif
            <table>
                @if ($sheet['party']['phone'] !== '')
                    <tr><td class="k">{{ pt('Phone') }}</td><td class="v">{{ $sheet['party']['phone'] }}</td></tr>
                @endif
                @if ($sheet['party']['email'] !== '')
                    <tr><td class="k">{{ pt('Email') }}</td><td class="v">{{ $sheet['party']['email'] }}</td></tr>
                @endif
                @if ($sheet['party']['trn'] !== '' || $sheet['tax'])
                    <tr><td class="k">{{ pt($sheet['party']['trn_label']) }}</td><td class="v">{{ $sheet['party']['trn'] !== '' ? $sheet['party']['trn'] : '-' }}</td></tr>
                @endif
            </table>
        </div>
        <div class="inc-box">
            <h4>{{ pt('Document') }}</h4>
            <table>
                <tr><td class="k">{{ pt('Number') }}</td><td class="v">{{ $sheet['number'] }}</td></tr>
                <tr><td class="k">{{ pt('Date') }}</td><td class="v">{{ pdate($doc->date, 'd/M/Y') }}</td></tr>
                @if (trim((string) $doc->reference) !== '')
                    <tr><td class="k">{{ pt($sheet['credit'] ? 'Original document' : 'Reference') }}</td><td class="v">{{ $doc->reference }}</td></tr>
                @endif
                <tr><td class="k">{{ pt('Currency') }}</td><td class="v">{{ $sheet['currency'] }}</td></tr>
                @if ($sheet['foreign'])
                    <tr><td class="k">{{ pt('Exchange Rate') }}</td><td class="v">1 {{ $sheet['currency'] }} = {{ $sheet['rateText'] }} {{ $sheet['baseCurrency'] }}</td></tr>
                @endif
                <tr><td class="k">{{ pt('Branch') }}</td><td class="v">{{ $sheet['branchName'] }}</td></tr>
            </table>
        </div>
    </div>

    {{-- lines --}}
    <table class="inc-lines">
        <thead>
            <tr>
                <th style="width:6%">#</th>
                <th style="width:27%">{{ pt('Account') }}</th>
                <th>{{ pt('Description') }}</th>
                <th class="inc-num" style="width:14%">{{ pt('Amount') }}</th>
                <th class="inc-num" style="width:9%">{{ pt('VAT %') }}</th>
                <th class="inc-num" style="width:11%">{{ pt('VAT') }}</th>
                <th class="inc-num" style="width:14%">{{ pt('Total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sheet['lines'] as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="acct">{{ $line['account'] }}</td>
                    <td>{{ $line['memo'] !== '' ? $line['memo'] : '—' }}</td>
                    <td class="inc-num">{{ $money($line['subtotal']) }}</td>
                    <td class="inc-num">{{ $rate($line['rate']) }}<br><span class="code">{{ $line['code'] }}</span></td>
                    <td class="inc-num">{{ $money($line['vat']) }}</td>
                    <td class="inc-num"><b>{{ $money($line['total']) }}</b></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- words, memo, totals --}}
    <div class="inc-bottom">
        <div class="left">
            <div class="inc-words">
                <span class="k">{{ pt('Amount in Words') }}</span>
                {{ $sheet['words'] }}
            </div>
            @if (trim((string) $doc->memo) !== '')
                <div class="inc-memo">
                    <span class="k">{{ pt('Memo') }}</span>
                    {{ $doc->memo }}
                </div>
            @endif
            @if ($sheet['tax'] && $sheet['credit'])
                <div class="inc-note">{{ pt('This tax credit note reduces the output tax charged on the original supply.') }}</div>
            @endif
        </div>
        <table class="inc-totals">
            <tr><td>{{ pt('Subtotal') }}</td><td class="inc-num">{{ $money($sheet['subtotal']) }} {{ $sheet['currency'] }}</td></tr>
            <tr><td>{{ pt('VAT') }}</td><td class="inc-num">{{ $money($sheet['vat']) }} {{ $sheet['currency'] }}</td></tr>
            <tr class="grand"><td>{{ pt('Total') }}</td><td class="inc-num">{{ $money($sheet['total']) }} {{ $sheet['currency'] }}</td></tr>
            @if ($sheet['foreign'])
                @if ($sheet['tax'])
                    <tr class="base"><td>{{ pt('VAT in') }} {{ $sheet['baseCurrency'] }}</td><td class="inc-num">{{ number_format($sheet['vatBase'], 2) }} {{ $sheet['baseCurrency'] }}</td></tr>
                @endif
                <tr class="base"><td>{{ pt('Total in') }} {{ $sheet['baseCurrency'] }}</td><td class="inc-num">{{ $money($sheet['totalBase']) }} {{ $sheet['baseCurrency'] }}</td></tr>
            @endif
        </table>
    </div>

    {{-- signatures --}}
    <div class="inc-sign">
        <div>
            <div class="who">{{ $sheet['creator'] }}</div>
            <div class="line">{{ pt('Prepared by') }}</div>
        </div>
        <div>
            <div class="who"></div>
            <div class="line">{{ pt('Received by') }}</div>
        </div>
        <div>
            @if ($sheet['stamp'])<img class="stamp" src="{{ $sheet['stamp'] }}" alt="">@endif
            <div class="who"></div>
            <div class="line">{{ pt('Authorized Signatory') }}</div>
        </div>
    </div>

    <div class="inc-foot">
        <span>{{ $sheet['number'] }} · {{ pt($sheet['title']) }}</span>
        <span>{{ pt('Printed on') }} {{ pdate(time(), 'd/M/Y') }} {{ date('h:i A') }}</span>
    </div>

</div>
</div>
