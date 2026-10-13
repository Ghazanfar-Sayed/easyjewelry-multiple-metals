{{-- Salesmen list (new, no legacy file; Pages\ViewsalesmenController) — viewusers.php without role / password --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Salesmen</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Salesmen</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addsalesmanmodal" data-backdrop="static" data-keyboard="false" >Add Salesman</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th>Invoices</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowsalesman = $row['salesman'])
                <tr>

                    <td><b>{{ $rowsalesman->id }}</b></td>
                    <td>{{ $rowsalesman->name }}</td>
                    <td>{{ $rowsalesman->email }}</td>
                    <td><b>{{ $row['branch'] }}</b></td>
                    <td>
                      @if ($row['active'])
                        <font color='green'><b>Active</b></font>
                      @else
                        <font color='red'><b>Inactive</b></font>
                      @endif
                    </td>
                    <td>{{ $row['invoices'] }}</td>
                    <td>
                    <button type="button" id="{{ $rowsalesman->id }}" class="btn btn-warning btneditviewsalesman" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    @if ($row['used'])
                    {{-- used by invoices: cannot be deleted, only made inactive --}}
                    <button type="button" id="{{ $rowsalesman->id }}" data-used="1" title="{{ $row['active'] ? 'Used by invoices: make inactive' : 'Inactive (used by invoices, cannot be deleted)' }}" class="btn btn-secondary btndeleteviewsalesman" style="width:100%" {{ $row['active'] ? '' : 'disabled' }}><i style="color:#ffffff" class="fas fa-ban"></i></button>
                    @else
                    <button type="button" id="{{ $rowsalesman->id }}" data-used="0" title="Delete" class="btn btn-danger btndeleteviewsalesman" style="width:100%"><i style="color:#ffffff" class="far fa-window-close"></i></button>
                    @endif
                    </td>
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
        "paging": false,
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Salesmen' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Salesmen'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Salesmen' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Salesmen' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Salesmen' }
]
    });

    $('#table').on('click','.btneditviewsalesman', function() {

                var ptype = 41;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#editsalesmanid').val(data['id']);
                            $('#nameeditsalesman').val(data['name']);
                            $('#emaileditsalesman').val(data['email']);
                            $('#brancheditsalesman').val(data['branch']);
                            $('#activeeditsalesman').val(data['active']);

                          }

                    })

                    $('#editsalesmanmodal').modal({
                backdrop: 'static',
                keyboard: false
            });

    });

    $('#table').on('click','.btndeleteviewsalesman', function() {

                    var ptype = 41;
                    var pid = $(this).attr("id");
                    var used = $(this).attr("data-used") == "1";

                                swal({
                            title: "Are you sure?",
                            text: used
                              ? "This salesman is used by invoices, so it cannot be deleted. It will be made inactive (no longer offered on new invoices) !"
                              : "Once deleted, you will not be able to recover the salesman !",
                            icon: "warning",
                            buttons: true,
                            dangerMode: true,
                          })
                          .then((willDelete) => {
                            if (willDelete) {

                                      $.ajax({

                                url:'{{ url('/ajax/ajaxdelete') }}',
                                type:'post',
                                data:{id:pid,type:ptype},
                                success:function(data){
                                    location.reload();
                                }

                                });
                    }
                    });

});


});
</script>
@endpush
