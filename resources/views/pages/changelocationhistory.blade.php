{{-- Port of changelocationhistory.php --}}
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
            <h1>Inventory Location</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title"> Location Change History</h3>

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
          <div class="input-group" >

                  <select  class="form-control idchangelocationhistory" data-width="100%" name="idchangelocationhistory[]" id="idchangelocationhistory"   autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! $barcodeoptions !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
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
                    <th>Date</th>
                    <th>Batch</th>
                    <th>Items</th>
                    <th>From</th>
                    <th>To</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                <tr>
                <td ><font color="red"><b>{{ $row['date'] }}<b></font></td>
                <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; Batch #{{ $row['change']->batch }} By {{ $row['creator'] }} @if ($role == 1)<a href="{{ url('/locationchangeaudit?batch='.$row['change']->batch) }}" class="btn btn-info btn-xs ml-2" title="Audit Log"><i class="fas fa-history"></i></a>@endif</td>
                <td>{{ $row['barcode'] }}</td>
                <td>{{ $row['from_location'] }}</td>
                <td>{{ $row['to_location'] }}</td>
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


  $("#idchangelocationhistory").selectize();


    var id = "{{ $id }}";
    if(id != "barcode"){
      $('#idchangelocationhistory').data('selectize').setValue(id);

    }
    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        sorting: false,
        rowGroup: {
        dataSrc:[0,1]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3]}, title : 'Location Change History' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3]}, title : 'Location Change History'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3]}, title : 'Location Change History' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3]}, title : 'Location Change History'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3]}, title : 'Location Change History'  }
]
    });

    table.column(0).visible(false)
    table.column(1).visible(false)




    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+"&id="+$('#idchangelocationhistory').val();

   });




});
</script>
@endpush
