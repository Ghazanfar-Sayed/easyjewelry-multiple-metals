{{-- /incomeprint?id= — Income Debit / Credit print (port-era, no legacy file). The sheet is print.partials.income-sheet, shared with the panel. --}}
@extends('layouts.print')
@section('print-document', '1')

@section('title', $sheet['number'])
@section('body-class', '')

@push('head')
<style>
    body { margin: 0; background: #e5e7eb; }
    .inc-toolbar { width: 210mm; margin: 6mm auto 0; display: flex; justify-content: space-between; }
    .inc-toolbar a, .inc-toolbar button { padding: 6px 16px; border: 1px solid #9ca3af; border-radius: 4px; background: #fff; color: #111827; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
    @media print { .no-print, .no-print * { display: none !important; } body { background: none; } }
</style>
@endpush

@section('content')
    <div class="inc-toolbar no-print">
        <a href="{{ $backUrl }}">&larr; Back</a>
        <button type="button" onclick="window.print()">Print</button>
    </div>
    @include('print.partials.income-sheet')
@endsection
