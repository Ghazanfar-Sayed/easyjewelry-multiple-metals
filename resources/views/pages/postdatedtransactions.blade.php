{{--
  Post Dated Transactions (Pages\HomeController::postDated; the panel's PostDatedTransactions page shows the
  same): every document due after today, the soonest first (App\Services\PostDatedTransactions).
--}}
@extends('layouts.app')

@php
  $badges = ['success' => 'badge-success', 'info' => 'badge-info', 'warning' => 'badge-warning', 'primary' => 'badge-primary', 'danger' => 'badge-danger', 'gray' => 'badge-secondary'];
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        @include('home.tabs', ['active' => 'postdated', 'homeUrl' => url('/home'), 'insightsUrl' => $hasInsights ? url('/insights') : null, 'postDatedUrl' => url('/postdatedtransactions')])
        <h1 class="m-0">Post Dated Transactions</h1>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Every PDC whose cheque date is after today, and every other document dated after today. An ordinary cheque is not listed. The soonest first.</h3>
        </div>
        <div class="card-body">
          <form method="get" action="{{ url('/postdatedtransactions') }}" autocomplete="off">
            <div class="form-row">
              <div class="form-group col-md-3">
                <label for="party">Party</label>
                <select class="form-control" name="party" id="party">
                  <option value="">Any party</option>
                  {!! fetchselectparty($sessionbranch, 1) !!}
                </select>
              </div>
              <div class="form-group col-md-3">
                <label for="types">Document types</label>
                <select name="types[]" id="types" multiple placeholder="All">
                  @foreach ($types as $value => $label)
                    <option value="{{ $value }}" @selected(in_array($value, $criteria['types'], true))>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
              <div class="form-group col-md-2">
                <label for="within">Due</label>
                <select class="form-control" name="within" id="within">
                  <option value="">Any date after today</option>
                  @foreach (\App\Services\PostDatedTransactions::WITHIN as $value => $label)
                    <option value="{{ $value }}" @selected($criteria['within'] === $value)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
              @if ($pickBranch)
                <div class="form-group col-md-2">
                  <label for="branch">Branch</label>
                  <select class="form-control" name="branch" id="branch">
                    <option value="0">All</option>
                    @foreach ($branches as $id => $name)
                      <option value="{{ $id }}" @selected($criteria['branch'] === (int) $id)>{{ $name }}</option>
                    @endforeach
                  </select>
                </div>
              @endif
              <div class="form-group col-md-auto">
                <label>&nbsp;</label>
                <div style="white-space:nowrap">
                  <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
                  <a class="btn btn-default" href="{{ url('/postdatedtransactions') }}"><i class="fas fa-undo"></i> Reset</a>
                </div>
              </div>
            </div>
          </form>

          @foreach ($criteria['errors'] as $error)
            <div class="alert alert-danger mb-2">{{ $error }}</div>
          @endforeach
          @if ($truncated)
            <div class="alert alert-warning mb-2">Only the first {{ number_format(\App\Services\PostDatedTransactions::MAX_ROWS) }} documents are listed. Narrow the due date or the document types to see the rest.</div>
          @endif

          <table class="table table-bordered" id="table" width="100%">
            <thead>
              <tr>
                <th>Due Date</th>
                <th>Due</th>
                <th>Transaction</th>
                <th>Document</th>
                <th>Transaction Date</th>
                <th>Party</th>
                <th>Branch</th>
                <th>Figure</th>
                <th>Bank</th>
                <th>Cheque #</th>
                <th>Note</th>
                <th>User</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as $row)
                @php($link = \App\Services\PostDatedTransactions::classicUrl($row))
                <tr>
                  <td data-sort="{{ $row['date'] }}" style="white-space:nowrap"><font color="red"><b>{{ $row['date_display'] }}</b></font></td>
                  <td data-sort="{{ $row['days'] }}" style="white-space:nowrap">{{ $row['due'] }}</td>
                  <td style="white-space:nowrap"><span class="badge {{ $badges[$row['color']] ?? 'badge-secondary' }}">{{ $row['type'] }}</span></td>
                  <td style="white-space:nowrap">
                    @if ($link)
                      <a href="{{ $link }}" target="_blank"><b>{{ $row['document'] }}</b></a>
                    @else
                      <b>{{ $row['document'] }}</b>
                    @endif
                    {{ $row['reference'] }}
                  </td>
                  <td style="white-space:nowrap">{{ $row['entry_date'] }}</td>
                  <td>{{ $row['party'] }}</td>
                  <td style="white-space:nowrap"><b>{{ $row['branch'] }}</b></td>
                  <td>{{ $row['figure'] }}</td>
                  <td>{{ $row['bank'] }}</td>
                  <td>{{ $row['cheque'] }}</td>
                  <td>{{ $row['note'] }}</td>
                  <td style="white-space:nowrap">{{ $row['user'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    $('#party').selectize();
    $('#party').data('selectize').setValue(@json((string) ($criteria['party'] ?: '')));
    $('#types').selectize({ plugins: ['remove_button'] });

    $('#table').DataTable({
        "scrollX": true,
        "pageLength": 50,
        // the soonest first, as the list comes
        "order": [],
        "language": { "emptyTable": "No post dated transactions" },
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: 'Post Dated Transactions' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: 'Post Dated Transactions' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: 'Post Dated Transactions' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: 'Post Dated Transactions' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: 'Post Dated Transactions' }
        ]
    });
});
</script>
@endpush
