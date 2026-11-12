{{-- FTA plan F21: system alerts (Pages\SystemalertsController; the panel's System Alerts page shows the same). --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid d-flex justify-content-between align-items-center">
        <h1>System Alerts</h1>
        <form method="post" action="{{ url('/systemalerts') }}">
          @csrf
          <button type="submit" name="checknow" value="1" class="btn btn-default"><i class="fas fa-sync"></i> Check now</button>
        </form>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <p class="text-muted">Backups, VAT returns due, the closing date and the FTA Audit File are checked every morning; administrators are
            e-mailed when an alert opens. An alert closes by itself once the cause is fixed. <b>Dismiss</b> only takes it off the count in the top bar.</p>
          <table class="table table-sm">
            <thead><tr><th></th><th>Alert</th><th>First seen</th><th>Last seen</th><th>Status</th><th></th></tr></thead>
            <tbody>
              @forelse ($alerts as $a)
                <tr @class(['text-muted' => $a->resolved_at])>
                  <td><span class="badge badge-{{ $a->resolved_at ? 'secondary' : $a->level }}">{{ $a->resolved_at ? 'closed' : ($a->level === 'danger' ? 'action needed' : 'notice') }}</span></td>
                  <td>
                    <b>{{ $a->title }}</b>
                    @if ($a->message)<br><small>{{ $a->message }}</small>@endif
                    @if ($a->url && ! $a->resolved_at)<br><a href="{{ url($a->url) }}">Open it</a>@endif
                  </td>
                  <td style="white-space:nowrap">{{ date('d/m/Y H:i', strtotime($a->first_at)) }}</td>
                  <td style="white-space:nowrap">{{ date('d/m/Y H:i', strtotime($a->last_at)) }}@if ($a->times > 1) <small>({{ $a->times }}×)</small>@endif</td>
                  <td style="white-space:nowrap">
                    @if ($a->resolved_at) closed {{ date('d/m/Y', strtotime($a->resolved_at)) }}
                    @elseif ($a->dismissed_at) dismissed by {{ $a->dismissed_name ?? '#'.$a->dismissed_by }}
                    @else open @endif
                  </td>
                  <td class="text-right">
                    @if (! $a->resolved_at && ! $a->dismissed_at)
                      <form method="post" action="{{ url('/systemalerts') }}">
                        @csrf
                        <button type="submit" name="dismiss" value="{{ $a->id }}" class="btn btn-default btn-xs">Dismiss</button>
                      </form>
                    @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-center text-muted">No alerts. Everything checked is in order.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </div>
@endsection
