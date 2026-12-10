{{-- /journalprint?id= — the printable journal voucher (port-era addition, no legacy file).
     The sheet is print.partials.journal-voucher, shared with the panel's /admin/print/journal/{id}. --}}
@extends('layouts.print')
@section('print-document', '1')

@section('title', 'JV-'.$entry['entry_no'])
@section('body-class', '')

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
        .no-print, .no-print * {
            display: none !important;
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
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.1/css/all.min.css">
@endpush

@section('content')

    <div class="book">

    <div class="controls no-print" style="width:210mm;margin:10mm auto 0">
        <button style="float:inline-start;background-color:#DBD8D6" onclick=location.href='{{ url('/viewjournal?id='.(int) $entry['entry_no']) }}'><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <br><br>
    </div>

    @include('print.partials.journal-voucher')

    </div>
@endsection
