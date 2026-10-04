{{-- /admin/print/account-statement/{account}?fromdate&todate — print sheet of the Filament
     "Account Statement" report page (legacy accountstatement.php, whose only print path was the
     DataTables print/export button).

     The figures come from App\Filament\Pages\Reports\AccountStatement::build(). A4 portrait,
     plain CSS, no CDN library. --}}
@extends('print.layout')
@use('App\Support\PrintLocale')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $amount = (int) $amount_accuracy;

    $a = fn ($v) => number_format((float) $v, $amount).' '.$currencyabb;
@endphp

@section('title', pt('Statement - :name', ['name' => $accountname]))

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
        width: 210mm;
        min-height: 297mm;
        padding: 10mm;
        margin: 8mm auto;
        border: 1px #D3D3D3 solid;
        border-radius: 5px;
        background: white;
        box-shadow: 0 0 5px rgba(0, 0, 0, 0.1);
    }

    @page { size: A4; margin: 0; }

    @media print {
        html, body { width: 210mm; background: white; }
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
    .footnote { margin-top: 4mm; font-size: 8pt; text-align: end; }
</style>
@endpush

@section('content')
<div class="page">

    <table class="head">
        <tr>
            <td style="width:45%">
                <img src="{{ $widelogopic }}" alt="">
                <div class="meta">
                    <b>{{ $company_name }}</b><br>
                    @if (PrintLocale::vat() && $trn != ''){{ pt('TRN') }} : {{ $trn }}<br>@endif
                    @if ($website != ''){{ $website }}@endif
                </div>
            </td>
            <td class="right">
                <div class="doctitle">{{ pt('ACCOUNT STATEMENT') }}</div>
                <div class="meta">
                    <b>{{ pt('Branch') }}</b> : {{ $branchname }}<br>
                    <b>{{ pt('Account') }}</b> : {{ $accountname }} ({{ $currencyabb }})<br>
                    <b>{{ pt('Period') }}</b> : {{ pdate($fromdate, 'd/M/Y') }} &ndash; {{ pdate($todate, 'd/M/Y') }}<br>
                    <b>{{ pt('Printed') }}</b> : {{ pdate(time(), 'd/M/Y H:i') }}
                </div>
            </td>
        </tr>
    </table>

    <table class="statement">
        <thead>
            <tr>
                <th>{{ pt('Date') }}</th>
                <th>{{ pt('Type') }}</th>
                <th>{{ pt('ID') }}</th>
                <th>{{ pt('Memo') }}</th>
                <th>{{ pt('Debit') }}</th>
                <th>{{ pt('Credit') }}</th>
                <th>{{ pt('Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $r)
                <tr @class(['opening' => $r['date'] === null])>
                    <td>{{ $r['date'] === null ? '-' : pdate($r['date'], 'd/M/Y') }}</td>
                    <td>{{ pt(trim((string) $r['type'])) }}</td>
                    <td>{{ $r['doc_id'] }}</td>
                    <td>{{ $r['memo'] }}</td>
                    <td class="num">{{ $a($r['currency_debit']) }}</td>
                    <td class="num">{{ $a($r['currency_credit']) }}</td>
                    <td class="num">{{ $a($r['currency_balance']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="6">{{ pt('Closing Balance') }}</th>
                <th>{{ $a($balance[1] ?? 0) }}</th>
            </tr>
        </tfoot>
    </table>

    <div class="footnote">{{ $title }}</div>

</div>
@endsection
