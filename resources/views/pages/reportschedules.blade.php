{{-- FTA plan F22: report schedules (Pages\ReportschedulesController; the panel's Report Schedules page does the same). --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid"><h1>Report Schedules</h1></div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header"><h3 class="card-title">Schedules</h3></div>
        <div class="card-body table-responsive p-0">
          <p class="px-3 pt-3 text-muted">Each schedule covers the last complete week, month, VAT quarter or year, is e-mailed to its recipients and kept
            on the server. A run that fails opens a system alert.</p>
          <table class="table table-sm table-striped">
            <thead><tr><th>Schedule</th><th>How often</th><th>Send to</th><th>Next</th><th>Last run</th><th></th></tr></thead>
            <tbody>
              @forelse ($schedules as $s)
                <tr>
                  <td><b>{{ $s->name }}</b><br><small class="text-muted">{{ \App\Services\Reports\ReportCatalog::label($s->report) }}</small></td>
                  <td>{{ ucfirst($s->frequency) }} <small class="text-muted">· {{ strtoupper($s->format) }}{{ $s->branch ? ' · '.fetchbranchname($s->branch) : '' }}</small></td>
                  <td>{{ $s->recipients }}</td>
                  <td>{{ $s->active ? date('d/m/Y H:i', strtotime($s->next_run_at)) : 'paused' }}</td>
                  <td>
                    @if ($s->last_status)
                      <span class="badge badge-{{ $s->last_status === 'ok' ? 'success' : 'danger' }}" title="{{ $s->last_message }}">{{ $s->last_status === 'ok' ? 'sent' : 'failed' }} {{ date('d/m/Y', strtotime($s->last_run_at)) }}</span>
                    @else
                      <span class="text-muted">never</span>
                    @endif
                  </td>
                  <td class="text-right" style="white-space:nowrap">
                    <form method="post" action="{{ url('/reportschedules') }}" style="display:inline">
                      @csrf
                      <input type="hidden" name="id" value="{{ $s->id }}">
                      <button type="submit" name="runnow" value="1" class="btn btn-default btn-xs">Run now</button>
                      <button type="submit" name="toggle" value="1" class="btn btn-default btn-xs">{{ $s->active ? 'Pause' : 'Resume' }}</button>
                      <button type="submit" name="delete" value="1" class="btn btn-danger btn-xs" onclick="return confirm('Delete this schedule?')">Delete</button>
                    </form>
                  </td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-center text-muted">No schedule yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      <div class="row">
        <div class="col-md-6">
          <form method="post" action="{{ url('/reportschedules') }}" class="card">
            @csrf
            <div class="card-header"><h3 class="card-title">New schedule</h3></div>
            <div class="card-body">
              <div class="form-group"><label>Name</label><input type="text" name="name" class="form-control" maxlength="100" value="{{ old('name') }}" required></div>
              <div class="form-group"><label>Report</label>
                <select name="report" class="form-control" required>
                  @foreach (\App\Services\Reports\ReportCatalog::REPORTS as $key => $label)<option value="{{ $key }}" @selected(old('report') === $key)>{{ $label }}</option>@endforeach
                </select></div>
              <div class="form-row">
                <div class="form-group col-md-6"><label>How often</label>
                  <select name="frequency" class="form-control">
                    @foreach (\App\Services\Reports\ReportScheduler::FREQUENCIES as $key => $label)<option value="{{ $key }}" @selected(old('frequency', 'monthly') === $key)>{{ $label }}</option>@endforeach
                  </select></div>
                <div class="form-group col-md-6"><label>File</label>
                  <select name="format" class="form-control">
                    @foreach (\App\Services\Reports\ReportFile::FORMATS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                  </select></div>
              </div>
              <div class="form-group"><label>Send to</label><input type="text" name="recipients" class="form-control" value="{{ old('recipients') }}" placeholder="name@example.com, other@example.com" required></div>
              <div class="form-group"><label>Branch</label>
                <select name="branch" class="form-control"><option value="">All branches</option>
                  @foreach (\App\Filament\Support\LegacyOptions::branches() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select></div>
            </div>
            <div class="card-footer"><button type="submit" name="saveschedule" value="1" class="btn btn-primary">Save</button></div>
          </form>
        </div>

        <div class="col-md-6">
          <form method="get" action="{{ url('/reportschedules') }}" class="card">
            <input type="hidden" name="download" value="1">
            <div class="card-header"><h3 class="card-title">Download a report now</h3></div>
            <div class="card-body">
              <div class="form-group"><label>Report</label>
                <select name="report" class="form-control" required>
                  @foreach (\App\Services\Reports\ReportCatalog::REPORTS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select></div>
              <div class="form-row">
                <div class="form-group col-md-6"><label>From</label><input type="date" name="fromdate" class="form-control" value="{{ date('Y-m-01') }}"></div>
                <div class="form-group col-md-6"><label>To</label><input type="date" name="todate" class="form-control" value="{{ date('Y-m-d') }}"></div>
              </div>
              <div class="form-row">
                <div class="form-group col-md-6"><label>Branch</label>
                  <select name="branch" class="form-control"><option value="">All branches</option>
                    @foreach (\App\Filament\Support\LegacyOptions::branches() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                  </select></div>
                <div class="form-group col-md-6"><label>File</label>
                  <select name="format" class="form-control">
                    @foreach (\App\Services\Reports\ReportFile::FORMATS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                  </select></div>
              </div>
            </div>
            <div class="card-footer"><button type="submit" class="btn btn-default"><i class="fas fa-download"></i> Download</button></div>
          </form>
        </div>
      </div>
    </section>
  </div>
@endsection
