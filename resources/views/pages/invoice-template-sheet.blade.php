{{-- The classic UI's wrapper for a user-designed invoice sheet (/invoice?id=…, with or without
     ?layout=wholesale). Thin on purpose: the document itself is print/template/body.blade.php,
     shared with the panel's wrapper.

     @section('print-document', '1') is what makes layouts/print.blade.php emit <html lang/dir>,
     neutralise the AdminLTE/Bootstrap A3 print rules and load the bundled Vazirmatn font - without
     it a Persian custom invoice would print left-to-right in Tahoma, and an English one at ~80 %
     and shifted. @section('body-class', '') drops AdminLTE's hold-transition.

     Expects the generic sheet's data contract plus $doc, $tpl, $preview. --}}
@extends('layouts.print')
@section('print-document', '1')
@section('body-class', '')

@section('title'){{ $shortcut.'-'.$rowinvoice->id }}@endsection

@push('head')
@include('print.template.head')
<style>
    /* AdminLTE's CSS is loaded in this stack: undo what it does to the sheet's own layout, the
       same way the built-in classic print pages do. */
    .tpl-row { display: block !important; margin: 0 !important; }
    .tpl-page hr { box-sizing: content-box; }

    .controls {
        padding: 8px 12px;
        background: #1f2937;
        font: 13px/1.4 Arial, Helvetica, sans-serif;
        text-align: center;
    }
    .controls button, .controls a {
        display: inline-block;
        padding: 6px 14px;
        margin: 0 3px;
        border: 1px solid #4b5563;
        border-radius: 4px;
        background: #f3f4f6;
        color: #111827;
        font: inherit;
        font-weight: bold;
        text-decoration: none;
        cursor: pointer;
    }
</style>
@endpush

@section('content')
    @if ($preview ?? false)
        <div class="tpl-preview-banner no-print">{{ pt('Preview - sample data. Nothing is saved or printed from here.') }}</div>
    @endif

    @if (! ($preview ?? false))
        <div class="controls no-print">
            <a href="{{ url('/viewinvoices') }}"><i class="fas fa-arrow-left"></i> {{ pt('Back') }}</a>
            <button type="button" onclick="window.print()"><i class="fas fa-print"></i> {{ pt('Print') }}</button>
            @if (! empty($tpl['sections']['stamp']))
                <button type="button" onclick="tplToggle('tplstamp')"><i class="fas fa-stamp"></i> {{ pt('STAMP') }}</button>
            @endif
            @if (! empty($tpl['sections']['paid_stamp']))
                <button type="button" onclick="tplToggle('tplpaid')"><i class="fas fa-check"></i> {{ pt('Paid') }}</button>
            @endif
            <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/invoice?id='.$rowinvoice->id.($doc === 'wholesale' ? '' : '&layout=wholesale'))) }}">
                <i class="fas fa-exchange-alt"></i> {{ pt($doc === 'wholesale' ? 'Retail' : 'Wholesale') }}
            </a>
            {{-- Always a way back to the built-in sheet, whatever the template does. --}}
            <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/invoice?id='.$rowinvoice->id.'&template=off'.($doc === 'wholesale' ? '&layout=wholesale' : ''))) }}">
                <i class="fas fa-file-invoice"></i> {{ pt('Built-in Sheet') }}
            </a>
            @include('print.partials.format-switch', ['ftaKind' => 'invoice'])
        </div>
    @endif

    @include('print.template.body')
    {{-- A hedged invoice: its Hedge Voucher (the fixing rows, App\Support\DocumentHedgeVoucher) is the next page --}}
    @if (! ($preview ?? false))
        @include('print.partials.hedge-voucher', ['hvKind' => 'invoice', 'hvDocument' => $rowinvoice, 'hvParty' => $rowparty ?? null, 'hvBranch' => $rowbranch ?? null, 'hvDueDate' => $duedatecalc ?? null, 'hvSheet' => true])
    @endif
@endsection

@push('scripts')
<script>
    function tplToggle(id) {
        var el = document.getElementById(id);
        if (el) { el.classList.toggle('on'); }
    }
</script>
@endpush

{{-- Only a real sheet autosaves the memo; the preview's box is read-only and classless. --}}
@if (! ($preview ?? false) && ! empty($tpl['sections']['memo']) && $doc !== 'wholesale')
    @include('partials.memo-autosave')
@endif
