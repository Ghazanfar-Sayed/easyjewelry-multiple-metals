{{-- FTA plan F17: the system audit log (SystemauditlogController; the panel's System Audit Log shows the same). --}}
@extends('layouts.app')

@php
  $query = array_filter([
      'period' => $period,
      'from' => $period === 'custom' ? $from : null,
      'to' => $period === 'custom' ? $to : null,
      'area' => $filters['area'] ?: null,
      'action' => $filters['action'] ?: null,
      'user' => $filters['user'] ?: null,
      'search' => $filters['search'] !== '' ? $filters['search'] : null,
  ]);
  $rangeText = $from === $to ? date('d/M/Y', strtotime($from)) : date('d/M/Y', strtotime($from)).' – '.date('d/M/Y', strtotime($to));
@endphp

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8"><h1>System Audit Log</h1></div>
        <div class="col-sm-4 text-right"><span class="text-muted">{{ $periods[$period] }}: <b>{{ $rangeText }}</b></span></div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Settings, parties, users, roles, VAT codes, currencies and accounts changed, logins, and FTA files handed out</h3>
      </div>
      <div class="card-body">
        <form method="get" class="mb-2">
          <div class="form-row">
            <div class="form-group col-md-2">
              <label>Date</label>
              <select class="form-control" name="period" onchange="$('.syslogcustom').toggle(this.value === 'custom')">
                @foreach ($periods as $key => $label)
                  <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2 syslogcustom" @if ($period !== 'custom') style="display:none" @endif>
              <label>From</label><input type="date" class="form-control" name="from" value="{{ $from }}">
            </div>
            <div class="form-group col-md-2 syslogcustom" @if ($period !== 'custom') style="display:none" @endif>
              <label>To</label><input type="date" class="form-control" name="to" value="{{ $to }}">
            </div>
            <div class="form-group col-md-2">
              <label>Area</label>
              <select class="form-control" name="area">
                <option value="">All areas</option>
                @foreach ($areas as $area)<option value="{{ $area }}" @selected($filters['area'] === $area)>{{ $area }}</option>@endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Action</label>
              <select class="form-control" name="action">
                <option value="">All actions</option>
                @foreach ($actions as $action)<option value="{{ $action }}" @selected($filters['action'] === $action)>{{ $action }}</option>@endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>User</label>
              <select class="form-control" name="user">
                <option value="0">All users</option>
                @foreach ($users as $user)<option value="{{ $user->userid }}" @selected((int) $filters['user'] === (int) $user->userid)>{{ $user->username }}</option>@endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Search</label><input type="text" class="form-control" name="search" value="{{ $filters['search'] }}" placeholder="Name, field, value">
            </div>
          </div>
          <button type="submit" class="btn btn-primary">Show</button>
          <a href="{{ url('/systemauditlog').'?'.http_build_query($query + ['export' => 'csv']) }}" class="btn btn-secondary">Export CSV</a>
        </form>

        <p class="text-muted">{{ number_format($total) }} event(s){{ $truncated ? ' — the first '.number_format(\App\Http\Controllers\Pages\SystemauditlogController::MAX_ROWS).' are shown, the CSV has them all' : '' }}.</p>
        @include('partials.system-audit-log', ['rows' => $rows])
      </div>
    </div>
  </section>
</div>
@endsection
