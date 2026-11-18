{{-- Port of companybalancesheetreport.php --}}
@extends('layouts.app')

@section('content')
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
          <h3 class="card-title">Company Balance Sheet</h3>

        </div>
        <div class="card-body">


        <div class="daterangefilter">

          <div class="row">

          <div class="col-md-4">
            <div class="input-group">
                <div class="input-group-prepend">
                      <span class="input-group-text"><b>From</b></span>
                    </div>
                    <input type="text" class="form-control"  id="fromdate" value="{{ $getfromdate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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
                    <input type="text" class="form-control"  id="todate" value="{{ $gettodate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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

          <br>
          <br>


        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Type</th>
                    <th>Amount</th>
                </tr>
            </thead>

            <tbody>
                        <tr>
                        <td>VAT on Sales</td>
                        <td>{{ number_format($vatonsales, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        </tr>

                        <tr>
                        <td>VAT on Purchase</td>
                        <td>{{ number_format($vatonpurchase, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        </tr>

                        <tr>
                        <td>VAT Paid</td>
                        <td>{{ number_format($vatpaid, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        </tr>

                        <tr>
                        <td>VAT Received</td>
                        <td>{{ number_format($vatreceived, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        </tr>
            </tbody>

            <tfoot>

                    <tr>
                    <th>{{ \App\Support\AccountCodes::vatPayableLabel(false, true) }}</th>
                    <th>{{ number_format((float) $vatbalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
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
@endsection

@push('scripts')
<script>
$(document).ready (function (){

  var branch = "{{ $branch }}";

  if(branch == "branch"){
    $("#branch").val(0);
  }else{
    $("#branch").val(branch);
  }


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title : 'Purchase Report By Branch', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'Purchase Report By Branch', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title : 'Purchase Report By Branch', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'Purchase Report By Branch', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title : 'Purchase Report By Branch', footer : true   }
],
sort : false,
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+"&branch="+$('#branch').val();

   });




});
</script>
@endpush
