{{-- /admin/print/invoice/{id}/hedge-voucher — print view of the legacy hedgevoucher.php. Since 2026-11-29 the voucher prints the
     figures of the invoice's hedge fixing rows and the type of their direction (App\Support\DocumentHedgeVoucher):
     the same page a hedged invoice's own print carries after its first page (print.partials.hedge-voucher).
     Icons dropped (no CDN). --}}
@extends('print.layout')

@php($hvPages = \App\Support\DocumentHedgeVoucher::pages('invoice', $rowinvoice))
@section('title'){{ $hvPages[0]['number'] ?? $shortcut.'-'.$rowinvoice->id }}@endsection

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
@endpush

@section('content')
    <div class="book">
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
