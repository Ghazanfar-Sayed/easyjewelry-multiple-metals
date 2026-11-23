{{-- FTA plan F14: the General Ledger (Pages\GeneralledgerController; the panel's Reports > General Ledger shows the same). --}}
@extends('layouts.app')

@section('content')
  @php($accuracy = (int) cfg('amount_accuracy'))
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid"><h1>General Ledger</h1></div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <form method="get" action="{{ url('/generalledger') }}" class="form-inline mb-3">
            <label class="mr-2">From</label>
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
            <label class="mr-2">Account</label>
            <select name="account" class="form-control mr-3">
              <option value="">All accounts</option>
              @foreach ($ledger['accounts'] as $a)
                <option value="{{ $a['id'] }}" @selected($account === $a['id'])>{{ $a['id'] }} · {{ $a['name'] }}</option>
              @endforeach
            </select>
            <button type="submit" class="btn btn-primary">Show</button>
          </form>

          @include('partials.general-ledger', [
            'ledger' => $ledger,
            'money' => fn (float $v): string => number_format($v, $accuracy),
            'only' => $account,
          ])
        </div>
      </div>
    </section>
  </div>
@endsection
