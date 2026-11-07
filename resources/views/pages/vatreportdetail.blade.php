{{-- Port of vatreportdetail.php --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">VAT Report Detail</h3>
        </div>
        <div class="card-body">
          <div class="daterangefilter">
            <div class="row">
              <div class="col-md-4">
                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control" id="fromdate" value="{{ $getfromdate ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
                </div>
              </div>

              <div class="col-md-4">
                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
                  <input type="text" class="form-control" id="todate" value="{{ $gettodate ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                  </div>
                </div>
              </div>

              <div class="col-md-2">
                <select class="form-control" id="branch">
                  @if ((int) $rowuser->branch == 0)
                      {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
                      <option value="0">All</option>
                  @else
                      <option value="{{ $rowuser->branch }}" selected>{{ fetchbranchname($rowuser->branch) }}</option>
                  @endif
                </select>
              </div>

              <div class="col-md-1">
                <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
              </div>
              <div class="col-md-1">
                <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
              </div>
            </div>
          </div>

          <br><br>

          <table id="detailtable" class="table table-bordered" width="100%">
            <thead>
              <tr>
                <th>Date &amp; Time</th>
                <th>Type</th>
                <th>ID</th>
                <th>Total</th>
                <th>VAT Debit</th>
                <th>VAT Credit</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($report_data as $row)
                <tr>
                  <td data-sort="{{ $row['raw_date'] }}"><font color="green"><b>{{ $row['date'] }}</b></font></td>
                  <td>{!! $row['type'] !!}</td>
                  <td><b>{{ $row['id'] }}</b></td>
                  <td><font>{!! $row['total'] !!}</font></td>
                  <td><font color="green">{{ number_format($row['vat_debit'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></font></td>
                  <td data-order="{{ $row['vat_credit'] }}"><font color="red">{{ number_format($row['vat_credit'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></font></td>
                </tr>
              @endforeach
            </tbody>
            <tfoot>
              <tr>
                <th></th>
                <th></th>
                <th></th>
                <th colspan="1">{{ number_format($total, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                <th colspan="2" style="text-align:center">{{ number_format($vatbalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<!-- ============================================================================
     PARTITION 4: JAVASCRIPT & DATATABLE INITIALIZATION
     ============================================================================ -->
<script>
$(document).ready(function () {
  var branch = "{{ $branch }}";
  if (branch == "branch") {
    $("#branch").val(0);
  } else {
    $("#branch").val(branch);
  }

  var table = $('#detailtable').DataTable({
    "scrollX": true,
    "dom": 'Bfrtip',
    "paging": false,
    "order": [], // the order of the controller: oldest first, by date and time
    "buttons": [
      { extend: 'copy', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'VAT Report Detail', footer: true },
      { extend: 'csv', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'VAT Report Detail', footer: true },
      { extend: 'excel', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'VAT Report Detail', footer: true },
      { extend: 'pdf', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'VAT Report Detail', footer: true },
      { extend: 'print', className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'VAT Report Detail', footer: true }
    ]
  });

  $('#fromdate, #todate').datepicker({
    todayBtn: "linked",
    autoclose: true,
    todayHighlight: true,
    format: 'dd/mm/yyyy'
  });

  $("#filterbydate").on("click", function () {
    window.location = window.location.pathname + "?fromdate=" + $('#fromdate').val() + "&todate=" + $('#todate').val() + "&branch=" + $('#branch').val() + "&type={{ $type }}";
  });
});
</script>
@endpush
