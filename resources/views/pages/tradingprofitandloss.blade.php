{{-- Added after the port — Profit & Loss Statement (App\Services\TradingProfitService).
     Metal tabs (?metal=, App\Support\MetalTabs): "All metals" is money only ($showgrams false), a
     metal tab that metal's lines and grams; $metalname names the price / summary ("Silver Price"). --}}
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
  .pnl-sum-table th, .pnl-sum-table td { border:1px solid #000 !important; }
  .pnl-sum-title th { background:#ffff00; color:#000; text-align:center; font-size:1.35rem; font-weight:bold; }
  .pnl-sum-head th { background:#f1f3f6; color:#13203a; }
  .pnl-sum-table td.lbl { font-weight:bold; }
  .pnl-sum-net td { font-weight:bold; font-size:1.25rem; }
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
          <h3 class="card-title">{{ $pagetitle }}
            <small class="d-block text-muted" style="font-weight:400">What the business earned in the period: metal and making sold against the priced metal bought</small>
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
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
        @if ($metal !== null)
          <p class="pnl-note">{{ \App\Services\TradeReportMetal::NOTE }} Expenses and other income belong to no metal: they are on All metals only.</p>
        @elseif (! $showgrams)
          <p class="pnl-note">All metals: money only. Open a metal tab for its grams.</p>
        @endif

        @php
          $sides = [
            ['key' => 'sell', 'title' => 'Sales Summary', 'subtitle' => 'metal and making that left the company', 'making' => true],
            // priced metal only: no making, so no Total either (it would be the Metal Price again)
            ['key' => 'buy',  'title' => 'Purchase Summary', 'subtitle' => 'priced metal that came in', 'making' => false],
          ];
        @endphp

        @foreach ($sides as $side)
          @php($rows = $pnl[$side['key']]['rows'])
          @php($totals = $pnl[$side['key']]['totals'])
          {{-- a Stones column only when the sales of the period carried stones (App\Support\Stones) --}}
          @php($stones = $side['making'] && round((float) ($totals['stones'] ?? 0), $amount_accuracy) != 0)

          <table class="table table-bordered pnl-table" width="100%">
            <thead class="pnl-head">
              <tr>
                <th>Transaction</th>
                <th>Type</th>
                @if ($showgrams)
                  <th class="num">Pure Amount</th>
                @endif
                <th class="num">{{ $metalname }} Price</th>
                @if ($side['making'])
                  <th class="num">Making</th>
                  @if ($stones)
                    <th class="num">Stones</th>
                  @endif
                  <th class="num" title="The stock making of what went out; for reading only, not part of Total">Making Cost</th>
                  <th class="num">Total</th>
                @endif
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as $row)
                <tr>
                  <td>{{ $row['label'] }}</td>
                  <td>{{ $row['type'] }}</td>
                  @if ($showgrams)
                  <td class="num {{ $row['pure_counted'] ? '' : 'pnl-unfixed' }}"
                      title="{{ $row['pure_counted'] ? '' : 'Unfixed: the price of this metal has not been agreed yet, so it is not part of Total Pure Fix' }}">
                    {{ number_format($row['pure'], $weight_accuracy) }} <b>g</b>
                  </td>
                  @endif
                  <td class="num">{{ number_format($row['gold'], $amount_accuracy) }}</td>
                  @if ($side['making'])
                    <td class="num">{{ number_format($row['making'], $amount_accuracy) }}</td>
                    @if ($stones)
                      <td class="num">{{ number_format($row['stones'] ?? 0, $amount_accuracy) }}</td>
                    @endif
                    <td class="num">{{ number_format($row['making_cost'], $amount_accuracy) }}</td>
                    <td class="num">{{ number_format($row['total'], $amount_accuracy) }}</td>
                  @endif
                </tr>
              @endforeach
            </tbody>
            <tbody>
              {{-- on the purchase side it would repeat the Purchase Summary line below it --}}
              @if ($side['making'])
              <tr class="pnl-total">
                <td colspan="2">{{ $showgrams ? 'Total Pure Fix' : 'Total' }}</td>
                @if ($showgrams)
                  <td class="num">{{ number_format($totals['pure'], $weight_accuracy) }} <b>g</b></td>
                @endif
                <td class="num">{{ number_format($totals['gold'], $amount_accuracy) }}</td>
                <td class="num">{{ number_format($totals['making'], $amount_accuracy) }}</td>
                @if ($stones)
                  <td class="num">{{ number_format($totals['stones'], $amount_accuracy) }}</td>
                @endif
                <td class="num">{{ number_format($totals['making_cost'], $amount_accuracy) }}</td>
                <td class="num">{{ number_format($totals['total'], $amount_accuracy) }}</td>
              </tr>
              @endif
              <tr class="pnl-summary">
                <td colspan="2">{{ $side['title'] }}</td>
                @if ($showgrams)
                  <td class="num">{{ number_format($totals['pure'], $weight_accuracy) }} <b>g</b></td>
                @endif
                <td class="num" colspan="{{ $side['making'] ? ($stones ? 5 : 4) : 1 }}">{{ number_format($totals['total'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
              </tr>
            </tbody>
          </table>
          <p class="pnl-note">
            @if ($side['making'])
              @if ($showgrams)
              {{ $side['subtitle'] }} &mdash; unfixed pure weight ({{ number_format($totals['pure_unfixed'], $weight_accuracy) }} g, in red)
              is shown but not counted: only its making is earned, the metal is still an open position with the party.
              @else
              {{ $side['subtitle'] }} &mdash; Unfix documents count only their making: their metal is still an open position with the party.
              @endif
              Making Cost is the making the company carried on what went out (a barcode's own making; for non-barcoded
              items the item's current average stock making rate on the weight sold, or its last rate once it is sold out). It is for comparison with Making
              and is not taken off Total.
            @else
              {{ $side['subtitle'] }} &mdash; priced metal only: Unfix purchases and sales returns are left out, and the
              making on the Fix lines is not counted.
            @endif
          </p>
          <br>
        @endforeach

        {{-- the two sides side by side: their priced gold, then the making on its own --}}
        @php($gs = $pnl['gold_summary'])
        <table class="table table-bordered pnl-table pnl-sum-table" width="100%">
          <thead>
            <tr class="pnl-sum-title"><th colspan="{{ $showgrams ? 3 : 2 }}">{{ $metalname }} Summary</th></tr>
            <tr class="pnl-sum-head">
              <th>&nbsp;</th>
              @if ($showgrams)
                <th class="num">Gram</th>
              @endif
              <th class="num">Amount</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="lbl">Sales</td>
              @if ($showgrams)
                <td class="num">{{ number_format($gs['sales']['pure'], $weight_accuracy) }} <b>g</b></td>
              @endif
              <td class="num">{{ number_format($gs['sales']['amount'], $amount_accuracy) }}</td>
            </tr>
            <tr>
              <td class="lbl">Purchase</td>
              @if ($showgrams)
                <td class="num">{{ number_format($gs['purchase']['pure'], $weight_accuracy) }} <b>g</b></td>
              @endif
              <td class="num">{{ number_format($gs['purchase']['amount'], $amount_accuracy) }}</td>
            </tr>
            <tr class="pnl-sum-net">
              <td>&nbsp;</td>
              @if ($showgrams)
                <td class="num">{{ number_format($gs['difference']['pure'], $weight_accuracy) }} <b>g</b></td>
              @endif
              <td class="num">{{ number_format($gs['difference']['amount'], $amount_accuracy) }}</td>
            </tr>
          </tbody>
        </table>
        <p class="pnl-note">
          @if ($showgrams)
            Gram and Amount are each side's fixed pure weight and metal value; the last line is purchase &minus; sales on the grams
            and sales &minus; purchase on the amount.
          @else
            Amount is each side's metal value; the last line is sales &minus; purchase. Each metal's grams, and whether its
            position is balanced, are on that metal's tab.
          @endif
        </p>

        @if (! $showgrams)
          {{-- grams of different metals are never added: the position is read per metal, on its tab --}}
        @elseif ($pnl['position']['balanced'])
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <b>Position balanced.</b> {{ number_format($pnl['position']['sell_pure'], $weight_accuracy) }} g of fixed metal went out and
            {{ number_format($pnl['position']['buy_pure'], $weight_accuracy) }} g came in, so the gold difference above is fully realised.
          </div>
        @else
          <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <b>Open position: {{ number_format($pnl['position']['difference'], $weight_accuracy) }} g.</b>
            {{ number_format($pnl['position']['sell_pure'], $weight_accuracy) }} g of fixed metal went out against
            {{ number_format($pnl['position']['buy_pure'], $weight_accuracy) }} g in. The fixed weights of the two sides only match once every
            open weight has been priced by a Metal Fixing, so part of the gold difference above is still an unrealised metal position,
            not a trading result.
          </div>
        @endif
        <br>

        @php($ms = $pnl['making_summary'])
        <table class="table table-bordered pnl-table pnl-sum-table" width="100%">
          <thead>
            <tr class="pnl-sum-title"><th colspan="3">Making Summary</th></tr>
            <tr class="pnl-sum-head">
              <th class="num">Sell</th>
              <th class="num">Cost</th>
              <th class="num">Profit &amp; Loss</th>
            </tr>
          </thead>
          <tbody>
            <tr class="pnl-sum-net">
              <td class="num">{{ number_format($ms['sell'], $amount_accuracy) }}</td>
              <td class="num">{{ number_format($ms['cost'], $amount_accuracy) }}</td>
              <td class="num">{{ number_format($ms['pnl'], $amount_accuracy) }}</td>
            </tr>
          </tbody>
        </table>
        <p class="pnl-note">
          Sell is the making charged on what went out (the Making total of the Sales Summary, Fix and Unfix); Cost is the
          making the company carried on it (its Making Cost total); Profit &amp; Loss is sell &minus; cost.
        </p>
        <br>

        {{-- outside the two sides: the two stock results of the period and what it spent --}}
        <table class="table table-bordered pnl-table pnl-sum-table" width="100%">
          <thead>
            <tr class="pnl-sum-title"><th colspan="{{ $showgrams ? 3 : 2 }}">Revaluation, Metal Exchange &amp; Expenses</th></tr>
            <tr class="pnl-sum-head">
              <th>&nbsp;</th>
              @if ($showgrams)
                <th class="num">Gram</th>
              @endif
              <th class="num">Amount</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="lbl">Revaluation Gain &amp; Loss</td>
              @if ($showgrams)
                <td class="num">{{ number_format($pnl['revaluation']['pure'], $weight_accuracy) }} <b>g</b></td>
              @endif
              <td class="num">{{ number_format($pnl['revaluation']['making'], $amount_accuracy) }}</td>
            </tr>
            <tr>
              <td class="lbl">Metal Exchange Gain &amp; Loss</td>
              @if ($showgrams)
                <td class="num">{{ number_format($pnl['metal_exchange']['pure'], $weight_accuracy) }} <b>g</b></td>
              @endif
              <td class="num">{{ number_format($pnl['metal_exchange']['making'], $amount_accuracy) }}</td>
            </tr>
            {{-- metal bought at another purity than the item's standard one (App\Support\PurityDifference) --}}
            @if ($pnl['purity_difference']['documents'] > 0)
            <tr>
              <td class="lbl">Purity Difference Gain &amp; Loss</td>
              @if ($showgrams)
                <td class="num">{{ number_format($pnl['purity_difference']['pure'], $weight_accuracy) }} <b>g</b></td>
              @endif
              <td class="num">{{ number_format($pnl['purity_difference']['amount'], $amount_accuracy) }}</td>
            </tr>
            @endif
            <tr>
              <td class="lbl">Total Expenses</td>
              @if ($showgrams)
                <td class="num">&nbsp;</td>
              @endif
              @if ($pnl['overheads_on_all'])
                <td class="num pnl-note">on All metals</td>
              @else
                <td class="num">{{ number_format($pnl['expenses'], $amount_accuracy) }}</td>
              @endif
            </tr>
          </tbody>
        </table>
        <p class="pnl-note">
          Revaluation is the posted metal revaluations of the period, their new pure weight and making less the old. Metal Exchange
          is the pure weight and making that came in less what went out on the exchanges of the period. On both, a positive figure
          is a gain and a negative one a loss. Total Expenses is the cheques and journals on Expense accounts in the period, VAT free;
          the opening balances of those accounts are not part of it.
          @if ($pnl['purity_difference']['documents'] > 0)
          Purity Difference is the metal bought at a purity above (loss) or below (gain) the item's standard purity, less what was
          returned: the purchases above are at the standard purity, as the stock is. An Unfix purchase counts in grams only, a Fix
          one also in money.
          @endif
        </p>
        <br>

        {{--
          The old "Result" block: one figure per line with its arithmetic spelled out (metal margin
          and making margin separately, gross profit, the two stock results, expenses and net
          profit). It is commented out rather than deleted — put it back by removing this comment
          if the line-by-line reading is wanted again.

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
              <td>Metal Exchange gain &amp; loss
                <span class="pnl-note">(exchanges of the period: {{ number_format($pnl['metal_exchange']['pure_in'], $weight_accuracy) }} g in
                &minus; {{ number_format($pnl['metal_exchange']['pure_out'], $weight_accuracy) }} g out =
                {{ number_format($pnl['metal_exchange']['pure'], $weight_accuracy) }} g, and the making with it)</span></td>
              <td class="num">{{ number_format($pnl['metal_exchange']['making'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
            <tr>
              <td>Revaluation gain &amp; loss
                <span class="pnl-note">({{ $pnl['revaluation']['documents'] }} posted metal revaluation{{ $pnl['revaluation']['documents'] == 1 ? '' : 's' }}:
                {{ number_format($pnl['revaluation']['pure'], $weight_accuracy) }} g of stock re-weighed)</span></td>
              <td class="num">{{ number_format($pnl['revaluation']['making'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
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
              <td>{{ $pnl['net_profit_label'] ?? 'Net Profit' }}</td>
              <td class="num">{{ number_format($pnl['net_profit'], $amount_accuracy) }} <b>{{ $currency }}</b></td>
            </tr>
          </tbody>
        </table>
        --}}

        <p class="pnl-note">
          Every amount is VAT free and converted to {{ $currency }} with the document's own exchange rate.
          On the sales side Fix documents contribute their gold value and their making; Unfix documents contribute only their
          making, because their metal is settled in weight with the party and gets its price later, on a Metal Fixing.
          Non-barcoded item profit has its own report: the FIFO block on
          <a href="{{ url('/profitandlosssheet') }}">Position &amp; Non-Barcoded Profit</a>.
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

    // the open metal tab stays open (MetalTabs falls back to the first tab when the branch does not trade it)
    var metal = @json($metalTabs->show() ? $metalTabs->current : '');
    window.location = window.location.pathname + query + "&branch=" + encodeURIComponent($('#branch').val())
      + (metal ? "&metal=" + encodeURIComponent(metal) : "");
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
