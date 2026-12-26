{{-- FTA plan F16: voided documents and deleted transactions (Pages\VoideddocumentsController; the panel's VAT Reports > Voided / Deleted Transactions shows the same). --}}
@extends('layouts.app')

@section('content')
  @php($accuracy = (int) cfg('amount_accuracy'))
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid"><h1>Voided / Deleted Transactions</h1></div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <form method="get" action="{{ url('/voideddocuments') }}" class="form-inline mb-3">
            <label class="mr-2">Voided / deleted from</label>
            <input type="date" name="fromdate" value="{{ $fromdate }}" class="form-control mr-3">
            <label class="mr-2">To</label>
            <input type="date" name="todate" value="{{ $todate }}" class="form-control mr-3">
            @if (\App\Support\Legacy::branch() == 0)
              <label class="mr-2">Branch</label>
              <select name="branch" class="form-control mr-3">
                <option value="">All</option>
                @foreach (\App\Filament\Support\LegacyOptions::branches() as $id => $name)
                  <option value="{{ $id }}" @selected((int) $branch === (int) $id)>{{ $name }}</option>
                @endforeach
              </select>
            @endif
            <label class="mr-2">Document</label>
            <select name="kind" class="form-control mr-3">
              <option value="">All</option>
              @foreach (\App\Support\VoidRegister::kindOptions() as $key => $label)
                <option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>
              @endforeach
            </select>
            <button type="submit" class="btn btn-primary">Show</button>
          </form>

          @include('partials.voided-documents', [
            'rows' => $rows,
            'money' => fn (float $v): string => number_format($v, $accuracy),
          ])
        </div>
      </div>
    </section>
  </div>
@endsection
