{{-- Added after the port — Non-barcode Stock by Purity (App\Services\NonBarcodeStockByPurityService): Metal → Purity → item, QuickBooks Inventory Valuation Summary layout --}}
@extends('layouts.app')

@php
  $num = fn (?float $value, int $decimals) => $value === null ? '' : number_format($value, $decimals);
  $neg = fn (?float $value) => $value !== null && $value < 0 && ! \App\Services\NonBarcodeStockByPurityService::isZero($value) ? 'text-danger' : '';
  $asof = date('d/M/Y', strtotime($report['as_of']));
@endphp

@push('head')
<style>
  .np-table th, .np-table td { vertical-align: middle; }
  .np-table td.num, .np-table th.num { text-align: right; white-space: nowrap; }
  .np-table thead th { text-align: center; }
  .np-table tr.np-metal td { background: #e9ecef; font-weight: bold; font-size: 1.05rem; }
  .np-table tr.np-purity td { background: #f8f9fa; font-weight: bold; }
  .np-table tr.np-purity td:first-child, .np-table tr.np-purity-total td:first-child { padding-left: 1.5rem; }
  .np-table tr.np-item td:first-child { padding-left: 2.5rem; }
  .np-table tr.np-purity-total td { font-weight: bold; border-top: 2px solid #adb5bd; }
  .np-table tr.np-metal-total td { font-weight: bold; background: #f1f3f6; border-top: 2px solid #6c757d; }
  .np-table tr.np-grand-total td { font-weight: bold; background: #dee2e6; border-top: 3px double #343a40; font-size: 1.05rem; }
  .np-note { font-size: .9rem; color: #495057; }
</style>
@endpush

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>Non-barcode Stock by Purity</h1>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Non-barcoded stock grouped by metal and purity, one line per item; an item code opens its movements</h3>
        <h3 class="card-title" style="float:right">{{ $report['branch'] }} &nbsp; {{ $report['metal'] }} &nbsp; as of {{ $asof }}</h3>
      </div>
      <div class="card-body">
        <div class="row">
          <div class="col-md-2 mb-2">
            <input type="text" class="form-control" id="asof" value="{{ $getasof }}" autocomplete="off" placeholder="As of dd/mm/yyyy">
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
          <div class="col-md-3 mb-2 pt-2">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" id="hide" @checked($hideZero)>
              <label class="custom-control-label" for="hide">Hide zero lines</label>
            </div>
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
        <table class="table table-bordered np-table" id="table" width="100%">
          <thead>
            <tr>
              <th>Item Code</th>
              <th>Description</th>
              <th class="num">Pcs</th>
              <th class="num">Gross g</th>
              <th class="num">Pure g</th>
              <th class="num">Making/g ({{ $currency }})</th>
              <th class="num">Making value ({{ $currency }})</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($lines as $line)
              <tr class="np-{{ str_replace('_', '-', $line['kind']) }}">
                <td>
                  @if ($line['kind'] === 'item')
                    <a href="{{ url('/viewnonbarcodes').'?'.http_build_query(['id' => $line['item_id'], 'branch' => $report['branch_id'] ?? 0]) }}">{{ $line['label'] }}</a>
                  @else
                    {{ $line['label'] }}
                  @endif
                </td>
                <td>{{ $line['description'] }}</td>
                <td class="num {{ $neg($line['qty']) }}">{{ $num($line['qty'], 0) }}</td>
                <td class="num {{ $neg($line['gweight']) }}">{{ $num($line['gweight'], $weight_accuracy) }}</td>
                <td class="num {{ $neg($line['pweight']) }}">{{ $num($line['pweight'], $weight_accuracy) }}</td>
                <td class="num">{{ $num($line['making_rate'], $amount_accuracy) }}</td>
                <td class="num {{ $neg($line['making']) }}">{{ $num($line['making'], $amount_accuracy) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        @if ($lines === [])
          <p class="text-center text-muted mt-3">No non-barcoded stock for these filters. Untick "Hide zero lines" to list every non-barcoded item.</p>
        @endif

        <p class="np-note mt-3 mb-0">
          Quantities and weights are the stock on {{ $asof }} (every movement up to and including that day; voided documents left out).
          Making/g is today's making rate of the stock on hand, also for an earlier date; Making value = Gross g &times; Making/g.
          @unless ($report['one_metal'])
            Grams of different metals are not added up, so the TOTAL line shows pieces and making value only.
          @endunless
          Negative balances are in red.
        </p>
      </div>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  var branch = @json($branchId === null ? 0 : $branchId);
  $("#branch").val(branch);

  $('#asof').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  });

  function applyfilter() {
    var params = new URLSearchParams();
    if ($.trim($("#asof").val()) !== "") params.set("asof", $.trim($("#asof").val()));
    params.set("branch", $("#branch").val());
    if ($("#metal").val() !== "0") params.set("metal", $("#metal").val());
    if (! $("#hide").is(":checked")) params.set("hide", "0");

    window.location = window.location.pathname + "?" + params.toString();
  }

  $("#filterbydate").on("click", applyfilter);
  $("#metal,#branch,#hide").on("change", applyfilter);

  var title = @json('Non-barcode Stock by Purity '.$report['branch'].' '.$report['metal'].' as of '.$asof);

  @if ($lines !== [])
  $('#table').DataTable({
      "scrollX": true,
      // a grouped report: the lines keep their order (metal, purity, item, totals)
      "paging": false,
      "ordering": false,
      "searching": false,
      dom: 'Bfrtip',
      buttons: [
          { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: title },
          { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: title },
          { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: title },
          { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: title },
          { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: title }
      ]
  });
  @endif
});
</script>
@endpush
