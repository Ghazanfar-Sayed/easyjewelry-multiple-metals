{{-- Port of viewjournals.php — PORT-ERA ADDITION: one row per multi-line journal entry, with filters and totals, in the look of the old viewjournals / viewbills; keep on re-port --}}
@extends('layouts.app')

@php
    $fmt = fn ($n) => number_format((float) $n, $amount_accuracy);
    $dt = fn ($v) => $v ? date('d/m/Y h:i A', strtotime((string) $v) ?: 0) : '';
    $range = fn (string $from) => url('/viewjournals?'.http_build_query(array_merge(array_filter($filters), ['fromdate' => $from, 'todate' => date('d/m/Y')])));
    $filterCol = $allBranches ? 'col-md-3' : 'col-md-4';
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">

          <h3 class="card-title">View Journals</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterjournal') }}">Enter Journal</a>
        </div>
        <div class="card-body">

        <form method="get" action="{{ url('/viewjournals') }}" id="gj-filter-form">
        <div class="daterangefilter">

          <div class="row">

            <div class="col-md-4 mb-2">
              <div class="input-group">
                <div class="input-group-prepend">
                  <span class="input-group-text"><b>From</b></span>
                </div>
                <input type="text" class="form-control gj-date" id="fromdate" name="fromdate" value="{{ $filters['fromdate'] }}" autocomplete="off" placeholder="dd/mm/yyyy">
                <div class="input-group-append">
                  <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>
              </div>
            </div>

            <div class="col-md-4 mb-2">
              <div class="input-group">
                <div class="input-group-prepend">
                  <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>
                <input type="text" class="form-control gj-date" id="todate" name="todate" value="{{ $filters['todate'] }}" autocomplete="off" placeholder="dd/mm/yyyy">
                <div class="input-group-append">
                  <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                </div>
              </div>
            </div>

            <div class="col-md-4 mb-2">
              <button type="submit" class="btn btn-warning btn-flat">Filter</button>
              <a class="btn btn-default btn-flat" href="{{ $range(date('d/m/Y')) }}">Today</a>
              <a class="btn btn-default btn-flat" href="{{ $range(date('01/m/Y')) }}">This Month</a>
              <a class="btn btn-danger btn-flat" href="{{ url('/viewjournals?fromdate=&todate=') }}" title="Clear the filters and show all dates">Clear</a>
            </div>

          </div>

          <div class="row">

            <div class="{{ $filterCol }} mb-2">
              <div class="input-group">
                <input type="search" class="form-control" id="gj-q" name="q" value="{{ $filters['q'] }}" placeholder="Memo, Journal #, account or party" aria-label="Search journals">
                <div class="input-group-append">
                  <span class="input-group-text"><i class="fas fa-search" style="color:black"></i></span>
                </div>
              </div>
            </div>

            @if ($allBranches)
            <div class="col-md-3 mb-2">
              <select class="form-control" id="gj-branch" name="branch" aria-label="Branch">
                <option value="">All branches</option>
                @foreach ($branches as $b)
                  <option value="{{ $b->id }}" @selected($filters['branch'] === (int) $b->id)>{{ $b->name }}</option>
                @endforeach
              </select>
            </div>
            @endif

            <div class="{{ $filterCol }} mb-2">
              <select class="form-control" id="gj-account" name="account" aria-label="Account / Party">
                <option value="">All accounts and parties</option>
                @foreach ($accountOptions as $value => $text)
                  <option value="{{ $value }}" @selected($filters['account'] === (string) $value)>{{ $text }}</option>
                @endforeach
              </select>
            </div>

            <div class="{{ $filterCol }} mb-2">
              <select class="form-control" id="gj-currency" name="currency" aria-label="Currency">
                <option value="">All currencies</option>
                @foreach ($currencies as $c)
                  <option value="{{ $c->id }}" @selected($filters['currency'] === (int) $c->id)>{{ $c->currency_abbreviation }}</option>
                @endforeach
              </select>
            </div>

          </div>

        </div>
        </form>

        @if ($filters['account'] !== '')
          <p class="text-muted small">Showing complete journal entries that contain the selected account or party, with their balancing lines.</p>
        @endif

        <br>

        <div class="row">
          @foreach ([['entries', 'Entries', number_format($totals['count']), 'bg-secondary'], ['total-debits', 'Total Debits ('.$baseCurrency.')', $fmt($totals['debit']), 'bg-info'], ['total-credits', 'Total Credits ('.$baseCurrency.')', $fmt($totals['credit']), 'bg-success'], ['difference', 'Difference ('.$baseCurrency.')', $fmt($totals['difference']), 'bg-warning']] as [$statKey, $statLabel, $statValue, $statColor])
          <div class="col-md-3 col-sm-6">
            <div class="small-box {{ $statColor }}"><div class="inner"><h4 data-stat="{{ $statKey }}">{{ $statValue }}</h4><p>{{ $statLabel }}</p></div></div>
          </div>
          @endforeach
        </div>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Journal ID</th>
                    <th>Account Postings</th>
                    <th>Memo</th>
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Editor</th>
                    <th>Branch</th>

                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($entries as $entry)
                <tr>
                    <td data-sort="{{ date('Ymd', strtotime($entry['date']) ?: 0) }}{{ str_pad((string) $entry['key'], 7, '0', STR_PAD_LEFT) }}" data-export="{{ date('d/M/Y', strtotime($entry['date']) ?: 0) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($entry['date']) ?: 0) }}</b></font></td>
                    <td><b>{{ $entry['key'] }}</b></td>
                    <td data-export="{{ collect($entry['lines'])->map(fn ($l) => $l['label'].' '.($l['debit'] > 0 ? 'Dr '.$fmt($l['debit']) : 'Cr '.$fmt($l['credit'])))->implode('; ') }}">
                        <a class="text-nowrap" data-toggle="collapse" href="#gj-postings-{{ $entry['key'] }}" role="button" aria-expanded="false" aria-controls="gj-postings-{{ $entry['key'] }}"><i class="fas fa-list"></i> {{ count($entry['lines']) }} account postings</a>
                        <div class="collapse" id="gj-postings-{{ $entry['key'] }}">
                            <table class="table table-sm table-bordered mt-1 mb-0">
                                <thead><tr><th>Account / Party</th><th>Debit</th><th>Credit</th></tr></thead>
                                <tbody>
                                @foreach ($entry['lines'] as $l)
                                    <tr>
                                        <td>{{ $l['label'] }}</td>
                                        <td class="text-right">{{ $l['debit'] > 0 ? $fmt($l['debit']) : '' }}</td>
                                        <td class="text-right">{{ $l['credit'] > 0 ? $fmt($l['credit']) : '' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </td>
                    <td>{{ $entry['memo'] }}</td>
                    <td data-export="{{ $fmt($entry['debit']) }} {{ $entry['currency_abb'] }}">{{ $fmt($entry['debit']) }} <b>{{ $entry['currency_abb'] }}</b>@if ($entry['rate'] != 1)<br>{{ $fmt($entry['base_debit']) }} <b>{{ $baseCurrency }}</b>@endif</td>
                    <td data-export="{{ $entry['creator_name'] }} {{ $dt($entry['created_at']) }}"><b>{{ $entry['creator_name'] }}</b></br>{{ $dt($entry['created_at']) }}</td>
                    <td data-export="{{ $entry['editor_name'] !== '' ? $entry['editor_name'].' '.$dt($entry['edited_at']) : '' }}">@if ($entry['editor_name'] !== '')<b>{{ $entry['editor_name'] }}</b></br>{{ $dt($entry['edited_at']) }}@endif</td>
                    <td><b>{{ $entry['branch_name'] }}</b></td>


                    <td>
                            @if ($entry['can_print'])
                            <a type="button" href="{{ url('/journalprint?id='.$entry['key']) }}" target="_blank" class="btn btn-success btnprintviewjournal" style="width:100%" title="Print voucher"><i style="color:#ffffff" class="fas fa-print"></i></a>
                            @endif
                            </td>
                    <td>
                            <a type="button" href="{{ url('/viewjournal?id='.$entry['key']) }}" class="btn btn-primary btnviewviewjournal" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            @if ($role == 1)
                            <a type="button" href="{{ url('/journalaudit?journal='.$entry['key']) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>
                    @if ($entry['purchase_fixing_id'])
                    {{-- the premium of a Fixing & Premium voucher: changed only with the voucher --}}
                    <td>
                            <a href="{{ \App\Support\PurchaseFixingPremium::voucherUrl($entry['purchase_fixing_id']) }}" class="badge badge-secondary" style="white-space:normal" title="{{ \App\Support\PurchaseFixingPremium::lockMessage($entry['purchase_fixing_id']) }}"><i class="fas fa-lock"></i> {{ \App\Support\PurchaseFixingPremium::lockBadge($entry['purchase_fixing_id']) }}</a>
                            </td>
                    <td></td>
                    @elseif ($entry['ct_year'])
                    {{-- the Corporate Tax provision: changed only from the Corporate Tax page --}}
                    <td>
                            <a href="{{ \App\Services\CorporateTaxService::lockUrl($entry['ct_year']) }}" class="badge badge-secondary" style="white-space:normal" title="{{ \App\Services\CorporateTaxService::lockMessage($entry['ct_year']) }}"><i class="fas fa-lock"></i> {{ \App\Services\CorporateTaxService::lockBadge($entry['ct_year']) }}</a>
                            </td>
                    <td></td>
                    @else
                    <td>
                            <a type="button" href="{{ url('/editjournal?id='.$entry['key']) }}" class="btn btn-warning btneditviewjournal" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                    <td>
                            <button type="button" id="{{ $entry['key'] }}" data-summary="Journal #{{ $entry['key'] }} · {{ date('d/m/Y', strtotime($entry['date']) ?: 0) }} · {{ $fmt($entry['debit']) }} {{ $entry['currency_abb'] }} · {{ count($entry['lines']) }} lines" class="btn btn-danger btndeleteviewjournal" style="width:100%"><i style="color:#ffffff" class="far fa-window-close"></i></button>
                            </td>
                    @endif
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
@endsection

@push('scripts')
<script>
$(document).ready (function (){
    $('.gj-date').datepicker({ todayBtn: 'linked', autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });
    $('#gj-branch, #gj-account, #gj-currency').on('change', function () { $('#gj-filter-form').submit(); });

    // the export takes the plain text of each cell (data-export), not the collapsible postings
    var exportOptions = { columns: [0,1,2,3,4,5,6,7], format: { body: function (data, row, column, node) {
        var v = $(node).attr('data-export');
        return v !== undefined ? v : $(node).text().replace(/\s+/g, ' ').trim();
    } } };

    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Brtip',
        "order": [0,'desc'],
        "pageLength": 50,
        "columnDefs": [{ "orderable": false, "targets": [2, 8, 9, 10, 11] }],
        "language": { "emptyTable": "No matching posted journals. Try another date range or Clear the filters." },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: exportOptions, title: 'Journals'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: exportOptions,title: 'Journals'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: exportOptions, title: 'Journals' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: exportOptions, title: 'Journals'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: exportOptions, title: 'Journals'  }
]
    });
    // an opened postings list changes the row height: keep the scrollX header in line
    $('#table').on('shown.bs.collapse hidden.bs.collapse', function () { table.columns.adjust(); });


    $('#table').on('click','.btndeleteviewjournal', function() {

                    var ptype = 37;
                    var pid = $(this).attr("id");

                                swal({
                            title: "Delete this journal entry?",
                            text: $(this).data('summary') + "\n\nEvery line of the entry is removed from the ledgers and reports. The deletion is recorded in the audit log.",
                            icon: "warning",
                            buttons: ['Cancel', 'Delete journal'],
                            dangerMode: true,
                          })
                          .then((willDelete) => {
                            if (willDelete) {

                                      $.ajax({

                                url:'{{ url('/ajax/ajaxdelete') }}',
                                type:'post',
                                data:{id:pid,type:ptype},
                                success:function(data){

                                    location.reload();
                                }
                                // a refusal (CT lock, edit lock, closed period) answers 409 / 423:
                                // partials/edit-guard and partials/closing-date show it

                                });
                    }
                    });

});


});
</script>
@endpush
