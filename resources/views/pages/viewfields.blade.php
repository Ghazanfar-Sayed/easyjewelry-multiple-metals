{{-- Port of viewfields.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Fields</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Fields</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addfieldmodal" data-backdrop="static" data-keyboard="false">Add Field</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Category</th>
                    <th>Name</th>
                    <th width="5%">Edit</th>

                    <th width="5%">Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                <tr>
                            <td>{{ $row['category'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>
                            <button type="button" id="{{ $row['id'] }}"   class="btn btn-warning btneditviewfield" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                            </td>
                            <td>
                            <button type="button" id="{{ $row['id'] }}"  class="btn btn-danger btndeleteviewfield" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
        dom: 'Bfrtip',
        rowGroup: {
        dataSrc:[0]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1]}, title: 'Fields'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1]},title: 'Fields'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1]}, title: 'Fields' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1]}, title: 'Fields'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1]}, title: 'Fields'  }
]
    });

    table.column(0).visible(false)


    $('#table').on('click','.btneditviewfield', function() {

        var ptype = 15;
        var pid = $(this).attr("id");


        $.ajax({

                url:"{{ url('/ajax/ajaxedit') }}",
                method:"get",
                data:{id:pid,type:ptype},
                success:function(data){

                    $('#editfieldid').val(data['id']);
                    $('#nameeditfield').val(data['name']);
                    $('#categoryeditfield').val(data['category']);

                }

            })

            $('#editfieldmodal').modal({
                backdrop: 'static',
                keyboard: false
            });

        });


    $('#table').on('click','.btndeleteviewfield', function() {

        var ptype = 34;
        var ptdh = $(this);
        var pid = $(this).attr("id");

                    swal({
                title: "Are you sure?",
                text: "Once deleted, you will not be able to recover the field !",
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
