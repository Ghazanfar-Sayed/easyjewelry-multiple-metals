{{-- /admin/print/income/{id} — Income Debit / Credit print (port-era). The sheet is print.partials.income-sheet, shared with the Classic /incomeprint. --}}
@extends('print.layout')

@section('title', $sheet['number'])
@section('toolbar-title', $sheet['number'].' · '.$sheet['title'])

@push('head')
<style>body { margin: 0; }</style>
@endpush

@section('content')
    @include('print.partials.income-sheet')
@endsection
