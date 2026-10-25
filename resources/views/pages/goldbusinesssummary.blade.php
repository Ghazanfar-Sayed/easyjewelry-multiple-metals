{{-- Port-era feature, no legacy file — Gold Ledger > Gold Business Summary (App\Services\GoldLedger\Reports\GoldBusinessSummaryService) --}}
@extends('layouts.app')

@section('content')
  @include('pages.partials.gold-ledger-styles')

  @php
    $gold = $summary['gold'];
    $making = $summary['making'];
    $valuation = $summary['valuation'];
    $missing = $valuation['rate']->isZero();
    $snapshot = $valuation['snapshot'];
  @endphp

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
          <h3 class="card-title">Gold Business Summary
            <small class="d-block text-muted" style="font-weight:400">The results of the period side by side: gold trading, making, operating expenses and the unrealized gold, each on its own.</small>
          </h3>
          <h3 class="card-title" style="float:right">{{ $f['branchname'] }} &nbsp; {{ $f['metals'][$f['metal']] }} &nbsp; {{ $f['periodlabel'] }}</h3>
        </div>
        <div class="card-body">

        @include('pages.partials.gold-ledger-filters', ['fields' => ['period', 'branch', 'metal', 'rate']])

        <div class="gl-separate" id="glseparate">
          <i class="fas fa-info-circle"></i>
          Gold trading and making are separate results and are not added together.
          Expenses are shown for the period beside them, and the unrealized gold is information only &mdash; nothing on this page is a combined profit.
        </div>

        <div class="row">

          {{-- 1. Gold trading --}}
          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-warning gl-block">
              <div class="card-header">Gold Trading result <small class="text-muted">(realised)</small></div>
              <div class="card-body p-0">
                <div class="px-3 pt-2 gl-figure {{ $tone($gold['totals']['realized']) }}" id="glgold">{{ $fa($gold['totals']['realized']) }} <small>{{ $currency }}</small></div>
                <table class="table table-sm gl-kv mb-0">
                  @foreach ($gold['statement'] as $row)
                    @if ($row['count'] > 0)
                      <tr><td>{{ $row['label'] }} <small class="text-muted">({{ $row['count'] }})</small></td><td class="num">{{ $fa($row['realized']) }}</td></tr>
                    @endif
                  @endforeach
                  <tr><td>Pure g</td><td class="num">{{ $fw($gold['totals']['qty']) }} <b>g</b></td></tr>
                  <tr><td>Gold sales value</td><td class="num">{{ $fa($gold['totals']['revenue']) }}</td></tr>
                  <tr><td>FIFO cost</td><td class="num">{{ $fa($gold['totals']['cost']) }}</td></tr>
                  @if (! $gold['totals']['uncovered']->isZero())
                    <tr class="gl-memo"><td>Not covered by priced gold (excluded)</td><td class="num">{{ $fw($gold['totals']['uncovered']) }} <b>g</b></td></tr>
                  @endif
                </table>
                <p class="gl-note px-2 mb-1">Priced gold sold at the agreed rate against its FIFO cost. Making is not part of it.</p>
              </div>
              <div class="card-footer no-print"><a href="{{ url('/goldtradingpnl'.$query) }}">Gold Trading P&amp;L <i class="fas fa-arrow-right"></i></a></div>
            </div>
          </div>

          {{-- 2. Making --}}
          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-success gl-block">
              <div class="card-header">Making result <small class="text-muted">(realised)</small></div>
              <div class="card-body p-0">
                <div class="px-3 pt-2 gl-figure {{ $tone($making['totals']['realized']) }}" id="glmaking">{{ $fa($making['totals']['realized']) }} <small>{{ $currency }}</small></div>
                <table class="table table-sm gl-kv mb-0">
                  @foreach ($making['statement'] as $row)
                    @if ($row['count'] > 0)
                      <tr><td>{{ $row['label'] }} <small class="text-muted">({{ $row['count'] }})</small></td><td class="num">{{ $fa($row['realized']) }}</td></tr>
                    @endif
                  @endforeach
                  <tr><td>Gross g</td><td class="num">{{ $fw($making['totals']['gross']) }} <b>g</b></td></tr>
                  <tr><td>Making revenue</td><td class="num">{{ $fa($making['totals']['revenue']) }}</td></tr>
                  <tr><td>Making cost</td><td class="num">{{ $fa($making['totals']['cost']) }}</td></tr>
                </table>
                <p class="gl-note px-2 mb-1">Making charged against the acquired making of the piece or weight sold &mdash; not a manufacturing profit.</p>
              </div>
              <div class="card-footer no-print"><a href="{{ url('/goldmakingpnl'.$query) }}">Making P&amp;L <i class="fas fa-arrow-right"></i></a></div>
            </div>
          </div>

          {{-- 3. Operating expenses --}}
          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-danger gl-block">
              <div class="card-header">Operating expenses</div>
              <div class="card-body p-0">
                <div class="px-3 pt-2 gl-figure" id="glexpenses">{{ $fa($summary['expenses']) }} <small>{{ $currency }}</small></div>
                <p class="gl-note px-2 mb-1 mt-2">The Expense accounts of the period (cheques and journals, VAT free) &mdash; the same definition as the
                  <a href="{{ url('/tradingprofitandloss') }}">Profit &amp; Loss Statement</a>.</p>
              </div>
            </div>
          </div>

          {{-- 4. Unrealized gold --}}
          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-info gl-block">
              <div class="card-header">Unrealized {{ strtolower($f['metals'][$f['metal']]) }} <small class="text-muted">(today, not realised)</small></div>
              <div class="card-body p-0">
                <div class="px-3 pt-2 gl-figure {{ $missing ? '' : $tone($valuation['unrealized']) }}" id="glunrealized">{{ $missing ? '—' : $fa($valuation['unrealized']) }} <small>{{ $currency }}</small></div>
                <table class="table table-sm gl-kv mb-0">
                  <tr><td>Pure g on hand</td><td class="num">{{ $fw($valuation['qty']) }} <b>g</b></td></tr>
                  <tr><td>FIFO cost</td><td class="num">{{ $fa($valuation['cost']) }}</td></tr>
                  <tr><td>Pure rate</td><td class="num">{{ $missing ? '—' : $fa($valuation['rate']) }}</td></tr>
                  <tr><td>Market value</td><td class="num">{{ $missing ? '—' : $fa($valuation['market']) }}</td></tr>
                  <tr><td>Making inventory at cost</td><td class="num">{{ $fa($valuation['making']) }}</td></tr>
                  @if ($snapshot)
                    <tr><td>Snapshot of {{ date('d/M/Y', strtotime($snapshot->as_of)) }}</td><td class="num">{{ $fa($snapshot->unrealized) }}</td></tr>
                  @else
                    <tr><td colspan="2" class="text-muted">No snapshot saved up to {{ date('d/M/Y', strtotime($summary['filters']->to)) }}.</td></tr>
                  @endif
                </table>
                <p class="gl-note px-2 mb-1">The stock as it is now, at the pure rate against its FIFO cost: never booked and never added to the realised results.</p>
              </div>
              <div class="card-footer no-print"><a href="{{ url('/goldinventoryvaluation'.$valuationQuery) }}">Gold Inventory Valuation <i class="fas fa-arrow-right"></i></a></div>
            </div>
          </div>

        </div>

        <p class="gl-note">
          See also <a href="{{ url('/goldobligations?metal='.$f['metal']) }}">Gold Obligations</a> for the Unfix metal owed by and to parties.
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
