{{-- /viewincomes — Income Debit / Credit list (port-era, no legacy file; App\Support\IncomeDocument). --}}
@extends('layouts.app')

@section('content')
@php
    $amount_accuracy = (int) cfg('amount_accuracy');
    $totals = ['debit' => 0.0, 'credit' => 0.0];
@endphp
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Income Debit / Credit</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Income</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterincome'.$branchgetid) }}">Enter Income</a>
        </div>
        <div class="card-body">

          <form method="get" action="{{ url('/viewincomes') }}" class="mb-3">
            <div class="row">
              <div class="col-md-3">
                <label>From</label>
                <div class="input-group">
                  <input type="text" class="form-control datefilter" name="fromdate" value="{{ $fromdate }}" autocomplete="off" placeholder="dd/mm/yyyy">
                  <div class="input-group-append"><span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span></div>
                </div>
              </div>
              <div class="col-md-3">
                <label>To</label>
                <div class="input-group">
                  <input type="text" class="form-control datefilter" name="todate" value="{{ $todate }}" autocomplete="off" placeholder="dd/mm/yyyy">
                  <div class="input-group-append"><span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span></div>
                </div>
              </div>
              @if ($branches->isNotEmpty())
              <div class="col-md-3">
                <label>Branch</label>
                <select class="form-control" name="branch">
                  <option value="0">All branches</option>
                  @foreach ($branches as $id => $name)
                    <option value="{{ $id }}" @selected((int) $id === (int) $branch)>{{ $name }}</option>
                  @endforeach
                </select>
              </div>
              @endif
              <div class="col-md-3">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-filter"></i> Filter</button>
              </div>
            </div>
          </form>

          <table class="table table-bordered" id="table" width="100%">
            <thead>
              <tr>
                <th>No</th>
                <th>Date</th>
                <th>Party</th>
                <th>Direction</th>
                <th>Reference</th>
                <th>Subtotal</th>
                <th>VAT</th>
                <th>Total</th>
                <th>Currency</th>
                <th>Branch</th>
                <th>Creator</th>
                <th>View</th>
                <th>Edit</th>
                <th>Print</th>
                <th>Delete</th>
              </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
              @php
                $credit = \App\Support\IncomeDocument::isCredit($row->direction);
                if ((int) $row->currency === 1) {
                    $totals[$credit ? 'credit' : 'debit'] += (float) $row->total;
                }
              @endphp
              <tr>
                <td data-sort="{{ (int) $row->id }}"><b>{{ \App\Support\IncomeDocument::number($row->id) }}</b></td>
                <td data-sort="{{ strtotime((string) $row->date) ?: 0 }}"><font color="red"><b>{{ date('d/M/Y', strtotime((string) $row->date) ?: 0) }}</b></font></td>
                <td>{{ fetchpartyname($row->party) }}</td>
                <td>
                  <span class="badge {{ $credit ? 'badge-danger' : 'badge-success' }}">{{ \App\Support\IncomeDocument::label($row->direction) }}</span>
                  <br><small class="text-muted">{{ \App\Support\IncomeDocument::title($row) }}</small>
                </td>
                <td>{{ $row->reference }}</td>
                <td class="text-right">{{ number_format((float) $row->subtotal, $amount_accuracy) }}</td>
                <td class="text-right">{{ number_format((float) $row->vat, $amount_accuracy) }}</td>
                <td class="text-right"><b>{{ number_format((float) $row->total, $amount_accuracy) }}</b></td>
                <td><b>{{ fetchcurrencyabb($row->currency) }}</b></td>
                <td><b>{{ fetchbranchname($row->branch) }}</b></td>
                <td><b>{{ fetchusername($row->creator) }}</b>@if ($row->created_at)<br>{{ date('d/m/Y h:i A', strtotime((string) $row->created_at) ?: 0) }}@endif</td>
                <td>
                  <a type="button" href="{{ url('/viewincome?id='.$row->id) }}" class="btn btn-primary btnviewviewincomes" style="width:100%" title="View"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                  @if ($role == 1)
                  <a type="button" href="{{ url('/incomeaudit?income='.$row->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                  @endif
                </td>
                <td>
                  <a type="button" href="{{ url('/editincome?id='.$row->id) }}" class="btn btn-warning btneditviewincomes" style="width:100%" title="Edit"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                </td>
                <td>
                  @if (\App\Support\MoneyVoucher::canPrint('income.print', $row->creator))
                  <a type="button" href="{{ url('/incomeprint?id='.$row->id) }}" target="_blank" class="btn btn-success btnprintviewincomes" style="width:100%" title="Print {{ \App\Support\IncomeDocument::title($row) }}"><i style="color:#ffffff" class="fas fa-print"></i></a>
                  @endif
                </td>
                <td>
                  <button type="button" id="{{ $row->id }}" class="btn btn-danger btndeleteviewincomes" style="width:100%" title="Delete"><i style="color:#ffffff" class="far fa-window-close"></i></button>
                </td>
              </tr>
            @endforeach
            </tbody>
            <tfoot>
              <tr>
                <th colspan="7" class="text-right">Total {{ fetchcurrencyabb(1) }} — Debit party</th>
                <th class="text-right">{{ number_format($totals['debit'], $amount_accuracy) }}</th>
                <th colspan="7"></th>
              </tr>
              <tr>
                <th colspan="7" class="text-right">Total {{ fetchcurrencyabb(1) }} — Credit party</th>
                <th class="text-right text-danger">{{ number_format($totals['credit'], $amount_accuracy) }}</th>
                <th colspan="7"></th>
              </tr>
            </tfoot>
          </table>

        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $('.datefilter').datepicker({ autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });

  $('#table').DataTable({
    "scrollX": true,
    dom: 'Bfrtip',
    "order": [[1, 'desc'], [0, 'desc']],
    buttons: [
      { extend: 'copy', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title: 'Income Debit / Credit' },
      { extend: 'csv', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title: 'Income Debit / Credit' },
      { extend: 'excel', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title: 'Income Debit / Credit' },
      { extend: 'pdf', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title: 'Income Debit / Credit' },
      { extend: 'print', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title: 'Income Debit / Credit' }
    ]
  });

  $('#table').on('click', '.btndeleteviewincomes', function () {
    var pid = $(this).attr('id');
    swal({
      title: 'Are you sure?',
      text: 'Once deleted, you will not be able to recover the income document !',
      icon: 'warning',
      buttons: true,
      dangerMode: true,
    }).then((willDelete) => {
      if (!willDelete) { return; }
      $.ajax({
        url: '{{ url('/ajax/ajaxdelete') }}',
        type: 'post',
        data: { id: pid, type: {{ 46 }} },
        success: function () { location.reload(); },
        error: function (xhr) {
          var json = xhr.responseJSON || {};
          swal(json.title || 'Not deleted !', json.message || 'The document could not be deleted.', 'error');
        }
      });
    });
  });
});
</script>
@endpush
