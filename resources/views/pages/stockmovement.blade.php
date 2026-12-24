{{-- Added after the port — Stock Movement (App\Services\StockMovementReport): opening, inward, outward and closing grams per karat / category / item --}}
@extends('layouts.app')

@php
  $reports = \App\Services\StockMovementReport::class;
  $range = ($fromdate ? date('d/M/Y', strtotime($fromdate)) : 'the beginning').' to '.($todate ? date('d/M/Y', strtotime($todate)) : 'today');
  $columns = [];
  foreach (array_keys($reports::BUCKETS) as $bucket) {
      foreach (array_keys($reports::METRICS) as $metric) {
          $columns[] = $bucket.'_'.$metric;
      }
  }
@endphp

@push('head')
<style>
  .sm-table th, .sm-table td { vertical-align: middle; white-space: nowrap; }
  .sm-table td.num { text-align: right; }
  .sm-table thead th { text-align: center; }
  .sm-table tr.sm-metal td { background: #e9ecef; font-weight: bold; }
  .sm-table tr.sm-metal-total td { font-weight: bold; background: #f1f3f6; border-top: 2px solid #6c757d; }
  .sm-table tr.sm-grand-total td { font-weight: bold; background: #dee2e6; border-top: 3px double #343a40; }
  .sm-note { font-size: .9rem; color: #495057; }
</style>
@endpush

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>Stock Movement</h1>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Opening, inward, outward and closing stock in gross, stone, net and pure weight</h3>
        <h3 class="card-title" style="float:right">{{ $report['branch'] }} &nbsp; {{ $report['metal'] }} &nbsp; {{ $range }}</h3>
      </div>
      <div class="card-body">
        <div class="row">
          <div class="col-md-2 mb-2">
            <select class="form-control" id="period">
              @foreach ($periods as $value => $label)
                <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-2 mb-2">
            <input type="text" class="form-control" id="fromdate" value="{{ $getfromdate }}" autocomplete="off" placeholder="From dd/mm/yyyy">
          </div>
          <div class="col-md-2 mb-2">
            <input type="text" class="form-control" id="todate" value="{{ $gettodate }}" autocomplete="off" placeholder="To dd/mm/yyyy">
          </div>
          <div class="col-md-2 mb-2">
            <select class="form-control" id="branch">
              @if ($allBranches)
                <option value="0">All branches</option>
                {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
              @else
                <option value="{{ $branchId }}" selected>{{ $report['branch'] }}</option>
              @endif
            </select>
          </div>
          <div class="col-md-2 mb-2">
            <select class="form-control" id="metal">
              <option value="0">All metals</option>
              @foreach ($metals as $id => $name)
                <option value="{{ $id }}" @selected($report['metal_id'] === (int) $id)>{{ $name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-2 mb-2">
            <select class="form-control" id="group">
              @foreach ($reports::GROUPS as $value => $label)
                <option value="{{ $value }}" @selected($report['group'] === $value)>By {{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-2 mb-2">
            <select class="form-control" id="kind">
              <option value="">Barcoded and non-barcoded</option>
              @foreach ($reports::KINDS as $value => $label)
                <option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-1 mb-2">
            <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
          </div>
          <div class="col-md-1 mb-2">
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <table class="table table-bordered table-sm sm-table" id="table" width="100%">
          <thead>
            <tr>
              <th rowspan="2">{{ $reports::GROUPS[$report['group']] }}</th>
              @foreach ($reports::BUCKETS as $heading)
                <th colspan="{{ count($reports::METRICS) }}">{{ $heading }}</th>
              @endforeach
            </tr>
            <tr>
              @foreach ($reports::BUCKETS as $heading)
                @foreach ($reports::METRICS as $label)
                  <th>{{ $label }}</th>
                @endforeach
              @endforeach
            </tr>
          </thead>
          <tbody>
            @foreach ($lines as $line)
              @php($query = $reports::ledgerQuery($report, $line, $kind))
              <tr class="sm-{{ str_replace('_', '-', $line['kind']) }}">
                <td>
                  @if ($query)<a href="{{ url('/stockledger').'?'.http_build_query($query) }}">{{ $line['label'] }}</a>@else{{ $line['label'] }}@endif
                  @if ($line['description'] !== '')<small class="text-muted">{{ $line['description'] }}</small>@endif
                </td>
                @foreach ($columns as $column)
                  <td class="num {{ $line[$column] < 0 && ! $reports::isZero($line[$column]) ? 'text-danger' : '' }}">{{ $reports::format($column, $line[$column]) }}</td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
        @if ($lines === [])
          <p class="text-center text-muted mt-3">No stock in this period.</p>
        @endif

        <p class="sm-note mt-3 mb-0">@include('partials.stock-movement-notes')</p>
      </div>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $("#branch").val(@json($branchId ?? 0));

  $('#fromdate, #todate').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  }).on("changeDate", function () { $("#period").val("custom"); });

  function applyfilter() {
    var params = new URLSearchParams();
    params.set("period", $("#period").val());
    if ($("#period").val() === "custom") {
      params.set("fromdate", $.trim($("#fromdate").val()));
      params.set("todate", $.trim($("#todate").val()));
    }
    ["branch", "metal", "group", "kind"].forEach(function (name) {
      var value = $("#" + name).val();
      if (value && value !== "0") params.set(name, value);
    });

    window.location = window.location.pathname + "?" + params.toString();
  }

  $("#filterbydate").on("click", applyfilter);
  $("#branch,#metal,#group,#kind").on("change", applyfilter);
  $("#period").on("change", function () { if ($(this).val() !== "custom") applyfilter(); });

  @if ($lines !== [])
  var title = @json('Stock Movement '.$report['branch'].' '.$report['metal'].' '.$range);
  // the files have one heading row: "Opening Gross", "Inward Pure" ...
  var headings = @json(collect($reports::BUCKETS)->flatMap(fn ($heading) => collect($reports::METRICS)->map(fn ($label) => $heading.' '.$label)->values())->prepend($reports::GROUPS[$report['group']])->values());
  var options = { format: { header: function (data, index) { return headings[index]; } } };
  $('#table').DataTable({
      "scrollX": true,
      // a grouped report: the lines keep their order (metal, lines, totals)
      "paging": false,
      "ordering": false,
      "searching": false,
      dom: 'Bfrtip',
      buttons: [
          { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: title, exportOptions: options },
          { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: title, exportOptions: options },
          { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: title, exportOptions: options },
          { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: title, exportOptions: options, orientation: 'landscape', pageSize: 'A3',
            customize: function (doc) { doc.defaultStyle.fontSize = 7; doc.styles.tableHeader.fontSize = 7; } },
          { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: title, exportOptions: options,
            customize: function (win) { $(win.document.head).append('<style>@page { size: A4 landscape; margin: 8mm; } table { font-size: 8px !important; } th, td { padding: 2px !important; }</style>'); } }
      ]
  });
  @endif
});
</script>
@endpush
