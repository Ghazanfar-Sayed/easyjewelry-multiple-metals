{{-- Added after the port — Stock Ledger (App\Services\StockLedgerService); a tab per metal, "All metals" (no grams) first (App\Support\MetalTabs) --}}
@extends('layouts.app')

@php
  $q = fn ($value) => number_format((float) $value, 0);
  $g = fn ($value) => number_format((float) $value, $weight_accuracy);
  $v = fn ($value) => number_format((float) $value, $amount_accuracy);
  $badges = ['in' => 'badge-success', 'out' => 'badge-danger', 'adjust' => 'badge-warning'];
  $range = ($fromdate ? date('d/M/Y', strtotime($fromdate)) : 'the beginning').' to '.($todate ? date('d/M/Y', strtotime($todate)) : 'today');
  $isDetail = $barcode !== '' || $detailItem > 0;
  $summaryUrl = url('/stockledger').($filterQuery ? '?'.http_build_query($filterQuery) : '');
  $lineUrl = fn (array $target) => url('/stockledger').'?'.http_build_query($filterQuery + $target);
  $branchLabel = $branchId === null ? 'All branches' : fetchbranchname($branchId);
@endphp

@push('head')
<style>
  .sl-table th, .sl-table td { vertical-align: middle; white-space: nowrap; }
  .sl-table td.num, .sl-table th.num { text-align: right; }
  .sl-table thead th { background: #aebcd4; color: #13203a; text-align: center; }
  .sl-table tr.sl-edge td { background: #fff3cd; font-weight: bold; }
  .sl-table td.sl-close { font-weight: bold; }
  .sl-totals tr.sl-all td { font-weight: bold; background: #f1f3f6; }
  .sl-box { border: 1px solid #ced4da; border-radius: 6px; padding: 8px 12px; margin-bottom: 10px; }
  .sl-box h6 { text-transform: uppercase; color: #6c757d; font-size: .75rem; margin: 0 0 4px; }
  .sl-box .sl-v { font-size: 1.15rem; font-weight: bold; }
  .sl-box .sl-w { font-size: .85rem; color: #495057; }
  .sl-ok { color: #15803d; font-weight: bold; }
  .sl-bad { color: #b91c1c; font-weight: bold; }
  .sl-notes { font-size: .9rem; color: #495057; }
</style>
@endpush

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>{{ $isDetail ? 'Stock Ledger' : $metalTabs->title('Stock Ledger') }}
            @if ($isDetail && $detail)
              &mdash; {{ $detail['barcode'] ?? $detail['item_code'] }}
            @endif
          </h1>
        </div>
        <div class="col-sm-4 text-right">
          @if ($isDetail)
            <a class="btn btn-default" href="{{ $summaryUrl }}"><i class="fas fa-arrow-left"></i> Stock Ledger</a>
            @if ($barcode !== '')
              <a class="btn btn-default" href="{{ url('/barcodehistory?barcode='.urlencode($barcode)) }}" target="_blank">Barcode History</a>
            @endif
          @endif
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    {{-- one tab per metal the branch trades, "All metals" (quantities and values only) first --}}
    @unless ($isDetail)
      @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
    @endunless
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">
          @if ($isDetail)
            Every movement of the period with the running balance; a line opens its document
          @else
            Opening, in, out and closing stock of every barcode and non-barcoded item; a line opens its movements
          @endif
        </h3>
        <h3 class="card-title" style="float:right">{{ $branchLabel }} &nbsp; {{ $periods[$period] }} &nbsp; {{ $range }}</h3>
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
                <option value="{{ $branchId }}" selected>{{ $branchLabel }}</option>
              @endif
            </select>
          </div>
          @unless ($isDetail)
            <div class="col-md-2 mb-2">
              <select class="form-control" id="kind">
                <option value="">Barcoded and non-barcoded</option>
                <option value="barcoded" @selected($options['kind'] === 'barcoded')>Barcoded</option>
                <option value="nonbarcoded" @selected($options['kind'] === 'nonbarcoded')>Non-barcoded</option>
              </select>
            </div>
            <div class="col-md-2 mb-2">
              <select class="form-control" id="item">
                <option value="0">Every item</option>
                @foreach ($items as $item)
                  <option value="{{ $item->id }}" @selected($options['item'] === (int) $item->id)>{{ $item->item_code }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2 mb-2">
              <select class="form-control" id="karat">
                <option value="">Every karat</option>
                @foreach ($karats as $karat)
                  <option value="{{ $karat }}" @selected($options['karat'] === (string) $karat)>{{ $karat }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-3 mb-2">
              <input type="text" class="form-control" id="search" value="{{ $options['search'] }}" placeholder="Barcode, item code or description">
            </div>
            <div class="col-md-3 mb-2 pt-2">
              <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="hide" @checked($options['hide_inactive'])>
                <label class="custom-control-label" for="hide">Hide lines with no movement and no stock</label>
              </div>
            </div>
          @endunless
          <div class="col-md-1 mb-2">
            <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
          </div>
          <div class="col-md-1 mb-2">
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
          </div>
        </div>
      </div>
    </div>

    @if ($isDetail)
      @if (! $detail)
        <div class="card"><div class="card-body"><p class="mb-0">Nothing was recorded for this line in {{ $branchId === null ? 'any branch' : 'this branch' }}.</p></div></div>
      @else
        <div class="card">
          <div class="card-header">
            <h3 class="card-title"><b>{{ $detail['item_code'] }}</b>@if ($detail['barcode']) &nbsp;{{ $detail['barcode'] }}@endif
              &nbsp;{{ $detail['description'] }}{{ $detail['karat'] !== '' ? ' · '.$detail['karat'].'K' : '' }}</h3>
            <span class="badge badge-info" style="float:right;font-size:95%">{{ $detail['barcoded'] ? 'Barcoded' : 'Non-barcoded' }}{{ $detail['status'] !== '' ? ' · '.$detail['status'] : '' }}</span>
          </div>
          <div class="card-body">
            <div class="row">
              @foreach (['opening' => 'Opening', 'in' => 'In', 'out' => 'Out', 'closing' => 'Closing'] as $key => $label)
                <div class="col-md-3 col-6">
                  <div class="sl-box">
                    <h6>{{ $label }}</h6>
                    <div class="sl-v">{{ $v($detail[$key]['value']) }} {{ $currency }}{{ $detail['deemed'] ? ' ≈' : '' }}</div>
                    <div class="sl-w">{{ $q($detail[$key]['qty']) }} pcs · G {{ $g($detail[$key]['gweight']) }} g · P {{ $g($detail[$key]['pweight']) }} g</div>
                  </div>
                </div>
              @endforeach
            </div>

            @php($showBarcode = $detail['barcoded'] && $barcode === '')
            <table class="table table-bordered sl-table" id="table" width="100%">
              <thead>
                <tr>
                  <th rowspan="2">Date</th>
                  <th rowspan="2">Transaction</th>
                  <th rowspan="2">Document</th>
                  @if ($showBarcode)<th rowspan="2">Barcode</th>@endif
                  <th rowspan="2">Party</th>
                  <th rowspan="2">Branch</th>
                  <th colspan="4">Change</th>
                  <th colspan="4">Balance</th>
                </tr>
                <tr>
                  <th>Qty</th><th>G.Wt</th><th>P.Wt</th><th>Value</th>
                  <th>Qty</th><th>G.Wt</th><th>P.Wt</th><th>Value</th>
                </tr>
              </thead>
              <tbody>
                <tr class="sl-edge">
                  <td>{{ $fromdate ? date('d/M/Y', strtotime($fromdate)) : '' }}</td>
                  <td>Opening balance</td><td></td>@if ($showBarcode)<td></td>@endif<td></td><td></td>
                  <td></td><td></td><td></td><td></td>
                  <td class="num">{{ $q($detail['opening']['qty']) }}</td>
                  <td class="num">{{ $g($detail['opening']['gweight']) }}</td>
                  <td class="num">{{ $g($detail['opening']['pweight']) }}</td>
                  <td class="num">{{ $v($detail['opening']['value']) }}</td>
                </tr>
                @foreach ($detail['lines'] as $line)
                  @php($link = \App\Services\StockLedgerService::classicUrl($line))
                  <tr>
                    <td><font color="red"><b>{{ $line['date_display'] }}</b></font></td>
                    <td>
                      <span class="badge {{ $badges[$line['direction']] ?? 'badge-secondary' }}">{{ $line['label'] }}</span>
                      @if ($line['note'] !== '')<br><small class="text-muted">{{ $line['note'] }}</small>@endif
                    </td>
                    <td>
                      @if ($link)<a href="{{ $link }}" target="_blank">{{ $line['document'] }}</a>@else{{ $line['document'] }}@endif
                      {{ $line['reference'] }}
                    </td>
                    @if ($showBarcode)
                      <td><a href="{{ $lineUrl(['barcode' => $line['barcode']]) }}">{{ $line['barcode'] }}</a></td>
                    @endif
                    <td>{{ $line['party'] }}</td>
                    <td><b>{{ $line['branch_name'] }}</b></td>
                    <td class="num">{{ $q($line['qty']) }}</td>
                    <td class="num">{{ $g($line['gweight']) }}</td>
                    <td class="num">{{ $g($line['pweight']) }}</td>
                    <td class="num">{{ $v($line['value']) }}</td>
                    <td class="num sl-close">{{ $q($line['balance']['qty']) }}</td>
                    <td class="num sl-close">{{ $g($line['balance']['gweight']) }}</td>
                    <td class="num sl-close">{{ $g($line['balance']['pweight']) }}</td>
                    <td class="num sl-close">{{ $v($line['balance']['value']) }}</td>
                  </tr>
                @endforeach
                <tr class="sl-edge">
                  <td>{{ $todate ? date('d/M/Y', strtotime($todate)) : '' }}</td>
                  <td>Closing balance</td><td></td>@if ($showBarcode)<td></td>@endif<td></td><td></td>
                  <td></td><td></td><td></td><td></td>
                  <td class="num">{{ $q($detail['closing']['qty']) }}</td>
                  <td class="num">{{ $g($detail['closing']['gweight']) }}</td>
                  <td class="num">{{ $g($detail['closing']['pweight']) }}</td>
                  <td class="num">{{ $v($detail['closing']['value']) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      @endif
    @else
      <div class="card">
        <div class="card-body">
          <table class="table table-bordered table-striped sl-table" id="table" width="100%">
            <thead>
              <tr>
                <th rowspan="2">Item</th>
                <th rowspan="2">Barcode</th>
                <th rowspan="2">Kind</th>
                <th rowspan="2">Description</th>
                <th colspan="{{ $showGrams ? 3 : 2 }}">Opening</th>
                <th colspan="{{ $showGrams ? 3 : 2 }}">In</th>
                <th colspan="{{ $showGrams ? 3 : 2 }}">Out</th>
                <th colspan="{{ $showGrams ? 4 : 2 }}">Closing</th>
              </tr>
              <tr>
                @for ($i = 0; $i < 3; $i++)
                  <th>Qty</th>@if ($showGrams)<th>P.Wt</th>@endif<th>Value</th>
                @endfor
                <th>Qty</th>@if ($showGrams)<th>G.Wt</th><th>P.Wt</th>@endif<th>Value</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($report['rows'] as $row)
                @php($url = $row['kind'] === 'barcoded' ? $lineUrl(['barcode' => $row['barcode']]) : $lineUrl(['detail_item' => $row['item_id']]))
                <tr>
                  <td><a href="{{ $url }}"><b>{{ $row['item_code'] }}</b></a></td>
                  <td>@if ($row['barcode'] !== '')<a href="{{ $url }}">{{ $row['barcode'] }}</a>@else&mdash;@endif</td>
                  <td>{{ $row['kind'] === 'barcoded' ? 'Barcoded' : 'Non-barcoded' }}</td>
                  <td style="white-space:normal">{{ $row['description'] }}@if ($row['status'] !== '' && $row['status'] !== 'In stock' && $row['status'] !== 'Out') <small class="text-muted">({{ $row['status'] }})</small>@endif</td>
                  @foreach (['opening', 'in', 'out'] as $bucket)
                    <td class="num">{{ $q($row[$bucket]['qty']) }}</td>
                    @if ($showGrams)<td class="num">{{ $g($row[$bucket]['pweight']) }}</td>@endif
                    <td class="num">{{ $v($row[$bucket]['value']) }}</td>
                  @endforeach
                  <td class="num sl-close">{{ $q($row['closing']['qty']) }}</td>
                  @if ($showGrams)
                    <td class="num sl-close">{{ $g($row['closing']['gweight']) }}</td>
                    <td class="num sl-close">{{ $g($row['closing']['pweight']) }}</td>
                  @endif
                  <td class="num sl-close" @if ($row['deemed']) title="Part of this value is deemed: no price on the document" @endif>{{ $v($row['closing']['value']) }}{{ $row['deemed'] ? ' ≈' : '' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3 class="card-title">Totals &nbsp;<small class="text-muted">{{ $report['branch'] }}, {{ $range }}</small></h3></div>
        <div class="card-body table-responsive">
          <table class="table table-bordered sl-table sl-totals" width="100%">
            <thead>
              <tr>
                <th rowspan="2">Kind</th>
                @foreach (['Opening', 'In', 'Out', 'Closing'] as $label)<th colspan="{{ $showGrams ? 3 : 2 }}">{{ $label }}</th>@endforeach
              </tr>
              <tr>
                @for ($i = 0; $i < 4; $i++)<th>Qty</th>@if ($showGrams)<th>P.Wt</th>@endif<th>Value ({{ $currency }})</th>@endfor
              </tr>
            </thead>
            <tbody>
              @foreach (['barcoded' => 'Barcoded', 'nonbarcoded' => 'Non-barcoded', 'all' => 'All stock'] as $kind => $label)
                @php($t = $report['totals'][$kind])
                <tr class="{{ $kind === 'all' ? 'sl-all' : '' }}">
                  <td>{{ $label }}</td>
                  @foreach (['opening', 'in', 'out', 'closing'] as $bucket)
                    <td class="num">{{ $q($t[$bucket]['qty']) }}</td>
                    @if ($showGrams)<td class="num">{{ $g($t[$bucket]['pweight']) }}</td>@endif
                    <td class="num">{{ $v($t[$bucket]['value']) }}</td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3 class="card-title">Stock check &nbsp;<small class="text-muted">every movement ever recorded, against the stock on hand now (the Items list figures)</small></h3></div>
        <div class="card-body">
          @if ($check['differences'] === [])
            <p class="sl-ok mb-0">All {{ $check['checked'] }} items match the stock on hand.</p>
          @else
            <p class="sl-bad">{{ count($check['differences']) }} of {{ $check['checked'] }} items do not match. A document the ledger cannot see, or stock written without a document.</p>
            <div class="table-responsive">
              <table class="table table-bordered sl-table">
                <thead>
                  <tr>
                    <th>Item</th><th>Kind</th>
                    <th>Ledger Qty</th><th>Ledger G.Wt</th><th>Ledger P.Wt</th>
                    <th>Stock Qty</th><th>Stock G.Wt</th><th>Stock P.Wt</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($check['differences'] as $diff)
                    <tr>
                      <td><b>{{ $diff['item_code'] }}</b></td>
                      <td>{{ $diff['kind'] === 'barcoded' ? 'Barcoded' : 'Non-barcoded' }}</td>
                      <td class="num">{{ $q($diff['ledger']['qty']) }}</td>
                      <td class="num">{{ $g($diff['ledger']['gweight']) }}</td>
                      <td class="num">{{ $g($diff['ledger']['pweight']) }}</td>
                      <td class="num">{{ $q($diff['stock']['qty']) }}</td>
                      <td class="num">{{ $g($diff['stock']['gweight']) }}</td>
                      <td class="num">{{ $g($diff['stock']['pweight']) }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>
    @endif

    <div class="card collapsed-card">
      <div class="card-header">
        <h3 class="card-title">How the figures are worked out</h3>
        <div class="card-tools"><button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button></div>
      </div>
      <div class="card-body sl-notes">
        @include('partials.stock-ledger-notes', ['branchId' => $branchId])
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

  $('#fromdate,#todate').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  });

  var detail = @json($isDetail ? array_filter(['barcode' => $barcode, 'detail_item' => $detailItem ?: null]) : (object) []);
  // the open metal tab stays across a new filter (App\Support\MetalTabs)
  var metal = @json($metalTabs->show() ? $metalTabs->current : null);

  function applyfilter() {
    var params = new URLSearchParams();
    params.set("period", $("#period").val());

    // only "Custom Date" sends dates; every other preset is worked out on the server
    if ($("#period").val() === "custom") {
      params.set("fromdate", $("#fromdate").val());
      params.set("todate", $("#todate").val());
    }
    params.set("branch", $("#branch").val());

    if ($("#kind").length) {
      if ($("#kind").val()) params.set("kind", $("#kind").val());
      if ($("#item").val() !== "0") params.set("item", $("#item").val());
      if ($("#karat").val()) params.set("karat", $("#karat").val());
      if ($.trim($("#search").val()) !== "") params.set("search", $.trim($("#search").val()));
      if (! $("#hide").is(":checked")) params.set("hide", "0");
    }
    if (metal) params.set("metal", metal);
    $.each(detail, function (key, value) { params.set(key, value); });

    window.location = window.location.pathname + "?" + params.toString();
  }

  // picking a preset filters straight away; "Custom Date" waits for the From / To boxes
  $("#period").on("change", function () {
    if ($(this).val() !== "custom") {
      applyfilter();
    }
  });

  // the boxes always show the range the report used, so changing one means a custom range
  $("#fromdate,#todate").on("changeDate change", function () {
    $("#period").val("custom");
  });

  $("#search").on("keypress", function (e) {
    if (e.which === 13) applyfilter();
  });

  $("#filterbydate").on("click", applyfilter);

  var title = @json(($isDetail ? 'Stock Ledger' : $metalTabs->title('Stock Ledger')).' '.($isDetail ? ($detail['barcode'] ?? ($detail['item_code'] ?? '')) : '').' '.$branchLabel.' '.$range);

  $('#table').DataTable({
      "scrollX": true,
      @if ($isDetail)
      "paging": false,
      // the movements arrive in the order they happened
      "ordering": false,
      @else
      "pageLength": 50,
      "order": [],
      @endif
      dom: 'Bfrtip',
      buttons: [
          { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: title },
          { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: title },
          { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: title },
          { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: title },
          { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: title }
      ]
  });
});
</script>
@endpush
