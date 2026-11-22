{{-- Port of invoiceauditdetail.php; also the sales return audit detail. Changed values are
     highlighted exactly like the Filament view page (same InvoiceAuditDiff rows). --}}
@extends('layouts.app')

@php
    $lineFields = $audit['diff']::LINE_FIELDS;
    $hasPayments = $audit['service']::HAS_PAYMENTS;
    $hasLines = $audit['service']::HAS_LINES;
    $badgeColors = ['Added' => 'success', 'Edited' => 'warning', 'Deleted' => 'danger', 'Voided' => 'danger', 'Printed' => 'info', 'Posted' => 'primary', 'E-invoice matched' => 'info'];
@endphp

@push('head')
<style>
  /* Old value: rose. New value: green. Both bold. */
  .audit-old { font-weight: 700; color: #b91c1c; background: #fef2f2; padding: 0 .3rem; border-radius: .25rem; }
  .audit-new { font-weight: 700; color: #15803d; background: #f0fdf4; padding: 0 .3rem; border-radius: .25rem; }
  tr.audit-removed > td { background: #fef2f2; }
  tr.audit-added > td { background: #f0fdf4; }
  .audit-strike { text-decoration: line-through; opacity: .75; }
  .audit-table td.num, .audit-table th.num { text-align: right; white-space: nowrap; }
  .audit-legend span { margin-left: .5rem; }
  .dark-mode .audit-old { color: #fca5a5; background: rgba(127, 29, 29, .35); }
  .dark-mode .audit-new { color: #86efac; background: rgba(20, 83, 45, .35); }
  .dark-mode tr.audit-removed > td { background: rgba(127, 29, 29, .25); }
  .dark-mode tr.audit-added > td { background: rgba(20, 83, 45, .25); }
</style>
@endpush

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-7">
          <h1>
            {{ $audit['noun'] }} #{{ $docId }}
            <span class="badge badge-{{ $badgeColors[$event->action] ?? 'secondary' }}" style="font-size:.55em;vertical-align:middle">{{ $event->action }}</span>
          </h1>
          <small class="text-muted">
            {{ $username }} · {{ date('d/M/Y H:i', strtotime($event->event_at)) }}@if ($branchname !== '') · {{ $branchname }}@endif
          </small>
        </div>
        <div class="col-sm-5 text-right">
          @if ($docExists && $audit['printUrl'])
            <a class="btn btn-success" href="{{ url($audit['printUrl'].$docId) }}" target="_blank"><i class="fas fa-print"></i> Open {{ strtolower($audit['noun']) }}</a>
          @endif
          <a class="btn btn-default" href="{{ url($audit['listUrl']) }}?{{ $audit['param'] }}={{ $docId }}"><i class="fas fa-history"></i> {{ $audit['noun'] }} history</a>
          <a class="btn btn-default" href="{{ url($audit['listUrl']) }}">All {{ $audit['plural'] }}</a>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    {{-- ------------------------------------------------ what changed --}}
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">What changed</h3>
        <div class="card-tools audit-legend">
          <span class="audit-old">old value</span>
          <span class="audit-new">new value</span>
        </div>
      </div>
      <div class="card-body">
        @if (count($changes) === 0)
          <p class="mb-0"><b>{{ $event->summary ?: 'No field-level changes were recorded for this event.' }}</b></p>
        @else
          <table class="table table-sm table-bordered audit-table mb-0">
            <thead><tr><th style="width:30%">Field</th><th>Before</th><th>After</th></tr></thead>
            <tbody>
              @foreach ($changes as $change)
                <tr>
                  <td>{{ $change['field'] ?? '' }}</td>
                  <td><span class="{{ ($change['before'] ?? '') !== '' ? 'audit-old' : '' }}">{{ $change['before'] ?? '' }}</span></td>
                  <td><span class="{{ ($change['after'] ?? '') !== '' ? 'audit-new' : '' }}">{{ $change['after'] ?? '' }}</span></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        @endif
      </div>
    </div>

    @if (! $hasSnapshot)
      <div class="card"><div class="card-body">No snapshot was stored for this event.</div></div>
    @else
      {{-- ------------------------------------------------ header before/after --}}
      <div class="card">
        <div class="card-header"><h3 class="card-title">{{ $snapshotTitle }}</h3></div>
        <div class="card-body">
          <table class="table table-sm table-bordered audit-table mb-0">
            <thead>
              <tr>
                <th style="width:22%"></th>
                @if ($twoColumn)
                  <th>Before</th><th>After</th>
                @else
                  <th>Value</th>
                @endif
              </tr>
            </thead>
            <tbody>
              @foreach ($diff['header'] as $row)
                <tr>
                  <th>{{ $row['label'] }}</th>
                  @if ($twoColumn)
                    <td><span class="{{ $row['changed'] ? 'audit-old' : '' }}">{{ $row['before'] }}</span></td>
                    <td><span class="{{ $row['changed'] ? 'audit-new' : '' }}">{{ $row['after'] }}</span></td>
                  @else
                    <td>{{ $row['after'] }}</td>
                  @endif
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>

      {{-- ------------------------------------------------ lines --}}
      @if ($hasLines)
      <div class="card">
        <div class="card-header"><h3 class="card-title">{{ $audit['service']::LINES_HEADING }}</h3></div>
        <div class="card-body table-responsive">
          <table class="table table-sm table-bordered audit-table mb-0">
            <thead>
              <tr>
                @if ($twoColumn)<th style="width:5rem">Change</th>@endif
                <th>{{ $audit['service']::LINE_LABEL }}</th>
                @foreach ($lineFields as $f)<th class="num">{{ $f['label'] }}</th>@endforeach
              </tr>
            </thead>
            <tbody>
              @forelse ($diff['lines'] as $line)
                @if ($twoColumn && $line['status'] === 'removed')
                  <tr class="audit-removed">
                    <td><span class="badge badge-danger">removed</span></td>
                    <td class="audit-strike">{{ $line['title'] }}</td>
                    @foreach ($lineFields as $f)<td class="num audit-strike">{{ $line['before'][$f['key']] }}</td>@endforeach
                  </tr>
                @elseif ($twoColumn && $line['status'] === 'added')
                  <tr class="audit-added">
                    <td><span class="badge badge-success">added</span></td>
                    <td><span class="audit-new">{{ $line['title'] }}</span></td>
                    @foreach ($lineFields as $f)<td class="num"><span class="audit-new">{{ $line['after'][$f['key']] }}</span></td>@endforeach
                  </tr>
                @elseif ($twoColumn && $line['status'] === 'changed')
                  <tr>
                    <td><span class="badge badge-warning">changed</span></td>
                    <td>{{ $line['title'] }}</td>
                    @foreach ($lineFields as $f)
                      <td class="num">
                        @if (! empty($line['changed'][$f['key']]))
                          <span class="audit-old">{{ $line['before'][$f['key']] }}</span><br>
                          <span class="audit-new">{{ $line['after'][$f['key']] }}</span>
                        @else
                          {{ $line['after'][$f['key']] }}
                        @endif
                      </td>
                    @endforeach
                  </tr>
                @else
                  <tr>
                    @if ($twoColumn)<td></td>@endif
                    <td>{{ $line['title'] }}</td>
                    @foreach ($lineFields as $f)<td class="num">{{ ($line['after'] ?? $line['before'])[$f['key']] }}</td>@endforeach
                  </tr>
                @endif
              @empty
                <tr><td colspan="{{ count($lineFields) + ($twoColumn ? 2 : 1) }}" class="text-muted">{{ $audit['service']::NO_LINES_TEXT }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      @endif

      {{-- ------------------------------------------------ payments (invoices only) --}}
      @if ($hasPayments)
        <div class="card">
          <div class="card-header"><h3 class="card-title">Payments</h3></div>
          <div class="card-body">
            <table class="table table-sm table-bordered audit-table mb-0">
              <thead>
                <tr>
                  @if ($twoColumn)<th style="width:5rem">Change</th>@endif
                  <th>Payment</th>
                  @if ($twoColumn)<th class="num">Before</th><th class="num">After</th>@else<th class="num">Amount</th>@endif
                </tr>
              </thead>
              <tbody>
                @forelse ($diff['payments'] as $p)
                  <tr class="{{ $twoColumn && $p['status'] === 'removed' ? 'audit-removed' : ($twoColumn && $p['status'] === 'added' ? 'audit-added' : '') }}">
                    @if ($twoColumn)
                      <td>
                        @if ($p['status'] === 'removed')<span class="badge badge-danger">removed</span>
                        @elseif ($p['status'] === 'added')<span class="badge badge-success">added</span>
                        @elseif ($p['status'] === 'changed')<span class="badge badge-warning">changed</span>
                        @endif
                      </td>
                      <td class="{{ $p['status'] === 'removed' ? 'audit-strike' : '' }}">{{ $p['title'] }}</td>
                      <td class="num"><span class="{{ in_array($p['status'], ['changed', 'removed']) ? 'audit-old' : '' }}">{{ $p['before'] ?? '' }}</span></td>
                      <td class="num"><span class="{{ in_array($p['status'], ['changed', 'added']) ? 'audit-new' : '' }}">{{ $p['after'] ?? '' }}</span></td>
                    @else
                      <td>{{ $p['title'] }}</td>
                      <td class="num">{{ $p['after'] ?? $p['before'] }}</td>
                    @endif
                  </tr>
                @empty
                  <tr><td colspan="{{ $twoColumn ? 4 : 2 }}" class="text-muted">No payments recorded.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>
      @endif
    @endif
  </section>
</div>
@endsection
