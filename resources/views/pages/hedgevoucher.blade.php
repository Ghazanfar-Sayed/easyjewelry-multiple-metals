{{-- Port of hedgevoucher.php (stand-alone print page). Since 2026-11-29 the voucher prints the figures of the
     invoice's hedge fixing rows and the type of their direction (App\Support\DocumentHedgeVoucher):
     the same page a hedged invoice's own print carries after its first page (print.partials.hedge-voucher).
     The legacy page printed the invoice's own figures under a fixed "Purchase Hedge Voucher" title. --}}
@extends('layouts.print')
@section('print-document', '1')

@php($hvPages = \App\Support\DocumentHedgeVoucher::pages('invoice', $rowinvoice))
@section('title'){{ $hvPages[0]['number'] ?? $shortcut.'-'.$rowinvoice->id }}@endsection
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

    @page {
        size: A4;
        margin: 0;
    }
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
        .no-print, .no-print *
        {
        display: none !important;
        }
    }
</style>
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.1/css/all.min.css">
@endpush

@section('content')

    <div class="book">

    <div class="controls no-print" style="width:210mm;margin:10mm auto 0">
        <button  style="float:inline-start;background-color:#DBD8D6" onclick=location.href='{{ url('/viewinvoices') }}' ><i class="fas fa-arrow-circle-left fa-2x"></i></button>
        <button style="float:inline-end;background-color:#DBD8D6" onclick=window.print()><i class="fas fa-print fa-2x"></i></button>
        <br><br>
    </div>

    @if ($hvPages === [])
        <div class="page">
            <p style="text-align:center;margin-top:40mm">{{ pt('This invoice is not hedged: it has no hedge voucher.') }}</p>
        </div>
    @else
        @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty, 'hvBranch' => $rowbranch,
            'hvDueDate' => $duedatecalc, 'hvHeader' => 'text', 'hvBreak' => false, 'hvPages' => $hvPages])
    @endif

    </div>
@endsection
