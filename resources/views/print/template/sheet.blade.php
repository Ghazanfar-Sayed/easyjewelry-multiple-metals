{{-- The panel's wrapper for a user-designed invoice sheet (/admin/print/invoice/{id}, and the
     designer's preview). Thin on purpose: the document itself is print/template/body.blade.php,
     shared with the classic wrapper.

     print.layout is deliberately CDN-free so a sheet prints on an offline machine, which is also
     what makes it safe to drop into the designer's preview iframe.

     Expects the generic sheet's data contract plus $doc, $tpl, $preview; optional $chrome (false
     hides the print toolbar - the preview iframe passes that). --}}
@extends('print.layout')

@section('title'){{ $shortcut.'-'.$rowinvoice->id }}@endsection

@push('head')@include('print.template.head')@endpush

@push('toolbar')
    @if (! ($preview ?? false))
        @if (! empty($tpl['sections']['stamp']))
            <button type="button" onclick="tplToggle('tplstamp')">{{ pt('STAMP') }}</button>
        @endif
        @if (! empty($tpl['sections']['paid_stamp']))
            <button type="button" onclick="tplToggle('tplpaid')">{{ pt('Paid') }}</button>
        @endif
        <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/admin/print/invoice/'.$rowinvoice->id.($doc === 'wholesale' ? '' : '?layout=wholesale'))) }}">{{ pt($doc === 'wholesale' ? 'Retail' : 'Wholesale') }}</a>
        {{-- Always a way back to the built-in sheet, whatever the template does. --}}
        <a href="{{ \App\Support\TaxInvoice::keepFormat(url('/admin/print/invoice/'.$rowinvoice->id.'?template=off'.($doc === 'wholesale' ? '&layout=wholesale' : ''))) }}">{{ pt('Built-in Sheet') }}</a>
    @include('print.partials.format-switch', ['ftaKind' => 'invoice'])
    @endif
@endpush

@section('content')
    @if ($preview ?? false)
        <div class="tpl-preview-banner no-print">{{ pt('Preview - sample data. Nothing is saved or printed from here.') }}</div>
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
