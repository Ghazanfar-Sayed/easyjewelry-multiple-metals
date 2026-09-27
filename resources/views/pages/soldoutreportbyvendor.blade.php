{{-- Port of soldoutreportbyvendor.php --}}
@extends('layouts.app')

@push('head')
<style>
  thead {
  display:none;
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
          <h3 class="card-title">Sold Out Report By Vendor</h3>


        </div>
        <div class="card-body">

        <div class="daterangefilter">

        <div class="row">

        <div class="col-md-5">
          <div class="input-group">
              <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control"  id="fromdate" value="{{ request()->query('fromdate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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
                  <input type="text" class="form-control"  id="todate" value="{{ request()->query('todate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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
                <th>Vendor</th>
                <th>Barcode</th>
                <th>In Type</th>
                <th>In Ref ID</th>
                <th>Website</th>

                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><b>{{ $row['vendor'] }}</b></td>
                    <td>{{ $row['barcode'] }}</td>
                    <td><b>{{ $row['in_type'] }}<b></td>
                    <td>{{ $row['in_ref_id'] }}</td>
                @if ($row['product_url'] !== null)
                    <td width="5%">
                        <a class="btn btn-primary btnviewshopifysoldoutreportbyvendor" target="_blank" rel="noopener noreferrer"
                          href="https://sasjewels.com/products/{{ $row['product_url'] }}"
                          role="button" style="width:100%">
                          <i class="fas fa-eye"></i>
                        </a>
                    </td>
                @else
                    <td></td>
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


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        rowGroup: {
        dataSrc:[0]
    },
    "order": [0,'desc'],

        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3]}, title : 'Sold Out Report By Vendor', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3]}, title : 'Sold Out Report By Vendor', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3]}, title : 'Sold Out Report By Vendor', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3]}, title : 'Sold Out Report By Vendor', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3]}, title : 'Sold Out Report By Vendor', footer : true   }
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

    window.location = window.location.pathname+"?id={{ request()->query('id') }}&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val();

   });




});
</script>
@endpush
