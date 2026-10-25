{{-- Port-era feature, no legacy file — Gold Ledger > Making P&L (App\Services\GoldLedger\Reports\MakingPnlService) --}}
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
          <h3 class="card-title">Making P&amp;L
            <small class="d-block text-muted" style="font-weight:400">Making charges earned against the acquired making of the purchased jewellery they were earned on &mdash; what the company paid for that making,
              not a manufacturing profit. A metal revaluation never changes this recorded cost. Gold is not part of it (see Gold Trading P&amp;L).</small>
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
              <th class="num">Gross g</th>
              <th class="num">Making revenue</th>
              <th class="num">Making cost</th>
              <th class="num">Carried to new pieces</th>
              <th class="num">Making P&amp;L</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($statement as $row)
              <tr>
                <td>{{ $row['label'] }}</td>
                <td class="num">{{ $row['count'] }}</td>
                <td class="num">{{ $fw($row['gross']) }} <b>g</b></td>
                <td class="num">{{ $fa($row['revenue']) }}</td>
                <td class="num">{{ $fa($row['cost']) }}</td>
                <td class="num">{{ $row['carried']->isZero() ? '' : $fa($row['carried']) }}</td>
                <td class="num {{ $tone($row['realized']) }}">{{ $fa($row['realized']) }}</td>
              </tr>
            @endforeach
          </tbody>
          <tbody>
            <tr class="gl-total">
              <td>Total</td>
              <td class="num">{{ $totals['count'] }}</td>
              <td class="num">{{ $fw($totals['gross']) }} <b>g</b></td>
              <td class="num">{{ $fa($totals['revenue']) }}</td>
              <td class="num">{{ $fa($totals['cost']) }}</td>
              <td class="num">{{ $fa($totals['carried']) }}</td>
              <td class="num" id="glrealized">{{ $fa($totals['realized']) }} <b>{{ $currency }}</b></td>
            </tr>
          </tbody>
        </table>
        <p class="gl-note">
          Making on sales: making charged on the line (after any discount, VAT-free) &minus; the acquired making of the piece sold
          (a barcode piece: its own layer; weight stock: FIFO by gross gram). Making on sales returns: &minus; making refunded + the making cost restored.
          Making on exchanges: the making of the pieces an exchange took out; what was carried to the pieces it brought in is not a loss.
          Purchase returns, metal paid out and variances are on their own lines.
          The legacy <a href="{{ url('/makingpnlbybarcode') }}">Making PnL By Barcode</a> is a different report: it costs every sold barcode at its live making rate.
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
              <th>Barcode</th>
              <th class="num">Gross g</th>
              <th class="num">Making rate / gross g</th>
              <th class="num">Revenue</th>
              <th class="num">Cost</th>
              <th class="num">Carried</th>
              <th class="num">Making P&amp;L</th>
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
                <td>{{ $line['barcode'] }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['gross']) }}">{{ $fw($line['gross']) }}</td>
                <td class="num">{{ $fa($line['per_gross']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['revenue']) }}">{{ $fa($line['revenue']) }}</td>
                <td class="num" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['cost']) }}">{{ $fa($line['cost']) }}</td>
                <td class="num">{{ $line['carried']->isZero() ? '' : $fa($line['carried']) }}</td>
                <td class="num {{ $tone($line['realized']) }}" data-sort="{{ \App\Support\GoldLedger\Dec::float($line['realized']) }}">{{ $fa($line['realized']) }}</td>
                <td class="gl-noprint">
                  <button type="button" class="btn btn-sm btn-info btngllayers" data-event="{{ $line['id'] }}" title="The making cost layers this line consumed"><i class="fas fa-layer-group"></i> Cost layers</button>
                </td>
              </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr class="gl-total">
              <th>Total</th>
              <th>{{ count($lines) }} lines</th>
              <th></th><th></th><th></th><th></th>
              <th class="num">{{ $fw($totals['gross']) }}</th>
              <th></th>
              <th class="num">{{ $fa($totals['revenue']) }}</th>
              <th class="num">{{ $fa($totals['cost']) }}</th>
              <th class="num">{{ $fa($totals['carried']) }}</th>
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
    'title' => 'Cost layers',
    'unit' => 'Making cost / gross g',
    'qty' => 'Gross g',
    'note' => 'The making this line was costed at: a barcode piece takes its own layer, weight stock the oldest layers of the item by gross gram. '
      .'The rate is the making the company paid, not the live making rate of the stock.',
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
    columnDefs: [{ orderable: false, targets: [12] }],
    buttons: [
      { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Making P&L', footer: true },
      { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Making P&L', footer: true },
      { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Making P&L', footer: true }
    ]
  });
});
</script>
@endpush
