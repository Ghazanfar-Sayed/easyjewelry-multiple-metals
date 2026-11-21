{{-- Port of viewjournals.php — PORT-ERA ADDITION: QuickBooks-style register, one row per journal entry; keep on re-port --}}
@extends('layouts.app')

@push('head')
@include('partials.general-journal-styles')
@endpush

@php
    $fmt = fn ($n) => number_format((float) $n, $amount_accuracy);
    $dt = fn ($v) => $v ? date('d/m/Y h:i A', strtotime((string) $v) ?: 0) : '';
@endphp

@section('content')
  <div class="content-wrapper gj-page">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
      <div class="gj-card">
        <div class="gj-card-head">
          <div class="gj-head-left">
            <span class="gj-icon"><i class="fas fa-book"></i></span>
            <div>
              <h3 class="gj-title">Posted journal entries</h3>
              <p class="gj-sub">General journal · totals in {{ $baseCurrency }} (base currency)</p>
            </div>
          </div>
          <a type="button" class="btn btn-success" href="{{ url('/enterjournal') }}"><i class="fas fa-plus mr-1"></i> New journal entry</a>
        </div>

        <div class="gj-card-body">
          <div class="gj-stats">
            @foreach ([['Entries', number_format($totals['count'])], ['Total debits', $fmt($totals['debit'])], ['Total credits', $fmt($totals['credit'])], ['Difference', $fmt($totals['difference'])]] as [$statLabel, $statValue])
              <div class="gj-stat">
                <p class="gj-kicker">{{ $statLabel }}{{ $statLabel === 'Entries' ? '' : ' ('.$baseCurrency.')' }}</p>
                <div class="gj-stat-value" data-stat="{{ \Illuminate\Support\Str::slug($statLabel) }}">{{ $statValue }}</div>
              </div>
            @endforeach
          </div>

          <form method="get" action="{{ url('/viewjournals') }}" class="gj-filters" id="gj-filter-form">
            <div class="gj-span-2">
              <label class="gj-label" for="gj-q">Search journals</label>
              <div class="input-group">
                <div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-search"></i></span></div>
                <input type="search" class="form-control" id="gj-q" name="q" value="{{ $filters['q'] }}" placeholder="Memo, Journal #, account or party">
              </div>
            </div>
            <div class="gj-span-phone-half">
              <label class="gj-label" for="fromdate">From date</label>
              <input type="text" class="form-control gj-date" id="fromdate" name="fromdate" value="{{ $filters['fromdate'] }}" placeholder="dd/mm/yyyy" autocomplete="off">
            </div>
            <div class="gj-span-phone-half">
              <label class="gj-label" for="todate">To date</label>
              <input type="text" class="form-control gj-date" id="todate" name="todate" value="{{ $filters['todate'] }}" placeholder="dd/mm/yyyy" autocomplete="off">
            </div>
            @if ($allBranches)
              <div class="gj-span-phone">
                <label class="gj-label" for="gj-branch">Branch</label>
                <select class="form-control" id="gj-branch" name="branch">
                  <option value="">All branches</option>
                  @foreach ($branches as $b)
                    <option value="{{ $b->id }}" @selected($filters['branch'] === (int) $b->id)>{{ $b->name }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="gj-span-phone">
              <label class="gj-label" for="gj-account">Account / party</label>
              <select class="form-control" id="gj-account" name="account">
                <option value="">All accounts and parties</option>
                @foreach ($accountOptions as $value => $text)
                  <option value="{{ $value }}" @selected($filters['account'] === (string) $value)>{{ $text }}</option>
                @endforeach
              </select>
            </div>
            <div class="gj-span-phone">
              <label class="gj-label" for="gj-currency">Currency</label>
              <select class="form-control" id="gj-currency" name="currency">
                <option value="">All currencies</option>
                @foreach ($currencies as $c)
                  <option value="{{ $c->id }}" @selected($filters['currency'] === (int) $c->id)>{{ $c->currency_abbreviation }}</option>
                @endforeach
              </select>
            </div>
            <div class="gj-span-phone">
              <div class="gj-filter-buttons">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter mr-1"></i> Apply</button>
                <a class="btn btn-outline-secondary btn-sm" href="{{ url('/viewjournals?'.http_build_query(array_merge(array_filter($filters), ['fromdate' => date('d/m/Y'), 'todate' => date('d/m/Y')]))) }}">Today</a>
                <a class="btn btn-outline-secondary btn-sm" href="{{ url('/viewjournals?'.http_build_query(array_merge(array_filter($filters), ['fromdate' => date('01/m/Y'), 'todate' => date('d/m/Y')]))) }}">This month</a>
                <a class="btn btn-link btn-sm" href="{{ url('/viewjournals?fromdate=&todate=') }}" title="Clear the filters and show all dates">Reset</a>
              </div>
            </div>
          </form>

          @if ($filters['account'] !== '')
            <p class="gj-help mt-0 mb-2">Showing complete journal entries that contain the selected account or party, with their balancing lines.</p>
          @endif

          @if ($entries === [])
            <div class="gj-empty">
              <p class="font-weight-bold">No matching posted journals</p>
              <p class="gj-muted small mt-1">Try another date range or clear your filters.</p>
              <a class="btn btn-outline-secondary btn-sm mt-3" href="{{ url('/viewjournals?fromdate=&todate=') }}">Show all dates</a>
            </div>
          @else
          <table class="table gj-register" id="table" width="100%">
            <thead>
              <tr>
                <th style="width:13%">Date / Journal #</th>
                <th>Memo / account postings</th>
                <th style="width:9%">Branch</th>
                <th class="text-right" style="width:11%">Debit</th>
                <th class="text-right" style="width:11%">Credit</th>
                <th style="width:13%">Creator / Editor</th>
                <th style="width:12%">Actions</th>
              </tr>
            </thead>
            <tbody>
            @foreach ($entries as $entry)
              <tr>
                <td data-label="Date / Journal #" data-sort="{{ date('Ymd', strtotime($entry['date']) ?: 0) }}{{ str_pad((string) $entry['key'], 7, '0', STR_PAD_LEFT) }}" data-export="{{ date('d/M/Y', strtotime($entry['date']) ?: 0) }} #{{ $entry['key'] }}">
                  <div class="gj-muted small">{{ date('d/M/Y', strtotime($entry['date']) ?: 0) }}</div>
                  <a class="gj-ref" href="{{ url('/viewjournal?id='.$entry['key']) }}">#{{ $entry['key'] }}</a>
                  <div class="gj-muted small">{{ $entry['currency_abb'] }}@if ($entry['rate'] != 1) · rate {{ rtrim(rtrim(number_format($entry['rate'], (int) $exchange_rate_accuracy), '0'), '.') }}@endif</div>
                </td>
                <td data-label="Memo" data-export="{{ $entry['memo'] }}{{ $entry['memo'] !== '' ? ' — ' : '' }}{{ collect($entry['lines'])->map(fn ($l) => $l['label'].' '.($l['debit'] > 0 ? 'Dr '.$fmt($l['debit']) : 'Cr '.$fmt($l['credit'])))->implode('; ') }}">
                  <div>{{ $entry['memo'] !== '' ? $entry['memo'] : '—' }}</div>
                  <details class="gj-postings">
                    <summary>{{ count($entry['lines']) }} account postings</summary>
                    @foreach ($entry['lines'] as $l)
                      <div class="gj-posting">
                        <div>{{ $l['label'] }}</div>
                        <div class="gj-num"><span class="gj-k">Debit</span>{{ $l['debit'] > 0 ? $fmt($l['debit']) : '—' }}</div>
                        <div class="gj-num"><span class="gj-k">Credit</span>{{ $l['credit'] > 0 ? $fmt($l['credit']) : '—' }}</div>
                      </div>
                    @endforeach
                  </details>
                </td>
                <td data-label="Branch"><b>{{ $entry['branch_name'] }}</b></td>
                <td data-label="Debit" class="gj-num gj-amt-cell" data-export="{{ $fmt($entry['debit']) }} {{ $entry['currency_abb'] }}"><b>{{ $fmt($entry['debit']) }}</b> <span class="gj-muted small">{{ $entry['currency_abb'] }}</span></td>
                <td data-label="Credit" class="gj-num gj-amt-cell" data-export="{{ $fmt($entry['credit']) }} {{ $entry['currency_abb'] }}"><b>{{ $fmt($entry['credit']) }}</b> <span class="gj-muted small">{{ $entry['currency_abb'] }}</span></td>
                <td data-label="Creator / Editor" data-export="{{ $entry['creator_name'] }} {{ $dt($entry['created_at']) }}{{ $entry['editor_name'] !== '' ? ' / '.$entry['editor_name'].' '.$dt($entry['edited_at']) : '' }}">
                  <div class="small"><b>{{ $entry['creator_name'] }}</b><br><span class="gj-muted">{{ $dt($entry['created_at']) }}</span></div>
                  @if ($entry['editor_name'] !== '')
                    <div class="small mt-1">Edited: <b>{{ $entry['editor_name'] }}</b><br><span class="gj-muted">{{ $dt($entry['edited_at']) }}</span></div>
                  @endif
                </td>
                <td data-label="Actions">
                  <div class="gj-actions">
                    <a href="{{ url('/viewjournal?id='.$entry['key']) }}" class="btn btn-outline-primary btn-sm btnviewviewjournal" title="View journal"><i class="fas fa-eye"></i></a>
                    @if ($role == 1)
                      <a href="{{ url('/journalaudit?journal='.$entry['key']) }}" class="btn btn-outline-info btn-sm" title="Audit Log"><i class="fas fa-history"></i></a>
                    @endif
                    @if ($entry['ct_year'])
                      {{-- the Corporate Tax provision: changed only from the Corporate Tax page --}}
                      <a href="{{ \App\Services\CorporateTaxService::lockUrl($entry['ct_year']) }}" class="badge badge-secondary align-self-center" style="white-space:normal" title="{{ \App\Services\CorporateTaxService::lockMessage($entry['ct_year']) }}"><i class="fas fa-lock"></i> {{ \App\Services\CorporateTaxService::lockBadge($entry['ct_year']) }}</a>
                    @else
                      <a href="{{ url('/editjournal?id='.$entry['key']) }}" class="btn btn-outline-warning btn-sm btneditviewjournal" title="Edit journal"><i class="fas fa-edit"></i></a>
                      <button type="button" id="{{ $entry['key'] }}" data-summary="Journal #{{ $entry['key'] }} · {{ date('d/m/Y', strtotime($entry['date']) ?: 0) }} · {{ $fmt($entry['debit']) }} {{ $entry['currency_abb'] }} · {{ count($entry['lines']) }} lines" class="btn btn-outline-danger btn-sm btndeleteviewjournal" title="Delete journal"><i class="fas fa-trash-alt"></i></button>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
            </tbody>
          </table>
          @endif
        </div>
      </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready (function (){
    $('.gj-date').datepicker({ todayBtn: 'linked', autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });
    $('#gj-branch, #gj-account, #gj-currency').on('change', function () { $('#gj-filter-form').submit(); });

    // the export takes the plain text of each cell (data-export), not the collapsible postings
    var exportOptions = { columns: [0,1,2,3,4,5], format: { body: function (data, row, column, node) {
        var v = $(node).attr('data-export');
        return v !== undefined ? v : $(node).text().replace(/\s+/g, ' ').trim();
    } } };

    if ($('#table').length) {
    var table = $('#table').DataTable( {
        dom: 'Brtip',
        "order": [0,'desc'],
        "pageLength": 50,
        "autoWidth": false,
        "columnDefs": [{ "orderable": false, "targets": [1, 6] }],
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: exportOptions, title: 'Journals'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: exportOptions,title: 'Journals'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: exportOptions, title: 'Journals' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: exportOptions, title: 'Journals'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: exportOptions, title: 'Journals'  }
]
    });
    }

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
