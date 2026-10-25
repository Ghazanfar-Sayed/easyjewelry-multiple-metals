{{-- Port-era feature, no legacy file — Gold Ledger > Gold Obligations (App\Services\GoldLedger\Reports\ObligationService) --}}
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
          <h3 class="card-title">Gold Obligations
            <small class="d-block text-muted" style="font-weight:400">Unfix metal owed in pure grams, apart from priced inventory: each movement matched FIFO against the fixings, metal vouchers and returns that settled it.</small>
          </h3>
          <h3 class="card-title" style="float:right">{{ $f['branchname'] }} &nbsp; {{ $f['metals'][$f['metal']] }} &nbsp; {{ $f['periodlabel'] }}</h3>
        </div>
        <div class="card-body">

        @include('pages.partials.gold-ledger-filters', ['fields' => ['asof', 'branch', 'metal']])

        <div class="row">
          <div class="col-md-4 mb-3">
            <div class="card card-outline card-success gl-block">
              <div class="card-header">Parties owe the company</div>
              <div class="card-body"><span class="gl-figure" id="glreceivable">{{ $fw($report['receivable']) }}</span> <b>g</b></div>
            </div>
          </div>
          <div class="col-md-4 mb-3">
            <div class="card card-outline card-danger gl-block">
              <div class="card-header">The company owes parties</div>
              <div class="card-body"><span class="gl-figure" id="glpayable">{{ $fw($report['payable']) }}</span> <b>g</b></div>
            </div>
          </div>
          <div class="col-md-4 mb-3">
            <p class="gl-note">+ a party owes the company metal (an Unfix sale not yet fixed or paid in metal); &minus; the company owes a party metal
              (an Unfix purchase not yet fixed or paid). This is a memo in grams, not inventory and not valued; the priced gold is on the
              <a href="{{ url('/goldinventoryvaluation?metal='.$f['metal']) }}">Gold Inventory Valuation</a>.</p>
          </div>
        </div>

        <table class="table table-bordered table-sm gl-table" id="gltable" width="100%">
          <thead class="gl-head">
            <tr>
              <th>Party</th>
              <th class="num">Balance (pure g)</th>
              <th>Direction</th>
              <th class="num">Movements</th>
              <th class="num">Open documents</th>
              <th>Open since</th>
              <th>Last movement</th>
              <th class="gl-noprint">Movements</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($report['rows'] as $row)
              <tr>
                <td><a href="{{ url('/partystatement?id='.$row['party']) }}" target="_blank">{{ $row['name'] }}</a></td>
                <td class="num {{ $row['balance']->isNegative() ? 'text-danger' : 'text-success' }}" data-sort="{{ \App\Support\GoldLedger\Dec::float($row['balance']) }}">{{ $fw($row['balance']) }}</td>
                <td>{{ $row['direction'] }}</td>
                <td class="num">{{ $row['movements'] }}</td>
                <td class="num">{{ $row['open_documents'] }}</td>
                <td data-sort="{{ $row['open_since'] }}">{{ $row['open_since'] ? date('d/M/Y', strtotime($row['open_since'])) : '' }}</td>
                <td data-sort="{{ $row['last_date'] }}">{{ $row['last_date'] ? date('d/M/Y', strtotime($row['last_date'])) : '' }}</td>
                <td class="gl-noprint">
                  <button type="button" class="btn btn-sm btn-info btnglmovements" data-party="{{ $row['party'] }}" data-name="{{ $row['name'] }}"><i class="fas fa-list"></i> Movements</button>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>

        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

  <div class="modal fade" id="glmovementsmodal" tabindex="-1" role="dialog" aria-labelledby="glmovementstitle" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="glmovementstitle">Obligation movements <small class="text-muted" id="glmovementsparty"></small></h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <p class="gl-note">Every movement up to {{ date('d/M/Y', strtotime($to)) }}, oldest first: + the party owes metal, &minus; the company owes it.
            "Settled" is what later movements of the other sign matched against it (FIFO); "Still open" is what is left.</p>
          <table class="table table-bordered table-sm gl-table" width="100%">
            <thead class="gl-head">
              <tr>
                <th>Date</th>
                <th>Kind</th>
                <th>Document</th>
                <th class="num">Pure g</th>
                <th class="num">Settled</th>
                <th class="num">Still open</th>
              </tr>
            </thead>
            <tbody id="glmovementsrows">
              <tr><td colspan="6" class="text-center text-muted">Loading…</td></tr>
            </tbody>
          </table>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $('#gltable').DataTable({
    "scrollX": true,
    dom: 'Bfrtip',
    paging: false,
    order: [[1, 'desc']],
    columnDefs: [{ orderable: false, targets: [7] }],
    buttons: [
      { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Gold Obligations' },
      { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Gold Obligations' },
      { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: { columns: ':not(.gl-noprint)' }, title: 'Gold Obligations' }
    ]
  });

  function esc(value) {
    return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
  }

  $(document).on('click', '.btnglmovements', function () {
    $('#glmovementsparty').text($(this).data('name'));
    $('#glmovementsrows').html('<tr><td colspan="6" class="text-center text-muted">Loading…</td></tr>');
    $('#glmovementsmodal').modal('show');

    $.get('{{ url('/ajax/ajaxgoldledgermovements') }}', { party: $(this).data('party'), metal: '{{ $f['metal'] }}', todate: '{{ $to }}' }, function (data) {
      if (!data.rows.length) {
        $('#glmovementsrows').html('<tr><td colspan="6" class="text-center text-muted">No movement.</td></tr>');
        return;
      }
      var html = '';
      $.each(data.rows, function (i, row) {
        var ref = row.url ? '<a href="' + esc(row.url) + '" target="_blank">' + esc(row.reference) + '</a>' : esc(row.reference);
        html += '<tr>'
          + '<td>' + esc(row.date) + '</td>'
          + '<td>' + esc(row.kind) + '</td>'
          + '<td>' + ref + '</td>'
          + '<td class="num ' + (row.negative ? 'text-danger' : 'text-success') + '">' + esc(row.qty) + '</td>'
          + '<td class="num">' + esc(row.settled) + '</td>'
          + '<td class="num"><b>' + esc(row.open) + '</b></td>'
          + '</tr>';
      });
      $('#glmovementsrows').html(html);
    }).fail(function () {
      $('#glmovementsrows').html('<tr><td colspan="6" class="text-center text-danger">The movements could not be loaded.</td></tr>');
    });
  });
});
</script>
@endpush
