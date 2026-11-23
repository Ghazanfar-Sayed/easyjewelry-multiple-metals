{{-- Company-wide audit log (AuditlogController): every event of every per-document audit log, QuickBooks style --}}
@extends('layouts.app')

@php
  // the current filters, so the summary counts can link to "the same list, narrowed to this cell"
  $baseQuery = array_filter([
      'period' => $period,
      'from' => $period === 'custom' ? $from : null,
      'to' => $period === 'custom' ? $to : null,
      'user' => $filters['user'] ?: null,
      'search' => $filters['search'] !== '' ? $filters['search'] : null,
  ]);
  $cellUrl = fn (array $extra) => url('/auditlog').'?'.http_build_query(array_filter($extra + $baseQuery));
  $rangeText = $from === $to ? date('d/M/Y', strtotime($from)) : date('d/M/Y', strtotime($from)).' – '.date('d/M/Y', strtotime($to));
@endphp

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>Audit Log</h1>
        </div>
        <div class="col-sm-4 text-right">
          <span class="text-muted">{{ $periods[$period] }}: <b>{{ $rangeText }}</b></span>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Who added, changed, deleted or printed anything, and when</h3>
      </div>
      <div class="card-body">
        <form method="get" class="mb-1" id="auditlogfilter">
          <div class="form-row">
            <div class="form-group col-md-2">
              <label>Date changed</label>
              <select class="form-control" name="period" id="auditlogperiod">
                @foreach ($periods as $key => $label)
                  <option value="{{ $key }}" {{ $period === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2 auditlogcustom" @if ($period !== 'custom') style="display:none" @endif>
              <label>From</label>
              <input type="date" class="form-control" name="from" value="{{ $from }}">
            </div>
            <div class="form-group col-md-2 auditlogcustom" @if ($period !== 'custom') style="display:none" @endif>
              <label>To</label>
              <input type="date" class="form-control" name="to" value="{{ $to }}">
            </div>
            <div class="form-group col-md-2">
              <label>User</label>
              <select class="form-control" name="user">
                <option value="0">All users</option>
                @foreach ($users as $user)
                  <option value="{{ (int) $user->userid }}" {{ $filters['user'] === (int) $user->userid ? 'selected' : '' }}>{{ $user->username }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Event type</label>
              <select class="form-control" name="type">
                <option value="">All</option>
                @foreach ($sources as $key => $source)
                  <option value="{{ $key }}" {{ $type === $key ? 'selected' : '' }}>{{ $source['label'] }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Action</label>
              <select class="form-control" name="action">
                <option value="">All</option>
                @foreach ($actions as $action)
                  <option value="{{ $action }}" {{ $filters['action'] === $action ? 'selected' : '' }}>{{ $action }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Search</label>
              <input type="text" class="form-control" name="search" value="{{ $filters['search'] }}" placeholder="Name, reference, change, #">
            </div>
            <div class="form-group col-md-2">
              <label>&nbsp;</label>
              <div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a class="btn btn-default" href="{{ url('/auditlog') }}">Reset</a>
                {{-- FTA plan F17: every event of the filter, not only the rows on the page --}}
                <a class="btn btn-default" href="{{ $cellUrl(['type' => $type ?: null, 'action' => $filters['action'] ?: null, 'export' => 'csv']) }}">Export all (CSV)</a>
              </div>
            </div>
          </div>
        </form>
      </div>
    </div>

    {{-- ---------------------------------------------------------------- summary --}}
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Summary — <b>{{ number_format($total) }}</b> {{ $total === 1 ? 'event' : 'events' }}</h3>
      </div>
      <div class="card-body p-0">
        @if ($total === 0)
          <p class="text-muted m-3">Nothing was added, changed, deleted or printed in this period.</p>
        @else
          <table class="table table-sm table-bordered mb-0">
            <thead>
              <tr>
                <th>Event type</th>
                @foreach ($actions as $action)
                  <th class="text-right">{{ $action }}</th>
                @endforeach
                <th class="text-right">Total</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($counts as $key => $byAction)
                <tr>
                  <td><a href="{{ $cellUrl(['type' => $key]) }}">{{ $sources[$key]['label'] }}</a></td>
                  @foreach ($actions as $action)
                    <td class="text-right">
                      @if (! empty($byAction[$action]))
                        <a href="{{ $cellUrl(['type' => $key, 'action' => $action]) }}"><span class="badge badge-{{ \App\Services\AuditTrail::actionColor($action) }}">{{ $byAction[$action] }}</span></a>
                      @endif
                    </td>
                  @endforeach
                  <td class="text-right"><b>{{ array_sum($byAction) }}</b></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        @endif
      </div>
    </div>

    {{-- ---------------------------------------------------------------- events --}}
    <div class="card">
      <div class="card-body">
        @if ($truncated)
          <div class="alert alert-warning">Showing the latest {{ number_format(count($rows)) }} of {{ number_format($total) }} events — narrow the date range or filters to see the rest.</div>
        @endif

        <table class="table table-bordered" id="table" width="100%">
          <thead>
            <tr>
              <th>Date changed</th>
              <th>User</th>
              <th>Event</th>
              <th>Name</th>
              <th>Date</th>
              <th>Amount</th>
              <th>Branch</th>
              <th>What changed</th>
              <th>History</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($rows as $r)
              <tr>
                <td data-sort="{{ strtotime($r['row']->event_at) }}">{{ date('d/M/Y H:i', strtotime($r['row']->event_at)) }}</td>
                <td>{{ $r['user'] }}</td>
                <td data-sort="{{ $r['event'] }}">
                  <span class="badge badge-{{ \App\Services\AuditTrail::actionColor($r['action']) }}">{{ $r['action'] }}</span>
                  <a href="{{ $r['docHistoryUrl'] }}" title="Full history of this {{ strtolower($r['source']['noun']) }}"><b>{{ $r['source']['noun'] }} #{{ (int) $r['row']->doc_id }}</b></a>
                  @if ($r['ref'] !== '')
                    <br><small class="text-muted">{{ $r['ref'] }}</small>
                  @endif
                </td>
                <td>{{ $r['name'] }}</td>
                <td>{{ $r['date'] }}</td>
                <td class="text-right">{{ $r['amount'] }}</td>
                <td>{{ $r['branch'] }}</td>
                <td>{{ $r['summary'] }}</td>
                <td>
                  <a class="btn btn-primary btn-sm" href="{{ $r['classicUrl'] }}" title="What changed in this event"><i class="fas fa-history"></i></a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function(){
    $('#auditlogperiod').on('change', function(){
        $('.auditlogcustom').toggle($(this).val() === 'custom');
    });

    var exportTitle = @json('Audit Log '.$rangeText);
    $('#table').DataTable({
        "scrollX": true,
        "pageLength": 100,
        "lengthMenu": [[25, 50, 100, 250, -1], [25, 50, 100, 250, "All"]],
        "order": [[0, 'desc']],
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title: exportTitle },
            { extend: 'csv', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title: exportTitle },
            { extend: 'excel', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title: exportTitle },
            { extend: 'pdf', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title: exportTitle, orientation: 'landscape' },
            { extend: 'print', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title: exportTitle }
        ]
    });
});
</script>
@endpush
