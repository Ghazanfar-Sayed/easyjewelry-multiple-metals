{{-- Added after the port — Profit & Loss Statement (App\Services\TradingProfitService) --}}
@extends('layouts.app')

@push('head')
<style>
  .pnl-table th, .pnl-table td { vertical-align: middle; }
  .pnl-table td.num, .pnl-table th.num { text-align: right; white-space: nowrap; }
  .pnl-head th { background:#aebcd4; color:#13203a; }
  .pnl-total td { background:#7a9cc6; color:#fff; font-weight:bold; }
  .pnl-summary td { background:#ffe49a; font-weight:bold; font-size:1.15rem; }
  .pnl-unfixed { color:#d33; }
  .pnl-gross td { background:#e36c0a; color:#fff; font-weight:bold; font-size:1.1rem; }
  .pnl-net td { background:#92d050; color:#13203a; font-weight:bold; font-size:1.25rem; }
  .pnl-note { color:#6c757d; font-size:.85rem; }
</style>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Profit &amp; Loss Statement
            <small class="d-block text-muted" style="font-weight:400">What the business earned in the period: metal and making sold against metal and making bought, less expenses</small>
          </h3>
          <h3 class="card-title" style="float:right">{{ $pnl['branch'] }} &nbsp; {{ $periods[$period] }}@if ($period !== 'all') &nbsp; {{ date('d/M/Y', strtotime($pnl['from'])) }} &ndash; {{ date('d/M/Y', strtotime($pnl['to'])) }}@endif</h3>
        </div>
        <div class="card-body">

        <div class="daterangefilter">
          <div class="row">

          <div class="col-md-2">
            <select class="form-control" id="period">
              @foreach ($periods as $value => $label)
                <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-3">
            <div class="input-group">
                <div class="input-group-prepend">
                      <span class="input-group-text"><b>From</b></span>
                    </div>
                    <input type="text" class="form-control" id="fromdate" value="{{ $getfromdate }}" autocomplete="off" placeholder="dd/mm/yyyy">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                    </div>
            </div>
          </div>

          <div class="col-md-3">
            <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                    </div>
                    <input type="text" class="form-control" id="todate" value="{{ $gettodate }}" autocomplete="off" placeholder="dd/mm/yyyy">
                    <div class="input-group-append">
                      <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                    </div>
            </div>
          </div>

          <div class="col-md-2">
            <select class="form-control" id="branch">
            @if ((int) $rowuser->branch == 0)
                <option value="0">All</option>
                {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
            @else
                <option value="{{ $rowuser->branch }}" selected>{{ fetchbranchname($rowuser->branch) }}</option>
            @endif
            </select>
          </div>

          <div class="col-md-1">
              <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
          </div>
          <div class="col-md-1">
              <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
          </div>

          </div>
        </div>

        <br>

        @php
          $sides = [
            ['key' => 'sell', 'title' => 'Sales Summary', 'subtitle' => 'metal and making that left the company'],
            ['key' => 'buy',  'title' => 'Purchase Summary', 'subtitle' => 'metal and making that came in'],
          ];
        @endphp

        @foreach ($sides as $side)
          @php($rows = $pnl[$side['key']]['rows'])
          @php($totals = $pnl[$side['key']]['totals'])

          <table class="table table-bordered pnl-table" width="100%">
            <thead class="pnl-head">
              <tr>
                <th>Transaction</th>
                <th>Type</th>
                <th class="num">Pure Amount</th>
                <th class="num">Gold Price</th>
                <th class="num">Making</th>
                <th class="num">Total</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as $row)
                <tr>
                  <td>{{ $row['label'] }}</td>
                  <td>{{ $row['type'] }}</td>
                  <td class="num {{ $row['pure_counted'] ? '' : 'pnl-unfixed' }}"
                      title="{{ $row['pure_counted'] ? '' : 'Unfixed: the price of this metal has not been agreed yet, so it is not part of Total Pure Fix' }}">
                    {{ number_format($row['pure'], $weight_accuracy) }} <b>g</b>
                  </td>
                  <td class="num">{{ number_format($row['gold'], $amount_accuracy) }}</td>
                  <td class="num">{{ number_format($row['making'], $amount_accuracy) }}</td>
                  <td class="num">{{ number_format($row['total'], $amount_accuracy) }}</td>
                </tr>
              @endforeach
            </tbody>
            <tbody>
              <tr class="pnl-total">
                <td colspan="2">Total Pure Fix</td>
                <td class="num">{{ number_format($totals['pure'], $weight_accuracy) }} <b>g</b></td>
                <td class="num">{{ number_format($totals['gold'], $amount_accuracy) }}</td>
                <td class="num">{{ number_format($totals['making'], $amount_accuracy) }}</td>
                <td class="num">{{ number_format($totals['total'], $amount_accuracy) }}</td>
              </tr>
              <tr class="pnl-summary">
                <td colspan="2">{{ $side['title'] }}</td>
                <td class="num">{{ number_format($totals['pure'], $weight_accuracy) }} <b>g</b></td>
                <td class="num" colspan="3">{{ number_format($totals['total'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
              </tr>
            </tbody>
          </table>
          <p class="pnl-note">
            {{ $side['subtitle'] }} &mdash; unfixed pure weight ({{ number_format($totals['pure_unfixed'], $weight_accuracy) }} g, in red)
            is shown but not counted: only its making is earned, the metal is still an open position with the party.
          </p>
          <br>
        @endforeach

        <table class="table table-bordered pnl-table" width="100%">
          <tbody>
            <tr>
              <td>Metal margin <span class="pnl-note">(gold sold {{ number_format($pnl['sell']['totals']['gold'], $amount_accuracy) }} &minus; gold bought {{ number_format($pnl['buy']['totals']['gold'], $amount_accuracy) }})</span></td>
              <td class="num">{{ number_format($pnl['metal_margin'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
            <tr>
              <td>Making margin <span class="pnl-note">(making earned {{ number_format($pnl['sell']['totals']['making'], $amount_accuracy) }} &minus; making paid {{ number_format($pnl['buy']['totals']['making'], $amount_accuracy) }})</span></td>
              <td class="num">{{ number_format($pnl['making_margin'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
            <tr class="pnl-gross">
              <td>Gross Profit <span style="font-weight:normal">({{ number_format($pnl['sell']['totals']['total'], $amount_accuracy) }} &minus; {{ number_format($pnl['buy']['totals']['total'], $amount_accuracy) }})</span></td>
              <td class="num">{{ number_format($pnl['gross_profit'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
            <tr>
              <td>Expenses <span class="pnl-note">(cheques and journals on Expense accounts, VAT free)</span></td>
              <td class="num">&minus;{{ number_format($pnl['expenses'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
            @if (abs($pnl['other_income']) > 0)
            <tr>
              <td>Other income <span class="pnl-note">(Sales Income / Other Income accounts)</span></td>
              <td class="num">{{ number_format($pnl['other_income'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
            @endif
            <tr class="pnl-net">
              <td>Net Profit</td>
              <td class="num">{{ number_format($pnl['net_profit'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
          </tbody>
        </table>

        @if ($pnl['position']['balanced'])
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <b>Position balanced.</b> {{ number_format($pnl['position']['sell_pure'], $weight_accuracy) }} g of fixed metal went out and
            {{ number_format($pnl['position']['buy_pure'], $weight_accuracy) }} g came in, so the gross profit above is fully realised.
          </div>
        @else
          <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <b>Open position: {{ number_format($pnl['position']['difference'], $weight_accuracy) }} g.</b>
            {{ number_format($pnl['position']['sell_pure'], $weight_accuracy) }} g of fixed metal went out against
            {{ number_format($pnl['position']['buy_pure'], $weight_accuracy) }} g in. The two "Total Pure Fix" figures only match once every
            open weight has been priced by a Metal Fixing, so part of the gross profit above is still an unrealised metal position,
            not a trading result.
          </div>
        @endif

        <p class="pnl-note">
          Every amount is VAT free and converted to {{ $currency }} with the document's own exchange rate.
          Fix documents contribute their gold value and their making; Unfix documents contribute only their making,
          because their metal is settled in weight with the party and gets its price later, on a Metal Fixing.
          Item-level profit has its own reports: <a href="{{ url('/makingpnlbybarcode') }}">Making PnL</a> for barcoded pieces and the
          FIFO block on <a href="{{ url('/profitandlosssheet') }}">Position &amp; Non-Barcoded Profit</a> for non-barcoded items.
        </p>

        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  var branch = "{{ $branch }}";

  if (branch == "branch") {
    $("#branch").val(0);
  } else {
    $("#branch").val(branch);
  }

  $('#fromdate,#todate').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  });

  function applyfilter() {
    var query = "?period=" + encodeURIComponent($("#period").val());

    // only "Custom Date" sends dates; every other preset is worked out on the server
    if ($("#period").val() === "custom") {
      query += "&fromdate=" + encodeURIComponent($('#fromdate').val())
             + "&todate=" + encodeURIComponent($('#todate').val());
    }

    window.location = window.location.pathname + query + "&branch=" + encodeURIComponent($('#branch').val());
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

  $("#filterbydate").on("click", applyfilter);

});
</script>
@endpush
