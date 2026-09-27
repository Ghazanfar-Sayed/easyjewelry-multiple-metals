{{-- /admin/print/party-statement/{party}?fromdate&todate — print sheet of the Filament
     "Party Statement" report page (legacy partystatement.php / partystatement1.php, whose
     only print path was the DataTables / jsPDF export button).

     The figures come from App\Filament\Pages\Reports\PartyStatement::build(), so the sheet and
     the page can never drift apart. A4 landscape, plain CSS, no CDN library. --}}
@extends('print.layout')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $weight = (int) $weight_accuracy;
    $amount = (int) $amount_accuracy;

    $drcr = fn (float $v) => $v < 0 ? 'CR' : 'DR';
    $w = fn ($v) => number_format((float) $v, $weight).' g';
    $a = fn ($v) => number_format((float) $v, $amount).' '.$currencyabb;
@endphp

@section('title', 'Statement - '.$partyname)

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
    .head .right { text-align: right; }
    .doctitle { font-size: 15pt; font-weight: bold; letter-spacing: .06em; }
    .meta { line-height: 1.6; }

    table.statement {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #000;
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
    table.statement td.num { text-align: right; white-space: nowrap; }
    table.statement tbody tr.opening td { font-weight: bold; background-color: #f7f7f7; }
    .footnote { margin-top: 4mm; font-size: 8pt; text-align: right; }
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
                    @if ($trn != '')TRN : {{ $trn }}<br>@endif
                    @if ($website != ''){{ $website }}@endif
                </div>
            </td>
            <td class="right">
                <div class="doctitle">STATEMENT OF ACCOUNT</div>
                <div class="meta">
                    <b>Branch</b> : {{ $branchname }}<br>
                    <b>Party</b> : {{ $partyname }} ({{ $currencyabb }})<br>
                    <b>Period</b> : {{ date('d/M/Y', strtotime($fromdate)) }} &ndash; {{ date('d/M/Y', strtotime($todate)) }}<br>
                    <b>Printed</b> : {{ date('d/M/Y H:i') }}
                </div>
            </td>
        </tr>
    </table>

    <table class="statement">
        <thead>
            <tr>
                <th rowspan="2">Date</th>
                <th rowspan="2">Type</th>
                <th rowspan="2">ID</th>
                <th rowspan="2">Reference</th>
                <th colspan="3">Gross Weight (g)</th>
                <th colspan="3">Pure Weight (g)</th>
                <th colspan="3">Amount ({{ $currencyabb }})</th>
            </tr>
            <tr>
                <th>Debit</th>
                <th>Credit</th>
                <th>Balance</th>
                <th>Debit</th>
                <th>Credit</th>
                <th>Balance</th>
                <th>Debit</th>
                <th>Credit</th>
                <th>Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $r)
                <tr @class(['opening' => $r['date'] === null])>
                    <td>{{ $r['date'] === null ? '-' : date('d/M/Y', strtotime($r['date'])) }}</td>
                    <td>{{ $r['type'] }}</td>
                    <td>{{ $r['doc_id'] }}</td>
                    <td>{{ $r['reference'] }}</td>
                    <td class="num">{{ $w($r['g_metal_debit']) }}</td>
                    <td class="num">{{ $w($r['g_metal_credit']) }}</td>
                    <td class="num">{{ $w($r['g_metal_balance']) }} {{ $drcr((float) $r['g_metal_balance']) }}</td>
                    <td class="num">{{ $w($r['metal_debit']) }}</td>
                    <td class="num">{{ $w($r['metal_credit']) }}</td>
                    <td class="num">{{ $w($r['metal_balance']) }} {{ $drcr((float) $r['metal_balance']) }}</td>
                    <td class="num">{{ $a($r['currency_debit']) }}</td>
                    <td class="num">{{ $a($r['currency_credit']) }}</td>
                    <td class="num">{{ $a($r['currency_balance']) }} {{ $drcr((float) $r['currency_balance']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4">Closing Balance</th>
                <th colspan="3">{{ $w($balance[6] ?? 0) }} {{ $drcr((float) ($balance[6] ?? 0)) }}</th>
                <th colspan="3">{{ $w($balance[1] ?? 0) }} {{ $drcr((float) ($balance[1] ?? 0)) }}</th>
                <th colspan="3">{{ $a($balance[2] ?? 0) }} {{ $drcr((float) ($balance[2] ?? 0)) }}</th>
            </tr>
        </tfoot>
    </table>

    <div class="footnote">{{ $title }}</div>

</div>
@endsection
