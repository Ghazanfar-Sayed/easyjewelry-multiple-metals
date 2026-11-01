{{-- Port of assetsandliabilities.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Reports</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Assets & Liabilities</h3>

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


          <h3 style="text-align:center"><b>Openings</b></h3>

</br>


        <table class="table table-bordered" id="tableopenings" width="100%" >

        <thead>
            <tr>
                <th>Type</th>
                <th>ID</th>
                <th>Name</th>
                <th>Balance</th>
                <th>View</th>
            </tr>
        </thead>

        <tbody>
            @foreach ($openingrows as $row)
                <tr>
                <td><b>{{ $row['type'] }}</b></td>
                <td><b>{{ $row['id'] }}</b></td>
                <td>{{ $row['name'] }}</td>
                <td>{!! $row['balance'] !!}</td>
                <td align="center">{!! $row['view'] !!}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>

                <tr >
                <th colspan="3"></th>
                <th>{{ number_format((float) $totalopenings, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                <th></th>
                </tr>

        </tfoot>




        </table>

        </br>


        <h3 style="text-align:center;"><b>Assets</b></h3>
        </br>


        <table class="table table-bordered" id="tableassets" width="100%" >

            <thead>
                <tr>
                    <th>Type</th>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Balance</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($assetrows as $row)
                <tr>
                <td><b>{{ $row['type'] }}</b></td>
                <td><b>{{ $row['id'] }}</b></td>
                <td>{{ $row['name'] }}</td>
                <td>{!! $row['balance'] !!}</td>
                <td align="center">{!! $row['view'] !!}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>

                    <tr >
                    <th colspan="3"></th>
                    <th>{{ number_format((float) $totalassets, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th></th>
                    </tr>

            </tfoot>




        </table>

                </br>

        <h3 style="text-align:center"><b>Liabilities</b></h3>

        </br>

        <table class="table table-bordered" id="tableliabilities" width="100%" >

            <thead>
                <tr>
                    <th>Type</th>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Balance</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($liabilityrows as $row)
                <tr>
                <td><b>{{ $row['type'] }}</b></td>
                <td><b>{{ $row['id'] }}</b></td>
                <td>{{ $row['name'] }}</td>
                <td>{!! $row['balance'] !!}</td>
                <td align="center">{!! $row['view'] !!}</td>
                </tr>
                @endforeach
</tbody>

    <tfoot>

                        <tr >
                        <th colspan="3"></th>
                        <th>{{ number_format((float) $totalliabilities, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                        <th></th>
                        </tr>

                </tfoot>




</table>


</br>

<h3 style="text-align:center"><b>Capital</b></h3>

</br>

<table class="table table-bordered" id="tablecapital" width="100%" >

    <thead>
        <tr>
            <th>Type</th>
            <th>ID</th>
            <th>Name</th>
            <th>Balance</th>
            <th>View</th>
        </tr>
    </thead>

    <tbody>
        @foreach ($capitalrows as $row)
        <tr>
        <td><b>{{ $row['type'] }}</b></td>
        <td><b>{{ $row['id'] }}</b></td>
        <td>{{ $row['name'] }}</td>
        <td>{!! $row['balance'] !!}</td>
        <td align="center">{!! $row['view'] !!}</td>
        </tr>
        @endforeach
    </tbody>

    <tfoot>
        <tr >
        <th colspan="3"></th>
        <th>{{ number_format((float) $totalcapital, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
        <th></th>
        </tr>
    </tfoot>

</table>


</br>

<h3 style="text-align:center"><b>Company Balance</b></h3>

</br>


        <table class="table table-bordered" id="tabletotal" width="100%" >

        <thead>
            <tr>
                <th>Type</th>
                <th>ID</th>
                <th>Name</th>
                <th>Balance</th>
                <th>View</th>
            </tr>
        </thead>

        <tbody>
                <tr>
                <td><b>Opening</b></td>
                <td><b>-</b></td>
                <td>Opening</td>
                <td><b>{{ number_format((float) $totalopenings, $amount_accuracy) }}</b> <b>{{ fetchcurrencyabb(1) }}</b></td>
                <td align="center"></td>
                  </tr>


                <tr>
                <td><b>Assets + Liabilities</b></td>
                <td><b>-</b></td>
                <td>Assets</td>
                <td>{{ number_format((float) $totalassets, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                <td align="center"></td>
                  </tr>

                  <tr>
                  <td><b>Assets + Liabilities</b></td>
                  <td><b>-</b></td>
                  <td>Liabilities</td>
                  <td>{{ number_format((float) $totalliabilities, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                  <td align="center"></td>
                    </tr>

                    <tr>
                    <td><b>Assets + Liabilities</b></td>
                    <td><b>-</b></td>
                    <td>Expenses</td>
                    <td>{{ number_format((float) $totalexpenses, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td align="center"></td>
                      </tr>

                    <tr>
                    <td><b>Assets + Liabilities</b></td>
                    <td><b>-</b></td>
                    <td>Total</td>
                    <td><b>{{ number_format((float) ($totalassets + $totalliabilities + $totalexpenses), $amount_accuracy) }}</b> <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td align="center"></td>
                      </tr>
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


    var table = $('#tableassets').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        info : false,

        rowGroup: {
        dataSrc:0
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Assets', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Assets', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Assets', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Assets', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Assets', footer : true   }
]
    });

    table.column(0).visible(false)

    var table = $('#tableliabilities').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        info : false,

        rowGroup: {
        dataSrc:0
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Liabilities', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Liabilities', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Liabilities', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Liabilities', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Liabilities', footer : true   }
]
    });

    table.column(0).visible(false)



    var table = $('#tablecapital').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        info : false,

        rowGroup: {
        dataSrc:0
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Capital', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Capital', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Capital', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Capital', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Capital', footer : true   }
]
    });

    table.column(0).visible(false)



    var table = $('#tabletotal').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        info : false,
        "ordering": false,

        rowGroup: {
        dataSrc:0
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Company Balance', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Company Balance', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Company Balance', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Company Balance', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Company Balance', footer : true   }
]
    });

    table.column(0).visible(false)


    var table = $('#tableopenings').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        info : false,

        rowGroup: {
        dataSrc:0
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Openings', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Openings', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Openings', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Openings', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Openings', footer : true   }
]
    });

    table.column(0).visible(false)


    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val();

   });




});
</script>
@endpush
