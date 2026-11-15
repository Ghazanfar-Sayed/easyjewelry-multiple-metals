{{-- Added after the port: a party's whole history, or every document carrying an amount or a weight (App\Services\TransactionSearch) --}}
@extends('layouts.app')

@php
  $badges = ['success' => 'badge-success', 'info' => 'badge-info', 'warning' => 'badge-warning', 'primary' => 'badge-primary', 'danger' => 'badge-danger', 'gray' => 'badge-secondary'];
  $showMatched = $criteria['amount'] !== null || $criteria['grams'] !== null;
  $periods = \App\Support\ReportPeriod::PERIODS;
@endphp

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>Transaction Search</h1>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">A party's whole history, or every document carrying an amount or a weight
          <small class="d-block text-muted" style="font-weight:400">Amounts are matched as printed, in the document's own currency; grams to {{ (int) cfg('weight_accuracy') }} decimals. Leave the margin empty for an exact match.</small>
        </h3>
      </div>
      <div class="card-body">
        <form method="get" autocomplete="off">
          <div class="form-row">
            <div class="form-group col-md-4">
              <label>Party</label>
              <select class="form-control" name="party" id="party">
                <option value="">Any party</option>
                {!! fetchselectparty($sessionbranch, 1) !!}
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Amount</label>
              <input type="text" class="form-control" name="amount" value="{{ $input['amount'] ?? '' }}" placeholder="e.g. 2,500">
            </div>
            <div class="form-group col-md-2">
              <label>± Amount</label>
              <input type="text" class="form-control" name="amount_margin" value="{{ $input['amount_margin'] ?? '' }}" placeholder="exact">
            </div>
            <div class="form-group col-md-2">
              <label>Grams</label>
              <input type="text" class="form-control" name="grams" value="{{ $input['grams'] ?? '' }}" placeholder="e.g. 9.871">
            </div>
            <div class="form-group col-md-2">
              <label>± Grams</label>
              <input type="text" class="form-control" name="grams_margin" value="{{ $input['grams_margin'] ?? '' }}" placeholder="exact">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group col-md-2">
              <label>Weights</label>
              <select class="form-control" name="kind">
                @foreach (\App\Services\TransactionSearch::WEIGHT_KINDS as $value => $label)
                  <option value="{{ $value }}" @selected($criteria['kind'] === $value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>Date</label>
              <select class="form-control" name="period" id="period">
                <option value="">Automatic</option>
                @foreach ($periods as $value => $label)
                  <option value="{{ $value }}" @selected(($input['period'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-group col-md-2">
              <label>From</label>
              <input type="text" class="form-control" name="fromdate" id="fromdate" value="{{ $input['fromdate'] ?? '' }}" placeholder="dd/mm/yyyy">
            </div>
            <div class="form-group col-md-2">
              <label>To</label>
              <input type="text" class="form-control" name="todate" id="todate" value="{{ $input['todate'] ?? '' }}" placeholder="dd/mm/yyyy">
            </div>
            @if ($allBranches)
              <div class="form-group col-md-2">
                <label>Branch</label>
                <select class="form-control" name="branch">
                  <option value="0">All</option>
                  @foreach (\App\Support\Legacy::visibleBranches() as $rowbranch)
                    <option value="{{ $rowbranch->id }}" @selected((int) ($input['branch'] ?? 0) === (int) $rowbranch->id)>{{ $rowbranch->name }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="form-group col-md-auto">
              <label>&nbsp;</label>
              <div style="white-space:nowrap">
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
                {{-- back to the clean URL: every filter and the results as a fresh visit shows them (nothing is saved elsewhere) --}}
                <a class="btn btn-default" id="reset-filters" href="{{ url('/transactionsearch') }}" title="Clear every filter and the results"><i class="fas fa-undo"></i> Reset</a>
              </div>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group col-md-12">
              <label>Document types</label>
              <select name="types[]" id="types" multiple placeholder="All">
                @foreach ($types as $value => $label)
                  <option value="{{ $value }}" @selected(in_array($value, $criteria['types'], true))>{{ $label }}</option>
                @endforeach
              </select>
            </div>
          </div>
        </form>

        @foreach ($criteria['errors'] as $error)
          <div class="alert alert-danger mb-2">{{ $error }}</div>
        @endforeach
        @if ($truncated)
          <div class="alert alert-warning mb-2">Only the newest {{ number_format(\App\Services\TransactionSearch::MAX_ROWS) }} documents are listed. Narrow the date range or the document types to see the rest.</div>
        @endif
        @if (! $criteria['ready'] && $criteria['errors'] === [])
          <p class="text-muted mb-0">Choose a party, or enter an amount or grams, then press Search.</p>
        @endif
      </div>
    </div>

    @if ($summary)
      <div class="card">
        <div class="card-header">
          <h3 class="card-title"><b>{{ $summary['name'] }}</b> &nbsp;{{ $summary['contact'] }} &nbsp;<small class="text-muted">{{ $summary['branch'] }} · {{ $summary['currency'] }}</small></h3>
          @if ($summary['balances'] !== null)
            <a class="btn btn-info btn-sm" style="float:right" target="_blank" href="{{ url('/partystatement?id='.$summary['id']) }}"><i class="fas fa-file-alt"></i> Party Statement</a>
          @endif
        </div>
        <div class="card-body">
          <div class="row">
            @foreach ($summary['balances'] ?? [] as $label => $value)
              <div class="col-md-2 col-6"><b>{{ $label }} balance</b><br>{{ $value }}</div>
            @endforeach
            <div class="col-md-2 col-6"><b>Documents found</b><br>{{ count($rows) }}</div>
            <div class="col-md-2 col-6"><b>First</b><br>{{ $summary['first'] ?: '—' }}</div>
            <div class="col-md-2 col-6"><b>Last</b><br>{{ $summary['last'] ?: '—' }}</div>
          </div>
          @if ($summary['types'])
            <p class="text-muted mt-3 mb-0">{{ implode(' · ', $summary['types']) }}</p>
          @endif
        </div>
      </div>
    @endif

    @if ($criteria['ready'])
      <div class="card">
        <div class="card-body">
          <table class="table table-bordered" id="table" width="100%">
            <thead>
              <tr>
                <th>Date</th>
                <th>Transaction</th>
                <th>Document</th>
                <th>Party</th>
                <th>Branch</th>
                @if ($showMatched)
                  <th>Matched</th>
                @endif
                <th>Figure</th>
                <th>Note</th>
                <th>User</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as $row)
                @php($link = \App\Services\TransactionSearch::classicUrl($row))
                <tr>
                  <td data-sort="{{ $row['date'] }}" style="white-space:nowrap"><font color="red"><b>{{ $row['date_display'] }}</b></font></td>
                  <td style="white-space:nowrap"><span class="badge {{ $badges[$row['color']] ?? 'badge-secondary' }}">{{ $row['type'] }}</span></td>
                  <td style="white-space:nowrap">
                    @if ($link)
                      <a href="{{ $link }}" target="_blank"><b>{{ $row['document'] }}</b></a>
                    @else
                      <b>{{ $row['document'] }}</b>
                    @endif
                    {{ $row['reference'] }}
                  </td>
                  <td>{{ $row['party'] }}</td>
                  <td style="white-space:nowrap"><b>{{ $row['branch'] }}</b></td>
                  @if ($showMatched)
                    <td>{{ $row['matched'] }}</td>
                  @endif
                  <td>{{ $row['figure'] }}</td>
                  <td>{{ $row['note'] }}</td>
                  <td style="white-space:nowrap">{{ $row['user'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif
  </section>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    $('#party').selectize();
    $('#party').data('selectize').setValue(@json((string) ($criteria['party'] ?: '')));
    $('#types').selectize({ plugins: ['remove_button'] });

    $('#fromdate,#todate').datepicker({
        todayBtn: "linked",
        autoclose: true,
        todayHighlight: true,
        format: 'dd/mm/yyyy',
    });

    // dates typed in mean a custom range
    $("#fromdate,#todate").on("changeDate change", function () {
        $("#period").val("custom");
    });

    @if ($criteria['ready'])
    $('#table').DataTable({
        "scrollX": true,
        "pageLength": 50,
        // newest first, as the search returns them
        "order": [],
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: 'Transaction Search' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: 'Transaction Search' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: 'Transaction Search' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: 'Transaction Search' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: 'Transaction Search' }
        ]
    });
    @endif
});
</script>
@endpush
