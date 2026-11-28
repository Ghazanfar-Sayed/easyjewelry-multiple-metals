{{-- Report Center > Opening Balances: one of the five opening balance reports (Pages\OpeningbalancereportsController,
     App\Services\OpeningBalanceReports; the panel's Reports > Opening Balances shows the same). --}}
@extends('layouts.app')

@use('App\Services\OpeningBalanceReports')

@php
  $rows = $report['rows'];
  // the closing total (or the summary's check line) is the <tfoot>: every export and Print repeat it (footer: true)
  $last = end($rows);
  $footer = $last !== false && in_array($last['_kind'], ['total', 'check'], true) ? array_pop($rows) : null;
  // the summary and Opening Stock are laid out in sections / karat totals: they keep their order
  $ordered = in_array($slug, [OpeningBalanceReports::SUMMARY, OpeningBalanceReports::STOCK], true);
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1>{{ $title }}</h1>
            <p class="text-muted mb-0">{{ $description }}. Amounts in {{ $home }} at today's rates, as the Trial Balance values them.</p>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <form method="get" action="{{ url('/'.$path) }}" class="form-inline mb-3">
            @if ($metalTabs && $metalTabs->show())
              <input type="hidden" name="metal" value="{{ $metalTabs->current }}">
            @endif
            @if ($branches !== [])
              <label class="mr-2">Branch</label>
              <select name="branch" class="form-control mr-3">
                <option value="">All branches</option>
                @foreach ($branches as $id => $name)
                  <option value="{{ $id }}" @selected($branch === (int) $id)>{{ $name }}</option>
                @endforeach
              </select>
            @endif
            <label class="mr-2">Opening date from</label>
            <input type="date" name="fromdate" value="{{ $fromdate }}" class="form-control mr-3">
            <label class="mr-2">to</label>
            <input type="date" name="todate" value="{{ $todate }}" class="form-control mr-3">
            @if (($partyTypes ?? []) !== [])
              <label class="mr-2" for="obr-party-type">Party type</label>
              <select name="party_type" id="obr-party-type" class="form-control mr-3">
                <option value="">All party types</option>
                @foreach ($partyTypes as $id => $name)
                  <option value="{{ $id }}" @selected($partyType === (int) $id)>{{ $name }}</option>
                @endforeach
              </select>
            @endif
            <button type="submit" class="btn btn-warning mr-2">Filter</button>
            <a href="{{ url('/'.$path) }}" class="btn btn-default">Clear</a>
          </form>

          @if ($metalTabs)
            @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
          @endif

          @if ($report['notes'] !== [])
            <div class="alert alert-warning" role="status">
              <ul class="mb-0">
                @foreach ($report['notes'] as $note)
                  <li>{{ $note }}</li>
                @endforeach
              </ul>
            </div>
          @endif

          <table class="table table-bordered table-striped" id="table" width="100%">
            <thead>
              <tr>
                @foreach ($report['columns'] as [$key, $label, $type])
                  <th @class(['text-right' => OpeningBalanceReports::numeric($type)])>{{ $label }}</th>
                @endforeach
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as $row)
                <tr @class(['font-weight-bold' => $row['_kind'] !== 'row', 'table-active' => in_array($row['_kind'], ['section', 'subtotal'], true)])>
                  @foreach ($report['columns'] as [$key, $label, $type])
                    <td @class(['text-right' => OpeningBalanceReports::numeric($type)])>{!! OpeningBalanceReports::cell($row, $key, $type, $home) !!}</td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
            @if ($footer)
              <tfoot>
                <tr @class(['text-success' => $footer['_kind'] === 'check' && ($report['balanced'] ?? true), 'text-danger' => $footer['_kind'] === 'check' && ! ($report['balanced'] ?? true)])>
                  @foreach ($report['columns'] as [$key, $label, $type])
                    <th @class(['text-right' => OpeningBalanceReports::numeric($type)])>{!! OpeningBalanceReports::cell($footer, $key, $type, $home) !!}</th>
                  @endforeach
                </tr>
              </tfoot>
            @endif
          </table>
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    var title = @json($title);
    $('#table').DataTable({
        dom: 'Bfrtip',
        paging: false,
        @if ($ordered)
        ordering: false,
        @else
        order: [],
        @endif
        language: { emptyTable: 'No openings for this branch and these dates.', zeroRecords: 'No opening matches your search.' },
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: title, footer: true },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: title, footer: true },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: title, footer: true },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: title, footer: true, orientation: 'landscape' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: title, footer: true }
        ]
    });
});
</script>
@endpush
