{{-- Port-era feature, no legacy file — Gold Ledger > Gold Trading P&L (App\Services\GoldLedger\Reports\GoldTradingPnlService) --}}
@extends('layouts.app')

@section('content')
  @include('pages.partials.gold-ledger-styles')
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
          <h3 class="card-title">Gold Trading P&amp;L
            <small class="d-block text-muted" style="font-weight:400">Priced gold only: pure grams sold at the agreed rate against their FIFO acquisition cost. Making is not part of it (see Making P&amp;L).</small>
          </h3>
          <h3 class="card-title" style="float:right">{{ $f['branchname'] }} &nbsp; {{ $f['metals'][$f['metal']] }} &nbsp; {{ $f['periodlabel'] }}</h3>
        </div>
        <div class="card-body">

        @include('pages.partials.gold-ledger-filters', ['fields' => ['period', 'branch', 'metal', 'kind', 'item', 'karat', 'barcode']])

        <br>

        <table class="table table-bordered gl-table" width="100%">
          <thead class="gl-head">
            <tr>
              <th>Transaction</th>
              <th class="num">Lines</th>
              <th class="num">Pure g</th>
              <th class="num">Gold sales value</th>
              <th class="num">FIFO cost</th>
              <th class="num">Realised P&amp;L</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($statement as $row)
              <tr>
                <td>{{ $row['label'] }}</td>
                <td class="num">{{ $row['count'] }}</td>
                <td class="num">{{ $fw($row['qty']) }} <b>g</b></td>
                <td class="num">{{ $fa($row['revenue']) }}</td>
                <td class="num">{{ $fa($row['cost']) }}</td>
                <td class="num {{ $tone($row['realized']) }}">{{ $fa($row['realized']) }}</td>
              </tr>
            @endforeach
          </tbody>
          <tbody>
            <tr class="gl-total">
              <td>Total</td>
              <td class="num">{{ $totals['count'] }}</td>
              <td class="num">{{ $fw($totals['qty']) }} <b>g</b></td>
              <td class="num">{{ $fa($totals['revenue']) }}</td>
              <td class="num">{{ $fa($totals['cost']) }}</td>
              <td class="num" id="glrealized">{{ $fa($totals['realized']) }} <b>{{ $currency }}</b></td>
            </tr>
            @if (! $totals['uncovered']->isZero())
              <tr class="gl-memo">
                <td colspan="2">Not covered by priced gold &mdash; excluded from the realised result</td>
                <td class="num">{{ $fw($totals['uncovered']) }} <b>g</b></td>
                <td class="num">{{ $fa($totals['uncovered_revenue']) }}</td>
                <td class="num" colspan="2">&nbsp;</td>
              </tr>
            @endif
          </tbody>
        </table>
        <p class="gl-note">
          Fix sales: gold value of the line (excl. making and VAT) &minus; FIFO cost. Sell fixings: agreed amount &minus; FIFO cost.
          Fix purchase returns: supplier credit &minus; FIFO cost (the returned bill's own layers first). Fix sales returns:
          &minus; refund + the cost the sale took out. Cost adjustments: a priced purchase re-priced after its gold was sold.
          @if (! $totals['uncovered']->isZero())
            The grams in the italic row were sold while no priced gold covered them (possible only in history, before go-live):
            their sales value is in "Gold sales value" but not in the realised result &mdash; see Ledger Reconciliation.
          @endif
          The gold still in stock is valued, unrealised, on the <a href="{{ url('/goldinventoryvaluation') }}">Gold Inventory Valuation</a>.
        </p>

        <br>

        <table class="table table-bordered table-sm gl-table" id="gltable" width="100%">
          <thead class="gl-head">
            <tr>
              <th>Date</th>
              <th>Reference</th>
              <th>Type</th>
              <th>Party</th>
              <th>Item</th>
              <th>Karat</th>
              <th>Barcode</th>
              <th class="num">Gross g</th>
              <th class="num">Purity</th>
              <th class="num">Pure g</th>
              <th class="num">Rate / pure g</th>
              <th class="num">Gold value</th>
              <th class="num">FIFO cost</th>
              <th class="num">Realised P&amp;L</th>
              <th class="gl-noprint">Layers</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($lines as $line)
              <tr>
                <td data-sort="{{ $line['date'] }}">{{ date('d/M/Y', strtotime($line['date'])) }}</td>
                <td>
                  @if ($line['url'])<a href="{{ $line['url'] }}" target="_blank">{{ $line['reference'] }}</a>@else{{ $line['reference'] }}@endif
                  @foreach ($line['flags'] as $flag)
                    <span class="badge {{ $flag === 'uncovered' ? 'badge-danger' : 'badge-warning' }}" title="{{ \App\Http\Controllers\Pages\GoldLedgerReportController::FLAG_HINTS[$flag] ?? '' }}">{{ \App\Http\Controllers\Pages\GoldLedgerReportController::FLAG_LABELS[$flag] ?? $flag }}</span>
                  @endforeach
                </td>
                <td>{{ $line['kind_label'] }}</td>
                <td>{{ $line['party'] }}</td>
                <td>{{ $line['item_code'] }}</td>
                <td>{{ $line['karat'] }}</td>
                <td>{{ $line['barcode'] }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['gross']) }}">{{ $fw($line['gross']) }}</td>
                <td class="num">{{ $fp($line['purity']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['qty']) }}">{{ $fw($line['qty']) }}</td>
                <td class="num">{{ $fa($line['rate']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['revenue']) }}">{{ $fa($line['revenue']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['cost']) }}">{{ $fa($line['cost']) }}</td>
                <td class="num {{ $tone($line['realized']) }}" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['realized']) }}">{{ $fa($line['realized']) }}</td>
                <td class="gl-noprint">
                  <button type="button" class="btn btn-sm btn-info btngllayers" data-event="{{ $line['id'] }}" title="The FIFO layers this line consumed"><i class="fas fa-layer-group"></i> FIFO layers</button>
                </td>
              </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr class="gl-total">
              <th>Total</th>
              <th>{{ count($lines) }} lines</th>
              <th></th><th></th><th></th><th></th><th></th>
              <th class="num">{{ $fw($totals['gross']) }}</th>
              <th></th>
              <th class="num">{{ $fw($totals['qty']) }}</th>
              <th></th>
              <th class="num">{{ $fa($totals['revenue']) }}</th>
              <th class="num">{{ $fa($totals['cost']) }}</th>
              <th class="num">{{ $fa($totals['realized']) }}</th>
              <th class="gl-noprint"></th>
            </tr>
          </tfoot>
        </table>

        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

  @include('pages.partials.gold-ledger-layers-modal', ['labels' => [
    'title' => 'FIFO layers',
    'unit' => 'Cost / pure g',
    'qty' => 'Pure g',
    'note' => 'The priced gold this line took out, oldest layer first, each at the rate it was bought (or opened) at. Their cost is the FIFO cost of the line.',
  ]])
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $('#gltable').DataTable({
    "scrollX": true,
    dom: 'Bfrtip',
    paging: false,
    order: [[0, 'desc']],
    columnDefs: [{ orderable: false, targets: [14] }],
    buttons: [
      { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Gold Trading P&L', footer: true },
      { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Gold Trading P&L', footer: true },
      { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Gold Trading P&L', footer: true }
    ]
  });
});
</script>
@endpush
