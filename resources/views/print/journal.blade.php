{{-- /admin/print/journal/{id} — the printable journal voucher (port-era addition, no legacy file).
     The sheet is print.partials.journal-voucher, shared with the Classic /journalprint?id=. --}}
@extends('print.layout')

@section('title', 'JV-'.$entry['entry_no'])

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
    }

    .column { float: inline-start; }

    .columntype {
        float: inline-start;
        width: 29%;
        text-align: center;
        font-size: 20px;
        font-weight: bold;
        margin-top: 30px;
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
        width: 100%;
        border-collapse: collapse;
        text-align: center;
        line-height: 20px;
    }
    td { border-inline-start: 2px solid black; }

    .badge {
        border: 1px solid black;
        border-radius: 8px;
        padding: 0 6px;
        font-size: 9pt;
    }
</style>
@endpush

@section('content')
    <div class="book">
    @include('print.partials.journal-voucher')
    </div>
@endsection
