{{-- Port of invoiceaudit.php; also the sales return audit log (see $audit = *auditController::auditConfig()) --}}
@extends('layouts.app')

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>{{ $docFilter > 0 ? $audit['noun'].' #'.(int) $docFilter.' history' : $audit['title'] }}</h1>
        </div>
        <div class="col-sm-4 text-right">
          @if ($docFilter > 0)
            <a class="btn btn-default" href="{{ url($audit['listUrl']) }}">All {{ $audit['plural'] }}</a>
          @endif
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">{{ $audit['subtitle'] }}</h3>
      </div>
      <div class="card-body">
        <p class="text-muted">History starts from the day this log was turned on. Older {{ $audit['plural'] }} appear here after the next edit, print, or delete.</p>

        <form method="get" class="mb-3">
          <div class="form-row">
            <div class="form-group col-md-2">
              <label>From</label>
              <input type="date" class="form-control" name="from" value="{{ $fromFilter }}">
            </div>
            <div class="form-group col-md-2">
              <label>To</label>
              <input type="date" class="form-control" name="to" value="{{ $toFilter }}">
            </div>
            <div class="form-group col-md-2">
              <label>Action</label>
              <select class="form-control" name="action">
                <option value="">All</option>
                @foreach ($actions as $action)
                  <option value="{{ $action }}" {{ $actionFilter === $action ? 'selected' : '' }}>{{ $action }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>User</label>
              <select class="form-control" name="user">
                <option value="0">All</option>
                @foreach ($users as $user)
                  <option value="{{ (int) $user->userid }}" {{ $userFilter === (int) $user->userid ? 'selected' : '' }}>{{ $user->username }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>{{ $audit['noun'] }} ID</label>
              <input type="number" class="form-control" name="{{ $audit['param'] }}" value="{{ $docFilter > 0 ? (int) $docFilter : '' }}">
            </div>
            <div class="form-group col-md-2">
              <label>&nbsp;</label>
              <div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a class="btn btn-default" href="{{ url($audit['listUrl']) }}">Reset</a>
              </div>
            </div>
          </div>
        </form>

        <table class="table table-bordered" id="table" width="100%">
          <thead>
            <tr>
              <th>Date changed</th>
              <th>User</th>
              <th>Action</th>
              <th>{{ $audit['noun'] }}</th>
              <th>Reference</th>
              <th>{{ $audit['service']::PARTY_LABEL }}</th>
              <th>{{ $audit['service']::TOTAL_LABEL }}</th>
              <th>Branch</th>
              <th>What changed</th>
              <th>History</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($rows as $r)
              @php($row = $r['row'])
              <tr>
                <td data-sort="{{ strtotime($row->event_at) }}">{{ date('d/M/Y H:i', strtotime($row->event_at)) }}</td>
                <td>{{ $r['username'] }}</td>
                <td>{!! $r['badge'] !!}</td>
                <td><b>{{ $r['docId'] }}</b></td>
                <td>{{ $r['ref'] }}</td>
                <td>{{ $row->party_name }}</td>
                <td>{{ $audit['service']::displayValue($row->total ?? 0, $audit['service']::TOTAL_TYPE).' '.$row->currency_abb }}</td>
                <td>{{ $r['branchname'] }}</td>
                <td>{{ $row->summary }}</td>
                <td>
                  <a class="btn btn-primary btn-sm" href="{{ url($audit['detailUrl']) }}?id={{ (int) $row->id }}"><i class="fas fa-history"></i></a>
                  @if ($row->action !== 'Deleted' && $audit['printUrl'])
                    <a class="btn btn-success btn-sm" href="{{ url($audit['printUrl'].$r['docId']) }}"><i class="fas fa-print"></i></a>
                  @endif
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
    var exportTitle = @json($audit['title']);
    $('#table').DataTable({
        "scrollX": true,
        "order": [[0, 'desc']],
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: exportTitle },
            { extend: 'csv', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: exportTitle },
            { extend: 'excel', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: exportTitle },
            { extend: 'pdf', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: exportTitle, orientation: 'landscape' },
            { extend: 'print', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: exportTitle }
        ]
    });
});
</script>
@endpush
