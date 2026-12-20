{{-- /editincome — Income Debit / Credit (port-era, no legacy file; App\Support\IncomeDocument). The form is partials.income-form. --}}
@extends('layouts.app')

@section('content')
<form method="post" action="{{ request()->fullUrl() }}">
@csrf
<x-edit-guard doc="income" />
@include('partials.income-form')
</form>
@endsection
