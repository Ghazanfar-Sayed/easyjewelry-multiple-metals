{{-- /admin/print/party-statement/{party}?fromdate&todate — print sheet of the Filament
     "Party Statement" report page (legacy partystatement.php / partystatement1.php, whose
     only print path was the DataTables / jsPDF export button).

     The figures come from App\Filament\Pages\Reports\PartyStatement::build(), so the sheet and
     the page can never drift apart. A4 landscape, plain CSS, no CDN library.

     The printed sheet leaves out the gross weight (debit / credit / balance and the closing gross
     balance): it shows the pure weight and the amount only. The screen still has the gross columns.

     It prints the open tab (PartyStatement::printSheet(), `$print`):
      - 'combined' (one metal, no tab bar): each metal's pure weight and the amount side by side;
      - 'all' ("All metals"): the currency ledger, then every metal's grams, then the summary;
      - 'metal' (a metal tab): that metal's grams only - money lives on "All metals" only. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $weight = (int) $weight_accuracy;
    $amount = (int) $amount_accuracy;

    $drcr = fn (float $v) => pt($v < 0 ? 'CR' : 'DR');
    $w = fn ($v) => number_format((float) $v, $weight).' '.pt('g');
    // Row types of PartyStatement::build(): fixed texts plus "Trading Buy|Sell <qty> Ounce(s) @<rate>".
    $typelabel = function (string $type): string {
        if (preg_match('/^Trading (Buy|Sell) (.+) Ounce\(s\) @(.+)$/', $type, $m)) {
            return pt('Trading '.$m[1].' :quantity Ounce(s) @:rate', ['quantity' => $m[2], 'rate' => $m[3]]);
        }

        return pt(trim($type));
    };
    $a = fn ($v) => number_format((float) $v, $amount).' '.$currencyabb;
@endphp

@section('title', pt('Statement - :name', ['name' => $partyname]))

@section('toolbar-title', $title)

@push('head')
<style>
    html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

    body {
        margin: 0;
        padding: 0;
        background-color: #DBD8D6;
        font: 9pt "Tahoma", Arial, Helvetica, sans-serif;
    }
    * { box-sizing: border-box; }

    .page {
        width: 297mm;
        min-height: 210mm;
        padding: 8mm;
        margin: 8mm auto;
        border: 1px #D3D3D3 solid;
        border-radius: 5px;
        background: white;
        box-shadow: 0 0 5px rgba(0, 0, 0, 0.1);
    }

    @page { size: A4 landscape; margin: 0; }

    @media print {
        html, body { width: 297mm; background: white; }
        .page {
            margin: 0;
            border: initial;
            border-radius: initial;
            width: initial;
            min-height: initial;
            box-shadow: initial;
        }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    }

    .head { width: 100%; border: 0; border-collapse: collapse; margin-bottom: 4mm; }
    .head td { border: 0; vertical-align: top; padding: 0; }
    .head img { max-height: 22mm; max-width: 70mm; }
    .head .right { text-align: end; }
    .doctitle { font-size: 15pt; font-weight: bold; letter-spacing: .06em; }
    .meta { line-height: 1.6; }

    table.statement {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #000;
        table-layout: fixed;
    }
    table.statement th,
    table.statement td {
        border: 1px solid #000;
        padding: 2px 4px;
        line-height: 1.3;
    }
    table.statement thead th {
        background-color: #e6e6e6;
        text-align: center;
        vertical-align: middle;
        font-weight: bold;
    }
    table.statement tfoot th {
        background-color: #f3f3f3;
        text-align: center;
        font-weight: bold;
    }
    table.statement td.num { text-align: end; white-space: nowrap; }
    table.statement tbody tr.opening td { font-weight: bold; background-color: #f7f7f7; }
    .metal-title { margin: 5mm 0 1.5mm; font-size: 11pt; font-weight: bold; letter-spacing: .08em; }
    table.summary { margin: 5mm 0 0 auto; border-collapse: collapse; border: 1px solid #000; min-width: 90mm; }
    table.summary th, table.summary td { border: 1px solid #000; padding: 2px 6px; }
    table.summary th { background-color: #e6e6e6; text-align: center; }
    table.summary td.num { text-align: end; white-space: nowrap; }
    table.summary tr.total td { font-weight: bold; background-color: #f3f3f3; }
    .footnote { margin-top: 4mm; font-size: 8pt; text-align: end; }
</style>
@endpush

@section('content')
<div class="page">

    <table class="head">
        <tr>
            <td style="width:40%">
                <img src="{{ $widelogopic }}" alt="">
                <div class="meta">
                    <b>{{ $company_name }}</b><br>
                    @if (PrintLocale::vat() && $trn != ''){{ pt('TRN') }} : {{ $trn }}<br>@endif
                    @if ($website != ''){{ $website }}@endif
                </div>
            </td>
            <td class="right">
                <div class="doctitle">{{ pt('STATEMENT OF ACCOUNT') }}</div>
                <div class="meta">
                    <b>{{ pt('Branch') }}</b> : {{ $branchname }}<br>
                    <b>{{ pt('Party') }}</b> : {{ $partyname }} ({{ $currencyabb }})<br>
                    <b>{{ pt('Period') }}</b> : {{ pdate($fromdate, 'd/M/Y') }} &ndash; {{ pdate($todate, 'd/M/Y') }}<br>
                    <b>{{ pt('Printed') }}</b> : {{ pdate(time(), 'd/M/Y H:i') }}
                </div>
            </td>
        </tr>
    </table>

    @php
        $print ??= 'combined';
        $withAmount = $print === 'combined';
    @endphp

    {{-- "All metals": the money, every row that moves it (PartyStatementMetals::currencyRows()) --}}
    @if ($print === 'all')
    <div class="metal-title">{{ mb_strtoupper(pt('Amount (:currency)', ['currency' => $currencyabb])) }}</div>
    <table class="statement currency">
        <colgroup>
            <col style="width:9%"><col style="width:12%"><col style="width:5%"><col style="width:18%">
            <col style="width:18%"><col style="width:18%"><col style="width:20%">
        </colgroup>
        <thead>
            <tr>
                <th>{{ pt('Date') }}</th>
                <th>{{ pt('Type') }}</th>
                <th>{{ pt('ID') }}</th>
                <th>{{ pt('Reference') }}</th>
                <th>{{ pt('Debit') }}</th>
                <th>{{ pt('Credit') }}</th>
                <th>{{ pt('Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($currency_rows as $r)
                <tr @class(['opening' => $r['date'] === null && $r['type'] === 'Opening Balance'])>
                    <td>{{ $r['date'] === null ? '-' : pdate($r['date'], 'd/M/Y') }}</td>
                    <td>{{ $typelabel((string) $r['type']) }}</td>
                    <td>{{ $r['doc_id'] }}</td>
                    <td>{{ $r['reference'] }}</td>
                    <td class="num">{{ $a($r['currency_debit']) }}</td>
                    <td class="num">{{ $a($r['currency_credit']) }}</td>
                    <td class="num">{{ $a($r['currency_balance']) }} {{ $drcr((float) $r['currency_balance']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4">{{ pt('Closing Balance') }}</th>
                <th colspan="3">{{ $a($balance[2] ?? 0) }} {{ $drcr((float) ($balance[2] ?? 0)) }}</th>
            </tr>
        </tfoot>
    </table>
    @endif

    {{-- one statement per metal (PartyStatementMetals::sections()): its pure weight, with the amount
         beside it only on the combined sheet of one metal --}}
    @foreach ($sections as $section)
    <div class="metal-title">{{ mb_strtoupper(pt($section['name'])) }}</div>
    <table class="statement">
        {{-- fixed widths so the metal tables line up under each other --}}
        <colgroup>
            <col style="width:9%"><col style="width:12%"><col style="width:5%"><col style="width:18%">
            @if ($withAmount)
            <col style="width:9%"><col style="width:9%"><col style="width:10%">
            <col style="width:9%"><col style="width:9%"><col style="width:10%">
            @else
            <col style="width:18%"><col style="width:18%"><col style="width:20%">
            @endif
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">{{ pt('Date') }}</th>
                <th rowspan="2">{{ pt('Type') }}</th>
                <th rowspan="2">{{ pt('ID') }}</th>
                <th rowspan="2">{{ pt('Reference') }}</th>
                <th colspan="3">{{ pt(':metal Pure Weight (g)', ['metal' => pt($section['name'])]) }}</th>
                @if ($withAmount)
                <th colspan="3">{{ pt('Amount (:currency)', ['currency' => $currencyabb]) }}</th>
                @endif
            </tr>
            <tr>
                <th>{{ pt('Debit') }}</th>
                <th>{{ pt('Credit') }}</th>
                <th>{{ pt('Balance') }}</th>
                @if ($withAmount)
                <th>{{ pt('Debit') }}</th>
                <th>{{ pt('Credit') }}</th>
                <th>{{ pt('Balance') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($section['rows'] as $r)
                <tr @class(['opening' => $r['date'] === null && $r['type'] === 'Opening Balance'])>
                    <td>{{ $r['date'] === null ? '-' : pdate($r['date'], 'd/M/Y') }}</td>
                    <td>{{ $typelabel((string) $r['type']) }}</td>
                    <td>{{ $r['doc_id'] }}</td>
                    <td>{{ $r['reference'] }}</td>
                    <td class="num">{{ $w($r['metal_debit']) }}</td>
                    <td class="num">{{ $w($r['metal_credit']) }}</td>
                    <td class="num">{{ $w($r['metal_balance']) }} {{ $drcr((float) $r['metal_balance']) }}</td>
                    @if ($withAmount)
                    <td class="num">{{ $a($r['currency_debit']) }}</td>
                    <td class="num">{{ $a($r['currency_credit']) }}</td>
                    <td class="num">{{ $a($r['currency_balance']) }} {{ $drcr((float) $r['currency_balance']) }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4">{{ pt(':metal Closing Balance', ['metal' => pt($section['name'])]) }}</th>
                <th colspan="3">{{ $w($section['closing_metal']) }} {{ $drcr((float) $section['closing_metal']) }}</th>
                @if ($withAmount)
                <th colspan="3">{{ $a($section['closing_currency']) }} {{ $drcr((float) $section['closing_currency']) }}</th>
                @endif
            </tr>
        </tfoot>
    </table>
    @endforeach

    {{-- what the party owes / is owed, all metals together (a metal tab: that metal's grams only) --}}
    <table class="summary">
        <tr><th colspan="2">{{ pt('Summary') }}</th></tr>
        @foreach ($sections as $section)
            <tr>
                <td>{{ pt(':metal Pure Weight', ['metal' => pt($section['name'])]) }}</td>
                <td class="num">{{ $w($section['closing_metal']) }} {{ $drcr((float) $section['closing_metal']) }}</td>
            </tr>
        @endforeach
        @if ($print !== 'metal')
        <tr class="total">
            <td>{{ pt('Total Amount') }}</td>
            <td class="num">{{ $a($balance[2] ?? 0) }} {{ $drcr((float) ($balance[2] ?? 0)) }}</td>
        </tr>
        @endif
    </table>

    <div class="footnote">{{ $title }}</div>

</div>
@endsection
