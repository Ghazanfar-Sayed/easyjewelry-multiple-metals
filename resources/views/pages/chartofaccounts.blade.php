{{-- Port of chartofaccounts.php --}}
@extends('layouts.app')

@push('head')
<style>
  /* Utility Class for Negative Numbers */
  .text-red {
    color: #dc3545 !important;
  }

  /* Base Container & Card Styling */
  .card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
  }
  .card-header {
    background-color: #ffffff;
    border-bottom: 2px solid #f1f5f9;
    padding: 1.25rem 1.5rem;
  }
  .card-title {
    font-weight: 700;
    color: #0f172a;
    font-size: 1.25rem;
  }
  .daterangefilter {
    background-color: #f8fafc;
    padding: 18px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
  }

  /* Table Custom Styling */
  #table {
    border-collapse: separate;
    border-spacing: 0;
    width: 100% !important;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    overflow: hidden;
  }
  #table td {
    padding: 12px 16px;
    vertical-align: middle;
    border-color: #e2e8f0;
    color: #334155;
    font-size: 1.05rem;
  }
  #table tbody tr:hover {
    background-color: #f8fafc;
  }

  /* Beautiful Subtotal Row Styling */
  .subtotal-row {
    background-color: #e0f2fe !important; /* Soft Ocean Blue */
    border-top: 2px solid #0288d1 !important;
    border-bottom: 2px solid #0288d1 !important;
  }
  .subtotal-row td {
    color: #0369a1 !important;
    font-weight: 700 !important;
    font-size: 1.2rem !important; /* Bigger Size */
    padding: 14px 16px !important;
  }
  .subtotal-row td.subtotal-balance {
    text-align: right;
    color: #0c4a6e !important;
  }

  /* Beautiful Grand Total Row Styling */
  .grandtotal-row {
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%) !important; /* Dark Slate Gradient */
    border-top: 3px solid #0288d1 !important;
    border-bottom: 3px solid #0288d1 !important;
  }
  .grandtotal-row td {
    color: #ffffff !important;
    font-weight: 800 !important;
    font-size: 1.4rem !important; /* Extra Large Size */
    padding: 18px 16px !important;
    letter-spacing: 0.5px;
  }
  .grandtotal-row td.grandtotal-balance {
    text-align: right;
    color: #38bdf8 !important; /* Vibrant Cyan Highlight */
    text-shadow: 0 0 10px rgba(56, 189, 248, 0.2);
  }
</style>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1 style="color: #0f172a; font-weight: 700;">Accounts</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-layer-group mr-2" style="color: #0288d1;"></i>Chart of Accounts</h3>
        </div>
        <div class="card-body">

          <!-- Colorful 1/4 width (25%) toggle button for Show/Hide Zero -->
          <div class="mb-4 text-center">
              @if ($show_zero)
                  <a href="{{ $targetUrl }}" class="btn btn-lg shadow-lg text-white" style="width: 25%; font-size: 1.25rem; font-weight: 900; background: linear-gradient(135deg, #ff416c, #ff4b2b); border: none; border-radius: 8px; padding: 12px;">
                          <i class="fas fa-eye-slash"></i> Hide Zero
                      </a>
              @else
                  <a href="{{ $targetUrl }}" class="btn btn-lg shadow-lg text-white" style="width: 25%; font-size: 1.25rem; font-weight: 900; background: linear-gradient(135deg, #11998e, #38ef7d); border: none; border-radius: 8px; padding: 12px;">
                          <i class="fas fa-eye"></i> Show Zero
                      </a>
              @endif
          </div>

          <div class="daterangefilter">
            <div class="row">

              <div class="col-md-4">
                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control" id="fromdate" value="{{ $getfromdate ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar-alt" style="color:#64748b"></i></span>
                  </div>
                </div>
              </div>

              <div class="col-md-4">
                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar-alt" style="color:#64748b"></i></span>
                  </div>
                  <input type="text" class="form-control" id="todate" value="{{ $gettodate ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                  </div>
                </div>
              </div>

              <div class="col-md-2">
                <select class="form-control" id="accounttype" title="Account Type">
                  <option value="">All types</option>
                  @foreach ($account_types as $value => $label)
                    <option value="{{ $value }}" @selected((string) $value === $account_type)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>

              <div class="col-md-1">
                <button type="button" class="btn btn-warning" style="width:100%; font-weight:600;" id="filterbydate"><i class="fas fa-filter mr-1"></i> Filter</button>
              </div>
              <div class="col-md-1">
                <button type="button" class="btn btn-danger" style="width:100%; font-weight:600;" onclick="window.location = window.location.pathname;"><i class="fas fa-undo mr-1"></i> Clear</button>
              </div>

            </div>
          </div>

          <br><br>

          <table class="table table-bordered" id="table" width="100%">
            <thead>
              <tr>
                <th>Type</th>
                <th>Detail Type</th>
                <th>ID</th>
                <th>Name</th>
                <th>Last Movement Date &amp; Time</th>
                <th>Balance</th>
                <th>View</th>
              </tr>
            </thead>

            <tbody>
              @foreach ($rows as $rowhtml)
                {!! $rowhtml !!}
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
$(document).ready(function (){

    var table = $('#table').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        // the server's order: types with their subtotals, the newest account first within a type
        ordering: false,
        rowGroup: {
            dataSrc: [0, 1]
        },
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'Chart of Accounts', footer : true },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'Chart of Accounts', footer : true },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'Chart of Accounts', footer : true },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'Chart of Accounts', footer : true },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'Chart of Accounts', footer : true }
        ]
    });

    table.column(0).visible(false);
    table.column(1).visible(false);
    table.column(2).visible(false);

    $('#fromdate,#todate').datepicker({
        todayBtn: "linked",
        autoclose: true,
        todayHighlight: true,
        format: 'dd/mm/yyyy',
    });

    $("#filterbydate").on("click", function () {
        var showzeroVal = "{{ $showzeroVal }}";
        var url = window.location.pathname + "?fromdate=" + $('#fromdate').val() + "&todate=" + $('#todate').val();
        if(showzeroVal !== "") {
            url += "&showzero=" + showzeroVal;
        }
        if($('#accounttype').val() !== "") {
            url += "&accounttype=" + $('#accounttype').val();
        }
        window.location = url;
    });

});
</script>
@endpush
