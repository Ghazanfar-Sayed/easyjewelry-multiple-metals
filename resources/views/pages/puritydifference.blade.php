{{-- Added after the port — Purity Difference (App\Services\PurityDifferenceReport): purchases bought at another purity than the item's standard one --}}
@extends('layouts.app')

@php
  $reports = \App\Services\PurityDifferenceReport::class;
  $range = ($fromdate ? date('d/M/Y', strtotime($fromdate)) : 'the beginning').' to '.($todate ? date('d/M/Y', strtotime($todate)) : 'today');
@endphp

@push('head')
<style>
  .pd-table th, .pd-table td { vertical-align: middle; white-space: nowrap; }
  .pd-table td.num, .pd-table th.num { text-align: right; }
  .pd-table tr.pd-metal-total td { font-weight: bold; background: #f1f3f6; }
  .pd-table tr.pd-grand-total td { font-weight: bold; background: #dee2e6; border-top: 3px double #343a40; }
  .pd-note { font-size: .9rem; color: #495057; }
</style>
@endpush

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>Purity Difference</h1>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Purchases bought at another purity than the item's standard one</h3>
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
          @if (count($metals) > 1)
          <div class="col-md-2 mb-2">
            <select class="form-control" id="metal">
              <option value="0">All metals</option>
              @foreach ($metals as $id => $name)
                <option value="{{ $id }}" @selected($report['metal_id'] === (int) $id)>{{ $name }}</option>
              @endforeach
            </select>
          </div>
          @endif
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
        <table class="table table-bordered table-sm pd-table" id="table" width="100%">
          <thead>
            <tr>
              <th>Date</th>
              <th>Document</th>
              <th>Type</th>
              <th>Party</th>
              <th>Item</th>
              <th>Karat</th>
              @foreach ($reports::FIGURES as $figure => $label)
                <th class="num">{{ $label }}{{ $figure === 'amount' ? ' ('.$currency.')' : '' }}</th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            @foreach ($lines as $line)
              @php($url = $line['kind'] === 'line' ? \App\Services\StockLedgerService::classicUrl($line) : null)
              <tr class="pd-{{ str_replace('_', '-', $line['kind']) }}">
                <td>{{ $line['date'] ? date('d/m/Y', strtotime($line['date'])) : '' }}</td>
                <td>
                  @if ($url)<a href="{{ $url }}">{{ $line['number'] }}</a>@else{{ $line['number'] }}@endif
                  @if ($line['refnumber'])<small class="text-muted">{{ $line['refnumber'] }}</small>@endif
                </td>
                <td>{{ $line['type'] }}</td>
                <td>{{ $line['party'] }}</td>
                <td>{{ $line['item_code'] }}</td>
                <td>{{ $line['karat'] }}</td>
                @foreach (array_keys($reports::FIGURES) as $figure)
                  <td class="num">{{ $reports::format($figure, $line[$figure]) }}</td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
        @if ($lines === [])
          <p class="text-center text-muted mt-3">No purchase with a purity difference in this period.</p>
        @endif

        <p class="pd-note mt-3 mb-0">@include('partials.purity-difference-notes')</p>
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
    ["branch", "metal"].forEach(function (name) {
      var value = $("#" + name).val();
      if (value && value !== "0") params.set(name, value);
    });

    window.location = window.location.pathname + "?" + params.toString();
  }

  $("#filterbydate").on("click", applyfilter);
  $("#branch,#metal").on("change", applyfilter);
  $("#period").on("change", function () { if ($(this).val() !== "custom") applyfilter(); });

  @if ($lines !== [])
  var title = @json('Purity Difference '.$report['branch'].' '.$report['metal'].' '.$range);
  $('#table').DataTable({
      "scrollX": true,
      // the totals stay under the lines
      "paging": false,
      "ordering": false,
      dom: 'Bfrtip',
      buttons: [
          { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: title },
          { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: title },
          { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: title },
          { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: title, orientation: 'landscape', pageSize: 'A4',
            customize: function (doc) { doc.defaultStyle.fontSize = 7; doc.styles.tableHeader.fontSize = 7; } },
          { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: title,
            customize: function (win) { $(win.document.head).append('<style>@page { size: A4 landscape; margin: 8mm; } table { font-size: 9px !important; } th, td { padding: 2px !important; }</style>'); } }
      ]
  });
  @endif
});
</script>
@endpush
