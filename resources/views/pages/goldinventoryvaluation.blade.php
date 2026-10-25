{{-- Port-era feature, no legacy file — Gold Ledger > Gold Inventory Valuation (App\Services\GoldLedger\Reports\InventoryValuationService) --}}
@extends('layouts.app')

@section('content')
  @include('pages.partials.gold-ledger-styles')

  @php
    $totals = $report['totals'];
    $missing = $report['rate_missing'];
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
          <h3 class="card-title">Gold Inventory Valuation
            <small class="d-block text-muted" style="font-weight:400">Unrealized: the priced {{ strtolower($report['metal']) }} still on hand at today's rate against what it cost. Nothing here is posted or added to a realised result.</small>
          </h3>
          <h3 class="card-title" style="float:right">{{ $report['metal'] }} &nbsp; {{ $f['periodlabel'] }}</h3>
        </div>
        <div class="card-body">

        @include('pages.partials.gold-ledger-filters', ['fields' => ['metal', 'item', 'karat', 'branch', 'physicalbranch', 'barcode', 'rate']])

        <div class="gl-unrealized">
          The market value is <b>unrealized</b>: the layers keep their original costs, so this gain or loss is never booked and never counted
          again when the {{ strtolower($report['metal']) }} is sold (that sale realises its own FIFO result on the
          <a href="{{ url('/goldtradingpnl') }}">Gold Trading P&amp;L</a>). The priced pool is one per metal, company-wide: the branch filter applies to the physical stock only.
        </div>

        <div class="row">

          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-warning gl-block">
              <div class="card-header">Priced {{ strtolower($report['metal']) }} (FIFO)</div>
              <div class="card-body p-0">
                <table class="table table-sm gl-kv mb-0">
                  <tr><td>Pure g on hand</td><td class="num" id="glqty">{{ $fw($totals['qty']) }} <b>g</b></td></tr>
                  <tr><td>FIFO cost</td><td class="num" id="glcost">{{ $fa($totals['cost']) }} <b>{{ $currency }}</b></td></tr>
                  <tr><td>Average cost / g</td><td class="num">{{ $fa($totals['average']) }}</td></tr>
                  <tr><td>Current pure rate @if ($report['rate_is_override'])<span class="badge badge-info">typed</span>@endif</td>
                      <td class="num">{{ $missing ? '—' : $fa($report['rate']) }}</td></tr>
                  <tr><td>Market value</td><td class="num" id="glmarket">{{ $missing ? '—' : $fa($totals['market']) }}</td></tr>
                  <tr><td><b>Unrealized gain / loss</b></td>
                      <td class="num {{ $missing ? '' : $tone($totals['unrealized']) }}" id="glunrealized"><b>{{ $missing ? '—' : $fa($totals['unrealized']) }}</b></td></tr>
                </table>
                @if ($missing)
                  <p class="gl-note px-2 mb-1">There is no current rate for {{ strtolower($report['metal']) }}: type the pure rate above to value it.</p>
                @endif
              </div>
            </div>
          </div>

          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-secondary gl-block">
              <div class="card-header">Physical stock</div>
              <div class="card-body p-0">
                <table class="table table-sm gl-kv mb-0">
                  <tr><td>Barcode pieces in stock</td><td class="num">{{ number_format($report['physical']['pieces']) }} <b>PC(s)</b></td></tr>
                  <tr><td>Gross weight</td><td class="num">{{ $fw($report['physical']['gross']) }} <b>g</b></td></tr>
                  <tr><td>Pure weight</td><td class="num">{{ $fw($report['physical']['pure']) }} <b>g</b></td></tr>
                </table>
                <p class="gl-note px-2 mb-1">Barcodes in stock plus weight stock{{ $f['barcode'] !== '' ? ' (barcode filter: pieces only)' : '' }}. Priced grams and physical grams differ by the Unfix obligations and the open positions &mdash; see Ledger Reconciliation.</p>
              </div>
            </div>
          </div>

          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-success gl-block">
              <div class="card-header">Making inventory at recorded cost</div>
              <div class="card-body p-0">
                <table class="table table-sm gl-kv mb-0">
                  <tr><td>Gross g with making</td><td class="num">{{ $fw($report['making']['gross']) }} <b>g</b></td></tr>
                  <tr><td>Making cost</td><td class="num" id="glmaking">{{ $fa($report['making']['cost']) }} <b>{{ $currency }}</b></td></tr>
                </table>
                <p class="gl-note px-2 mb-1">The making the company paid for the pieces / weight still in stock. A metal revaluation never changes it.</p>
              </div>
            </div>
          </div>

          <div class="col-lg-3 col-md-6 mb-3">
            <div class="card card-outline card-info gl-block">
              <div class="card-header">Obligations (memo)</div>
              <div class="card-body p-0">
                <table class="table table-sm gl-kv mb-0">
                  <tr><td>Parties owe the company</td><td class="num">{{ $fw($report['obligations']['receivable']) }} <b>g</b></td></tr>
                  <tr><td>The company owes parties</td><td class="num">{{ $fw($report['obligations']['payable']) }} <b>g</b></td></tr>
                </table>
                <p class="gl-note px-2 mb-1">Unfix metal owed in pure grams: not inventory and not valued. See <a href="{{ url('/goldobligations'.$query) }}">Gold Obligations</a>.</p>
              </div>
            </div>
          </div>

        </div>

        <h5>Open priced layers</h5>
        <table class="table table-bordered table-sm gl-table" id="gltable" width="100%">
          <thead class="gl-head">
            <tr>
              <th>Layer date</th>
              <th>From</th>
              <th>Item</th>
              <th>Karat</th>
              <th>Cost basis</th>
              <th class="num">Cost / pure g</th>
              <th class="num">Pure g left</th>
              <th class="num">FIFO cost</th>
              <th class="num">Market value</th>
              <th class="num">Unrealized</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($layers as $layer)
              <tr>
                <td data-sort="{{ $layer['date'] }}">{{ date('d/M/Y', strtotime($layer['date'])) }}</td>
                <td>@if ($layer['url'])<a href="{{ $layer['url'] }}" target="_blank">{{ $layer['reference'] }}</a>@else{{ $layer['reference'] }}@endif</td>
                <td>{{ $layer['item_code'] }}</td>
                <td>{{ $layer['karat'] }}</td>
                <td>{{ $layer['basis'] }} @if ($layer['deemed'])<span class="badge badge-warning" title="An opening without its own cost: costed at the gold rate on the books for its date">deemed</span>@endif</td>
                <td class="num">{{ $fa($layer['unit_cost']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($layer['qty']) }}">{{ $fw($layer['qty']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($layer['cost']) }}">{{ $fa($layer['cost']) }}</td>
                <td class="num">{{ $missing ? '—' : $fa($layer['market']) }}</td>
                <td class="num {{ $missing ? '' : $tone($layer['unrealized']) }}">{{ $missing ? '—' : $fa($layer['unrealized']) }}</td>
              </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr class="gl-total">
              <th>Total</th>
              <th>{{ count($layers) }} layers</th>
              <th></th><th></th><th></th>
              <th class="num">{{ $fa($totals['average']) }}</th>
              <th class="num">{{ $fw($totals['qty']) }}</th>
              <th class="num">{{ $fa($totals['cost']) }}</th>
              <th class="num">{{ $missing ? '—' : $fa($totals['market']) }}</th>
              <th class="num">{{ $missing ? '—' : $fa($totals['unrealized']) }}</th>
            </tr>
          </tfoot>
        </table>

        @if (count($report['making']['items']))
          <br>
          <h5>Making inventory by item</h5>
          <table class="table table-bordered table-sm gl-table" width="100%">
            <thead class="gl-head">
              <tr>
                <th>Item</th>
                <th>Karat</th>
                <th class="num">Layers</th>
                <th class="num">Gross g</th>
                <th class="num">Making cost</th>
                <th class="num">Cost / gross g</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($report['making']['items'] as $item)
                <tr>
                  <td>{{ $item['item_code'] }}</td>
                  <td>{{ $item['karat'] }}</td>
                  <td class="num">{{ $item['layers'] }}</td>
                  <td class="num">{{ $fw($item['gross']) }}</td>
                  <td class="num">{{ $fa($item['cost']) }}</td>
                  <td class="num">{{ $fa($item['per_gram']) }}</td>
                </tr>
              @endforeach
            </tbody>
            <tbody>
              <tr class="gl-total">
                <td colspan="3">Total</td>
                <td class="num">{{ $fw($report['making']['gross']) }}</td>
                <td class="num">{{ $fa($report['making']['cost']) }}</td>
                <td class="num"></td>
              </tr>
            </tbody>
          </table>
        @endif

        <br>

        <div class="row">
          <div class="col-lg-4 mb-3 no-print">
            <div class="card card-outline card-primary">
              <div class="card-header">Save snapshot</div>
              <form method="post" action="{{ url('/goldinventoryvaluation') }}">
                @csrf
                <input type="hidden" name="metal" value="{{ $f['metal'] }}">
                <input type="hidden" name="rate" value="{{ $report['rate_is_override'] ? $f['rate'] : '' }}">
                <div class="card-body">
                  <p class="gl-note">Stores today's figures of {{ strtolower($report['metal']) }} (company-wide, at
                    {{ $missing ? 'no rate' : $fa($report['rate']).' '.$currency.' / pure g' }}) for later comparison. It changes no cost layer and no realised result.</p>
                  <input type="text" class="form-control" name="note" maxlength="500" placeholder="Note (optional)" autocomplete="off">
                </div>
                <div class="card-footer">
                  <button type="submit" name="savesnapshot" value="1" class="btn btn-primary" style="float:right" @disabled($missing)
                          @if ($missing) title="Type the pure rate first: there is no current rate for {{ strtolower($report['metal']) }}" @endif>
                    <i class="fas fa-camera"></i> Save snapshot
                  </button>
                </div>
              </form>
            </div>
          </div>

          <div class="col-lg-8 mb-3">
            <h5>Latest snapshots ({{ $report['metal'] }})</h5>
            <table class="table table-bordered table-sm gl-table" width="100%">
              <thead class="gl-head">
                <tr>
                  <th>As of</th>
                  <th>Taken</th>
                  <th class="num">Rate / pure g</th>
                  <th class="num">Pure g</th>
                  <th class="num">FIFO cost</th>
                  <th class="num">Market value</th>
                  <th class="num">Unrealized</th>
                  <th class="num">Making</th>
                  <th>By</th>
                  <th>Note</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($snapshots as $s)
                  <tr>
                    <td>{{ date('d/M/Y', strtotime($s->as_of)) }}</td>
                    <td>{{ date('d/M/Y H:i', strtotime($s->taken_at)) }}</td>
                    <td class="num">{{ $fa($s->gold_rate) }}</td>
                    <td class="num">{{ $fw($s->priced_qty) }}</td>
                    <td class="num">{{ $fa($s->fifo_cost) }}</td>
                    <td class="num">{{ $fa($s->market_value) }}</td>
                    <td class="num {{ (float) $s->unrealized < 0 ? 'text-danger' : '' }}">{{ $fa($s->unrealized) }}</td>
                    <td class="num">{{ $fa($s->making_value) }}</td>
                    <td>{{ $users[$s->user_id] ?? '' }}</td>
                    <td>{{ $s->note }}</td>
                  </tr>
                @empty
                  <tr><td colspan="10" class="text-center text-muted">No snapshot saved yet.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>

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
  $('#gltable').DataTable({
    "scrollX": true,
    dom: 'Bfrtip',
    paging: false,
    order: [[0, 'asc']],
    buttons: [
      { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: 'Gold Inventory Valuation - open priced layers', footer: true },
      { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: 'Gold Inventory Valuation - open priced layers', footer: true },
      { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: 'Gold Inventory Valuation - open priced layers', footer: true }
    ]
  });
});
</script>
@endpush
