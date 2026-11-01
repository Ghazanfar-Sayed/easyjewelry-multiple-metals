{{-- Port of accountbalances.php --}}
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
          <h3 class="card-title">Account Balances</h3>

        </div>
        <div class="card-body">

        <div class="daterangefilter">

          <div class="row">

          <div class="col-md-5">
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

          <div class="col-md-5">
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
                    <th>Subtype</th>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Balance</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $r)
                @php($rowaccount = $r['row'])
                <tr>
                        <td><b>{{ $r['type'] }}</b></td>
                        @if (! $r['issub'])
                          <td>-</td><td><b>{{ $rowaccount->id }}</b></td><td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowaccount->name }} ({{ $r['currencyabb'] }}) </td>
                        @else
                          <td><b>{{ $r['subname'] }}</b></td><td><b>{{ $rowaccount->id }}</b></td><td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowaccount->name }} ({{ $r['currencyabb'] }}) </td>
                        @endif
                        <td><b>{{ $rowaccount->id }}</b></td>
                        <td><b>{{ $r['branchname'] }}</b> : {{ $rowaccount->name }} ({{ $r['currencyabb'] }}) </td>
                        <td>{{ number_format($r['balance'], $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                        <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/accountstatement?id='.$rowaccount->id) }}"><i class="fas fa-eye"></i></a></td>
                      </tr>
                @endforeach








            </tbody>

            <tfoot>


                    <tr >
                    <th colspan="4">Total without capital</th>
                    <th>{{ number_format($totalbalance, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                    <th></th>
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


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        rowGroup: {
        dataSrc:[0,1]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Account Balances', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Account Balances', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Account Balances', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Account Balances', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Account Balances', footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   table.column(0).visible(false)
    table.column(1).visible(false)
    table.column(2).visible(false)


   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val();

   });





});
</script>
@endpush
